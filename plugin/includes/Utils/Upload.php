<?php

declare(strict_types=1);

namespace Locagest\Utils;

use Locagest\Utils\Exceptions\InvalidInputException;

/** Validation des images envoyées en multipart. */
class Upload {

    private const TAILLE_MAX = 5 * 1024 * 1024;
    private const TYPES      = [ 'image/jpeg', 'image/png', 'image/webp' ];

    /**
     * @param ?array $raw entrée de get_file_params() : un fichier, ou plusieurs (champ « photo[] »)
     * @return array<int, array{content: string, mime: string}>
     */
    public static function images( ?array $raw ): array {
        if ( ! $raw ) {
            throw new InvalidInputException( 'Aucun fichier reçu.' );
        }

        // PHP normalise différemment un seul fichier vs plusieurs (photo[])
        $list = isset( $raw['name'] ) && is_array( $raw['name'] )
            ? array_map( fn( $i ) => [
                'tmp_name' => $raw['tmp_name'][ $i ],
                'error'    => $raw['error'][ $i ],
                'size'     => $raw['size'][ $i ],
              ], array_keys( $raw['name'] ) )
            : [ $raw ];

        $finfo  = new \finfo( FILEINFO_MIME_TYPE );
        $images = [];
        foreach ( $list as $file ) {
            if ( ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
                throw new InvalidInputException( "Erreur lors de l'envoi d'un fichier." );
            }
            if ( ( $file['size'] ?? 0 ) > self::TAILLE_MAX ) {
                throw new InvalidInputException( 'Fichier trop volumineux (5 Mo maximum).' );
            }
            $mime = $finfo->file( $file['tmp_name'] );
            if ( ! in_array( $mime, self::TYPES, true ) ) {
                throw new InvalidInputException( 'Type de fichier invalide. JPG, PNG ou WebP uniquement.' );
            }
            $images[] = [ 'content' => file_get_contents( $file['tmp_name'] ), 'mime' => $mime ];
        }
        return $images;
    }
}
