<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Utils\Crypto;
use Locagest\Utils\Exceptions\LocagestException;

class FileService {

    private string $factures_dir;
    private string $cheques_dir;

    public function __construct() {
        $this->factures_dir = LOCAGEST_PDF_DIR;
        $this->cheques_dir  = LOCAGEST_CHEQUE_DIR;
    }

    /** Sauvegarde le PDF et retourne le chemin relatif stocké en base. */
    public function save_pdf( string $pdf_content, string $numero_facture ): string {
        $filename = $this->nom_non_devinable( sanitize_file_name( $numero_facture ), 'pdf' );
        $this->ecrire( $this->factures_dir, $filename, $pdf_content, "le PDF $numero_facture" );
        return 'locagest/factures/' . $filename;
    }

    /** Sauvegarde un bon de réservation sous un nom non devinable. */
    public function save_bon( string $pdf_content, string $numero ): string {
        $filename = sanitize_file_name( $numero . '-' . bin2hex( random_bytes( 8 ) ) ) . '.pdf';
        $this->ecrire( dirname( $this->factures_dir ) . '/bons/', $filename, $pdf_content, "le bon $numero" );
        return 'locagest/bons/' . $filename;
    }

    /** Retourne l'URL temporaire signée (valable 15 min) vers un fichier en uploads. */
    public function url_temporaire( string $relative_path ): string {
        $expires = time() + 900;
        $token   = hash_hmac( 'sha256', $relative_path . $expires, LOCAGEST_JWT_SECRET );
        return add_query_arg( [
            'locagest_file' => rawurlencode( $relative_path ),
            'token'         => $token,
            'expires'       => $expires,
        ], home_url( '/wp-json/locagest/v1/files/download' ) );
    }

    public static function extension_for_mime( string $mime_type ): string {
        return match ( $mime_type ) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            default      => 'jpg',
        };
    }

    /** Sauvegarde la photo d'un chèque. $index permet de nommer les photos multiples. */
    public function save_cheque( int $paiement_id, string $content, string $mime_type, int $index = 0 ): string {
        $suffix   = $index > 0 ? "-{$index}" : '';
        $filename = $this->nom_non_devinable( "cheque-{$paiement_id}{$suffix}", self::extension_for_mime( $mime_type ) );
        $this->ecrire( $this->cheques_dir, $filename, $content, "la photo de chèque du paiement $paiement_id" );
        return 'locagest/cheques/' . $filename;
    }

    /** Photo de la maison (compte-rendu…), non chiffrée, sous un nom aléatoire. */
    public function save_photo( string $content, string $mime_type ): string {
        $filename = bin2hex( random_bytes( 16 ) ) . '.' . self::extension_for_mime( $mime_type );
        $dir      = dirname( $this->factures_dir ) . '/photos/';
        $this->ensure_dir( $dir );
        if ( file_put_contents( $dir . $filename, $content ) === false ) {
            throw new LocagestException( 'Impossible de sauvegarder la photo.' );
        }
        return 'locagest/photos/' . $filename;
    }

    /** Vérifie le token d'un téléchargement temporaire. */
    public function verify_download_token( string $relative_path, string $token, int $expires ): bool {
        if ( time() > $expires ) return false;
        $expected = hash_hmac( 'sha256', $relative_path . $expires, LOCAGEST_JWT_SECRET );
        return hash_equals( $expected, $token );
    }

    /** Contenu déchiffré d'un fichier, ou chaîne vide s'il n'existe plus. */
    public function lire( string $relative_path ): string {
        $chemin = $this->get_upload_base() . $relative_path;
        return is_file( $chemin ) ? Crypto::dechiffrer( (string) file_get_contents( $chemin ) ) : '';
    }

    public function supprimer( string $relative_path ): void {
        $chemin = $this->get_upload_base() . $relative_path;
        if ( is_file( $chemin ) && ! unlink( $chemin ) ) {
            error_log( '[LocaGest][WARN] Fichier non supprimé : ' . basename( $chemin ) );
        }
    }

    public function get_upload_base(): string {
        return wp_upload_dir()['basedir'] . '/';
    }

    /** Même nom à chaque réécriture, mais impossible à déduire du numéro. */
    private function nom_non_devinable( string $base, string $extension ): string {
        return $base . '-' . substr( hash_hmac( 'sha256', $base, LOCAGEST_JWT_SECRET ), 0, 32 ) . '.' . $extension;
    }

    private function ecrire( string $dir, string $filename, string $contenu, string $objet ): void {
        $chiffre = Crypto::chiffrer( $contenu );
        $this->ensure_dir( $dir );
        if ( file_put_contents( $dir . $filename, $chiffre ) === false ) {
            throw new LocagestException( "Impossible de sauvegarder $objet." );
        }
    }

    private function ensure_dir( string $dir ): void {
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
        }
        // Accès HTTP direct interdit (Apache) et pas de listing du dossier.
        foreach ( [ '.htaccess' => "Require all denied\n", 'index.php' => "<?php\n" ] as $nom => $contenu ) {
            if ( ! file_exists( $dir . $nom ) ) {
                file_put_contents( $dir . $nom, $contenu );
            }
        }
    }
}
