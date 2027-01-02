<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Utils\Crypto;
use Locagest\Utils\Exceptions\LocagestException;

/**
 * Appels à l'API HelloAsso, uniquement depuis le serveur. Les identifiants sont des constantes
 * de wp-config.php (LOCAGEST_HELLOASSO_ORGANISATION, _CLIENT_ID, _CLIENT_SECRET, _SANDBOX).
 */
class HelloAssoClient {

    private const OPTION_JETONS = 'locagest_helloasso_jetons';

    public function est_configure(): bool {
        return $this->constante( 'ORGANISATION' ) !== '' && $this->constante( 'CLIENT_ID' ) !== '' && $this->constante( 'CLIENT_SECRET' ) !== '';
    }

    /** @return array{id:int,redirectUrl:string} */
    public function creer_checkout( array $demande ): array {
        $reponse = $this->appeler( 'POST', '/checkout-intents', $demande );
        if ( empty( $reponse['id'] ) || empty( $reponse['redirectUrl'] ) ) throw $this->indisponible();
        return $reponse;
    }

    /** La clé `order` n'est présente que si le paiement est autorisé. */
    public function lire_checkout( int $id ): array {
        return $this->appeler( 'GET', "/checkout-intents/$id" );
    }

    private function appeler( string $methode, string $chemin, ?array $corps = null ): array {
        if ( ! $this->est_configure() ) {
            throw new LocagestException( "Le paiement par carte n'est pas configuré.", 409 );
        }
        $reponse = wp_remote_request( $this->hote() . '/v5/organizations/' . rawurlencode( $this->constante( 'ORGANISATION' ) ) . $chemin, [
            'method'  => $methode,
            'timeout' => 15,
            'headers' => [ 'Authorization' => 'Bearer ' . $this->jeton_acces(), 'Content-Type' => 'application/json' ],
            'body'    => $corps === null ? null : wp_json_encode( $corps ),
        ] );
        return $this->lire_reponse( $reponse );
    }

    /** HelloAsso demande de rafraîchir le jeton (30 minutes) plutôt que d'en redemander un. */
    private function jeton_acces(): string {
        $jetons = $this->jetons_enregistres();
        if ( ( $jetons['expire'] ?? 0 ) > time() + 60 ) return $jetons['acces'];

        if ( ! empty( $jetons['rafraichissement'] ) ) {
            try {
                return $this->demander_jeton( [ 'grant_type' => 'refresh_token', 'refresh_token' => $jetons['rafraichissement'] ] );
            } catch ( LocagestException ) {
                // Jeton de rafraîchissement périmé (30 jours) : on repart des identifiants.
            }
        }
        return $this->demander_jeton( [ 'grant_type' => 'client_credentials', 'client_secret' => $this->constante( 'CLIENT_SECRET' ) ] );
    }

    private function demander_jeton( array $parametres ): string {
        $jetons = $this->lire_reponse( wp_remote_post( $this->hote() . '/oauth2/token', [
            'timeout' => 15,
            'body'    => [ 'client_id' => $this->constante( 'CLIENT_ID' ) ] + $parametres,
        ] ) );
        if ( empty( $jetons['access_token'] ) ) throw $this->indisponible();

        update_option( self::OPTION_JETONS, base64_encode( Crypto::chiffrer( (string) wp_json_encode( [
            'acces'            => $jetons['access_token'],
            'rafraichissement' => $jetons['refresh_token'] ?? '',
            'expire'           => time() + (int) ( $jetons['expires_in'] ?? 0 ),
        ] ) ) ), false );
        return $jetons['access_token'];
    }

    private function jetons_enregistres(): array {
        $chiffre = (string) get_option( self::OPTION_JETONS, '' );
        if ( $chiffre === '' ) return [];
        return json_decode( Crypto::dechiffrer( (string) base64_decode( $chiffre, true ) ), true ) ?: [];
    }

    private function lire_reponse( mixed $reponse ): array {
        $statut = is_wp_error( $reponse ) ? 0 : (int) wp_remote_retrieve_response_code( $reponse );
        if ( $statut !== 200 ) {
            // Le statut seul : la réponse peut contenir des données du payeur.
            error_log( "[LocaGest][ERROR] HelloAsso statut=$statut" );
            throw $this->indisponible();
        }
        return json_decode( wp_remote_retrieve_body( $reponse ), true ) ?: [];
    }

    private function indisponible(): LocagestException {
        return new LocagestException( 'HelloAsso ne répond pas. Réessayez plus tard.', 502 );
    }

    private function hote(): string {
        $bac_a_sable = defined( 'LOCAGEST_HELLOASSO_SANDBOX' ) && LOCAGEST_HELLOASSO_SANDBOX === true;
        return $bac_a_sable ? 'https://api.helloasso-sandbox.com' : 'https://api.helloasso.com';
    }

    private function constante( string $nom ): string {
        $nom = "LOCAGEST_HELLOASSO_$nom";
        return defined( $nom ) ? (string) constant( $nom ) : '';
    }
}
