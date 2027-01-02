<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\PaiementCbService;

/** Page publique du lien de paiement : le jeton de l'adresse tient lieu d'autorisation. */
class PagePaiement {

    public const PARAMETRE = 'locagest_paiement';

    public function __construct( private readonly PaiementCbService $service ) {}

    public static function adresse( string $jeton ): string {
        return add_query_arg( self::PARAMETRE, $jeton, home_url( '/' ) );
    }

    public function afficher_si_demandee(): void {
        if ( ! isset( $_GET[ self::PARAMETRE ] ) ) return;

        nocache_headers();
        // Le jeton ne doit ni être indexé ni partir en en-tête Referer.
        header( 'Referrer-Policy: no-referrer' );
        header( 'X-Robots-Tag: noindex, nofollow' );

        $jeton = (string) ( is_string( $_GET[ self::PARAMETRE ] ) ? $_GET[ self::PARAMETRE ] : '' );
        $page  = null;
        try {
            if ( preg_match( '/^[a-f0-9]{64}$/', $jeton ) ) {
                // Payer est un envoi de formulaire : un antivirus qui ouvre le lien ne crée rien.
                if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST' ) {
                    $url = $this->service->payer( $jeton, self::adresse( $jeton ) );
                    if ( $url && self::est_helloasso( $url ) ) {
                        wp_redirect( $url, 303 );
                        exit;
                    }
                }
                $page = $this->service->consulter( $jeton, verifier: isset( $_GET['retour'] ) );
            }
            status_header( $page ? 200 : 404 );
            echo self::rendre( $page, isset( $_GET['retour'] ) );
        } catch ( \Throwable $e ) {
            error_log( '[LocaGest][ERROR] Page de paiement : ' . $e->getMessage() );
            status_header( 503 );
            echo self::gabarit( '<p role="alert">Le paiement est momentanément indisponible. Réessayez plus tard.</p>' );
        }
        exit;
    }

    private static function est_helloasso( string $url ): bool {
        $hote = (string) parse_url( $url, PHP_URL_HOST );
        return str_starts_with( $url, 'https://' ) && preg_match( '/(^|\.)helloasso(-sandbox)?\.com$/', $hote ) === 1;
    }

    public static function rendre( ?array $page, bool $retour ): string {
        if ( ! $page ) return self::gabarit( "<p>Ce lien de paiement n'existe pas.</p>" );

        $libelle = htmlspecialchars( $page['libelle'], ENT_QUOTES, 'UTF-8' );
        $montant = number_format( (float) $page['montant'], 2, ',', ' ' );
        $corps   = "<p>$libelle</p>" . ( $page['montant'] > 0 ? "<p class=\"montant\">$montant €</p>" : '' );
        $corps  .= match ( $page['etat'] ) {
            'REGLE'        => '<p><strong>Ce paiement est déjà réglé.</strong> Merci.</p>',
            'SANS_OBJET'   => "<p><strong>Ce lien n'est plus à payer.</strong> En cas de doute, contactez votre gardien.</p>",
            'INDISPONIBLE' => '<p><strong>Le paiement est momentanément indisponible.</strong> Réessayez plus tard ou contactez votre gardien.</p>',
            default        => ( $retour ? '<p><strong>Si vous venez de payer, ne payez pas une seconde fois :</strong> la confirmation peut prendre quelques minutes.</p>' : '' )
                . '<form method="post"><button type="submit">Payer par carte</button></form>',
        };
        return self::gabarit( $corps );
    }

    private static function gabarit( string $corps ): string {
        return '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Paiement - UCJG Salm</title>'
            . '<style>body{font-family:system-ui,sans-serif;color:#1c1c1c;background:#fff;max-width:28rem;margin:0 auto;padding:1.5rem;line-height:1.5}'
            . '.montant{font-size:2rem;font-weight:700;margin:.5rem 0}'
            . 'button{font:inherit;font-weight:700;color:#fff;background:#1f4d36;border:0;border-radius:6px;padding:.75rem 1.5rem;width:100%;cursor:pointer}'
            . 'button:focus-visible{outline:3px solid #1c1c1c;outline-offset:2px}</style></head>'
            . "<body><main><h1>Paiement - UCJG Salm</h1>$corps</main></body></html>";
    }
}
