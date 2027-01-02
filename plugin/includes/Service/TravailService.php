<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\PieceRepository;
use Locagest\Repository\TravailRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Locagest\Utils\Texte;

class TravailService {

    private const OBJET   = 'TRAVAIL';
    private const STATUTS = [ 'EN_COURS', 'RESOLU', 'A_SUIVRE' ];

    public function __construct(
        private readonly TravailRepository $repo,
        private readonly PieceRepository   $piece_repo,
        private readonly SejourService     $sejour_service,
        private readonly PhotoService      $photo_service,
    ) {}

    public function lister(): array {
        return array_map( $this->presenter( ... ), $this->repo->find_all() );
    }

    public function consulter( int $id ): array {
        $travail  = $this->find_or_fail( $id );
        $reponses = $this->repo->find_reponses( $id );
        return $this->presenter( $travail ) + [
            'modifiable' => ! $reponses,
            'photos'     => $this->photo_service->lister( self::OBJET, $id ),
            'reponses'   => array_map( fn( $r ) => [
                'id'          => (int) $r['id'],
                'statut'      => $r['statut'],
                'commentaire' => $r['commentaire'],
                'auteur'      => self::auteur( (int) $r['user_id'] ),
                'date'        => $r['created_at'],
            ], $reponses ),
        ];
    }

    public function creer( array $data, int $user_id ): int {
        return $this->repo->create( $this->valider( $data, null ) + [ 'user_id' => $user_id ] );
    }

    public function modifier( int $id, array $data ): void {
        $travail = $this->exiger_sans_reponse( $id );
        $this->repo->update( $id, $this->valider( $data, (int) $travail['piece_id'] ) );
    }

    /** @param array<int, array{content: string, mime: string}> $images */
    public function ajouter_photos( int $id, array $images, int $user_id ): void {
        $this->exiger_sans_reponse( $id );
        $this->photo_service->ajouter( self::OBJET, $id, $images, $user_id, null );
    }

    public function supprimer_photo( int $id, int $photo_id ): void {
        $this->exiger_sans_reponse( $id );
        $this->photo_service->supprimer( self::OBJET, $id, $photo_id );
    }

    public function repondre( int $id, array $data, int $user_id ): void {
        $this->find_or_fail( $id );
        [ $statut, $commentaire ] = $this->valider_reponse( $data );
        $this->repo->create_reponse( compact( 'statut', 'commentaire', 'user_id' ) + [ 'travail_id' => $id ] );
    }

    public function modifier_reponse( int $id, int $reponse_id, array $data ): void {
        if ( ! in_array( $reponse_id, array_map( 'intval', array_column( $this->repo->find_reponses( $id ), 'id' ) ), true ) ) {
            throw new NotFoundException( "Réponse #$reponse_id introuvable." );
        }
        $this->repo->update_reponse( $reponse_id, ...$this->valider_reponse( $data ) );
    }

    /** @param ?int $piece_actuelle pièce déjà enregistrée, acceptée même retirée de la liste */
    private function valider( array $data, ?int $piece_actuelle ): array {
        $piece_id = (int) ( $data['piece_id'] ?? 0 );
        if ( $piece_id !== $piece_actuelle && ! (int) ( $this->piece_repo->find_piece( $piece_id )['actif'] ?? 0 ) ) {
            throw new InvalidInputException( 'Choisissez une pièce dans la liste.' );
        }
        $sejour_id = (int) ( $data['sejour_id'] ?? 0 ) ?: null;
        if ( $sejour_id !== null ) {
            $this->sejour_service->find_or_fail( $sejour_id );
        }
        return [
            'titre'          => Texte::nettoyer( $data['titre'] ?? null, 200, 'Le titre', true ),
            'piece_id'       => $piece_id,
            'precision_lieu' => Texte::nettoyer( $data['precision_lieu'] ?? '', 200, 'La précision du lieu' ),
            'description'    => Texte::nettoyer( $data['description'] ?? null, 5000, 'La description', true ),
            'urgent'         => (int) ! empty( $data['urgent'] ),
            'sejour_id'      => $sejour_id,
        ];
    }

    /** @return array{0: string, 1: string} statut et commentaire */
    private function valider_reponse( array $data ): array {
        $statut = $data['statut'] ?? '';
        if ( ! in_array( $statut, self::STATUTS, true ) ) {
            throw new InvalidInputException( 'Choisissez un statut.' );
        }
        return [ $statut, Texte::nettoyer( $data['commentaire'] ?? '', 5000, 'Le commentaire' ) ];
    }

    private function presenter( array $t ): array {
        return [
            'id'             => (int) $t['id'],
            'titre'          => $t['titre'],
            'piece_id'       => (int) $t['piece_id'],
            'piece'          => $t['piece_nom'],
            'categorie_id'   => (int) $t['categorie_id'],
            'categorie'      => $t['categorie_nom'],
            'precision_lieu' => $t['precision_lieu'],
            'description'    => $t['description'],
            'urgent'         => (bool) $t['urgent'],
            'sejour_id'      => $t['sejour_id'] === null ? null : (int) $t['sejour_id'],
            'statut'         => $t['statut'] ?? 'NOUVEAU',
            'auteur'         => self::auteur( (int) $t['user_id'] ),
            'date'           => $t['created_at'],
            'nb_reponses'    => (int) $t['nb_reponses'],
            'derniere_activite' => $t['derniere_activite'],
        ];
    }

    private static function auteur( int $user_id ): ?string {
        $user = get_userdata( $user_id );
        return $user ? $user->display_name : null;
    }

    private function find_or_fail( int $id ): array {
        return $this->repo->find( $id ) ?? throw new NotFoundException( "Signalement #$id introuvable." );
    }

    private function exiger_sans_reponse( int $id ): array {
        $travail = $this->find_or_fail( $id );
        if ( $this->repo->find_reponses( $id ) ) {
            throw new ConflictException( 'Ce signalement a reçu une réponse : il ne peut plus être modifié.' );
        }
        return $travail;
    }
}
