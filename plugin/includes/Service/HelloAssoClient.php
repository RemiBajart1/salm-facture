<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\LocagestException;

/** Appels à l'API HelloAsso, uniquement depuis le serveur. */
class HelloAssoClient {

    /**
     * Le serveur de test définit LOCAGEST_HELLOASSO_SANDBOX dans wp-config.php. Ce choix
     * n'est pas un réglage à l'écran : la production ne doit pas pouvoir accepter de faux paiements.
     */
    public static function est_bac_a_sable(): bool {
        return defined( 'LOCAGEST_HELLOASSO_SANDBOX' ) && LOCAGEST_HELLOASSO_SANDBOX === true;
    }

    /** Refuse des identifiants que HelloAsso n'accepte pas. */
    public function verifier_identifiants( string $client_id, #[\SensitiveParameter] string $secret ): void {
        $hote    = self::est_bac_a_sable() ? 'api.helloasso-sandbox.com' : 'api.helloasso.com';
        $reponse = wp_remote_post( "https://$hote/oauth2/token", [
            'timeout' => 15,
            'body'    => [
                'grant_type'    => 'client_credentials',
                'client_id'     => $client_id,
                'client_secret' => $secret,
            ],
        ] );

        $statut = is_wp_error( $reponse ) ? 0 : (int) wp_remote_retrieve_response_code( $reponse );
        if ( in_array( $statut, [ 400, 401, 403 ], true ) ) {
            throw new InvalidInputException( 'HelloAsso refuse ces identifiants.' );
        }
        if ( $statut !== 200 ) {
            throw new LocagestException( 'HelloAsso ne répond pas. Réessayez plus tard.', 502 );
        }
    }
}
