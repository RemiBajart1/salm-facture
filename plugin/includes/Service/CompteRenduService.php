<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\CompteRenduRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Texte;

class CompteRenduService {

    private const OBJET = 'COMPTE_RENDU';

    public function __construct(
        private readonly CompteRenduRepository $repo,
        private readonly GardeService          $garde_service,
        private readonly SejourService         $sejour_service,
        private readonly ChecklistService      $checklist_service,
        private readonly PhotoService          $photo_service,
    ) {}

    public function consulter( int $sejour_id, bool $voit_annules = false, int $user_id = 0 ): array {
        $sejour       = $this->sejour_service->find_or_fail( $sejour_id );
        $compte_rendu = $this->repo->find( $sejour_id );
        $auteur       = $compte_rendu ? get_userdata( (int) $compte_rendu['user_id'] ) : false;
        return $this->garde_service->droits_saisie( $sejour, $user_id ) + [
            'commentaire' => $compte_rendu['commentaire'] ?? '',
            'auteur'      => $auteur ? $auteur->display_name : null,
            'modifie_le'  => $compte_rendu['updated_at'] ?? null,
            'version'     => $compte_rendu ? (int) $compte_rendu['version'] : null,
            'nb_nuitees'  => self::nb_nuitees( $sejour ),
            'photos'      => $this->photo_service->lister( self::OBJET, $sejour_id ),
            'checklists'  => $this->checklist_service->pour_sejour( $sejour_id, $voit_annules, $user_id )['checklists'],
        ];
    }

    /**
     * @param ?int $version version lue par l'appelant : on n'écrase pas la saisie d'un autre gardien.
     * @return int nouvelle version
     */
    public function enregistrer( int $sejour_id, mixed $commentaire, ?int $version, int $user_id ): int {
        $this->exiger_modifiable( $sejour_id, $user_id );
        if ( ! is_string( $commentaire ) ) {
            throw new InvalidInputException( 'Le commentaire est absent.' );
        }
        $texte = Texte::nettoyer( $commentaire, 5000, 'Le commentaire' );
        return $this->repo->save( $sejour_id, $texte, $user_id, $version )
            ?? throw new ConflictException( 'Le compte-rendu a été modifié entre-temps.' );
    }

    /** @param array<int, array{content: string, mime: string}> $images */
    public function ajouter_photos( int $sejour_id, array $images, int $user_id ): void {
        $this->exiger_modifiable( $sejour_id, $user_id );
        $this->photo_service->ajouter( self::OBJET, $sejour_id, $images, $user_id );
    }

    public function supprimer_photo( int $sejour_id, int $photo_id, int $user_id ): void {
        $this->exiger_modifiable( $sejour_id, $user_id );
        $this->photo_service->supprimer( self::OBJET, $sejour_id, $photo_id );
    }

    /** Total des nuitées saisies par le gardien ; null tant que rien n'est saisi. */
    private static function nb_nuitees( array $sejour ): ?int {
        $effectifs = json_decode( (string) ( $sejour['effectifs_jours'] ?? '' ), true );
        if ( ! $effectifs ) return null;

        $total = 0;
        foreach ( $effectifs['nuits'] ?? [] as $nuit ) {
            $total += (int) array_sum( array_column( $nuit['categories'], 'nb' ) );
        }
        return $total;
    }

    private function exiger_modifiable( int $sejour_id, int $user_id ): void {
        if ( ! $this->garde_service->saisie_ouverte( $this->sejour_service->find_or_fail( $sejour_id ) ) ) {
            throw new ConflictException( "Le compte-rendu se saisit à partir de l'arrivée et jusqu'au séjour suivant." );
        }
        $this->garde_service->exiger_de_garde( $sejour_id, $user_id );
    }
}
