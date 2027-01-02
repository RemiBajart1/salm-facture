<?php

declare(strict_types=1);

namespace Locagest\Service;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Locagest\Api\PagePaiement;
use Locagest\Repository\PaiementCbRepository;

/** Liens de paiement par carte et leurs QR codes. */
class LienPaiement {

    /** Montant d'une demande de document : tout ce qui reste dû au moment du clic. */
    public const RESTE_DU = 0;

    public function __construct(
        private readonly PaiementCbRepository $repo,
        private readonly HelloAssoClient      $client,
    ) {}

    /**
     * Lien porté par les documents d'un séjour, toujours le même.
     *
     * @return ?array{url:string,qr:string} null si le paiement par carte n'est pas configuré
     */
    public function document( int $sejour_id, string $objet ): ?array {
        if ( ! $this->client->est_configure() ) return null;

        foreach ( $this->repo->demandes( $sejour_id ) as $d ) {
            if ( $d['objet'] === $objet && (int) $d['montant_centimes'] === self::RESTE_DU ) return $this->pour( $d['jeton'] );
        }
        $jeton = bin2hex( random_bytes( 32 ) );
        $this->repo->creer_demande( [
            'sejour_id'        => $sejour_id,
            'objet'            => $objet,
            'montant_centimes' => self::RESTE_DU,
            'jeton'            => $jeton,
            'auteur_id'        => 0,
        ] );
        return $this->pour( $jeton );
    }

    /** @return array{url:string,qr:string} */
    public function pour( string $jeton ): array {
        $url = PagePaiement::adresse( $jeton );
        // SVG : net à l'impression, sans extension d'image.
        return [ 'url' => $url, 'qr' => ( new QRCode( new QROptions( [ 'outputBase64' => true, 'addQuietzone' => true ] ) ) )->render( $url ) ];
    }

    /** Encadré des documents PDF ; vide sans lien. */
    public static function encadre( ?array $lien ): string {
        if ( ! $lien ) return '';
        $url = htmlspecialchars( $lien['url'], ENT_QUOTES, 'UTF-8' );
        return '<table style="margin-top:14px;width:100%;"><tr>'
            . "<td style=\"width:110px;border:0;\"><img src=\"{$lien['qr']}\" width=\"100\" height=\"100\" alt=\"QR code du lien de paiement par carte\"></td>"
            . '<td style="border:0;font-size:9pt;vertical-align:middle;"><strong>Payer par carte bancaire</strong><br>Scannez le code ou ouvrez ce lien :<br>'
            . "<a href=\"$url\" style=\"font-size:7pt;\">$url</a></td></tr></table>";
    }
}
