<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\PhotoRepository;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

/** Photos jointes à un objet métier (compte-rendu…). Les droits sont vérifiés par l'appelant. */
class PhotoService {

    public const MAX_PAR_OBJET = 10;

    public function __construct(
        private readonly PhotoRepository $repo,
        private readonly FileService     $file_service,
    ) {}

    /** Photos avec une URL temporaire. */
    public function lister( string $objet, int $objet_id ): array {
        return array_map(
            fn( $p ) => [ 'id' => (int) $p['id'], 'url' => $this->file_service->url_temporaire( $p['path'] ) ],
            $this->repo->find_by_objet( $objet, $objet_id )
        );
    }

    /** @param array<int, array{content: string, mime: string}> $images */
    public function ajouter( string $objet, int $objet_id, array $images, int $user_id ): void {
        if ( count( $this->repo->find_by_objet( $objet, $objet_id ) ) + count( $images ) > self::MAX_PAR_OBJET ) {
            throw new InvalidInputException( self::MAX_PAR_OBJET . ' photos maximum.' );
        }
        foreach ( $images as $image ) {
            $path = $this->file_service->save_photo( $image['content'], $image['mime'] );
            $this->repo->create( $objet, $objet_id, $path, $user_id );
        }
    }

    public function supprimer( string $objet, int $objet_id, int $photo_id ): void {
        foreach ( $this->repo->find_by_objet( $objet, $objet_id ) as $photo ) {
            if ( (int) $photo['id'] !== $photo_id ) continue;
            $this->repo->delete( $photo_id );
            $this->file_service->supprimer( $photo['path'] );
            return;
        }
        throw new NotFoundException( "Photo #$photo_id introuvable." );
    }
}
