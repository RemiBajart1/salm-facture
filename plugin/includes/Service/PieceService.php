<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\PieceRepository;
use Locagest\Utils\Exceptions\NotFoundException;
use Locagest\Utils\Ordre;
use Locagest\Utils\Texte;
use Locagest\Utils\Transaction;

class PieceService {

    public function __construct(
        private readonly PieceRepository $repo,
        private readonly Transaction     $transaction,
    ) {}

    /** Catégories et leurs pièces proposées à la saisie. */
    public function lister(): array {
        $pieces = $this->repo->find_pieces();
        return array_map(
            fn( $c ) => $c + [
                'pieces' => array_values( array_filter( $pieces, fn( $p ) => (int) $p['categorie_id'] === (int) $c['id'] ) ),
            ],
            $this->repo->find_categories()
        );
    }

    public function creer_categorie( mixed $nom ): int {
        return $this->repo->create_categorie( $this->nom( $nom ) );
    }

    public function renommer_categorie( int $id, mixed $nom ): void {
        $this->categorie_or_fail( $id );
        $this->repo->update_categorie( $id, [ 'nom' => $this->nom( $nom ) ] );
    }

    public function retirer_categorie( int $id ): void {
        $this->categorie_or_fail( $id );
        $this->transaction->executer( function () use ( $id ) {
            $this->repo->retirer_pieces_de( $id );
            $this->repo->update_categorie( $id, [ 'actif' => 0 ] );
        } );
    }

    public function creer_piece( int $categorie_id, mixed $nom ): int {
        $this->categorie_or_fail( $categorie_id );
        return $this->repo->create_piece( $categorie_id, $this->nom( $nom ) );
    }

    public function renommer_piece( int $id, mixed $nom ): void {
        $this->piece_or_fail( $id );
        $this->repo->update_piece( $id, [ 'nom' => $this->nom( $nom ) ] );
    }

    public function retirer_piece( int $id ): void {
        $this->piece_or_fail( $id );
        $this->repo->update_piece( $id, [ 'actif' => 0 ] );
    }

    /** @param int[] $ids catégories dans le nouvel ordre */
    public function ordonner_categories( array $ids ): void {
        Ordre::verifier( $ids, array_column( $this->repo->find_categories(), 'id' ) );
        $this->ordonner( $ids, $this->repo->update_categorie( ... ) );
    }

    /** @param int[] $ids pièces d'une catégorie dans le nouvel ordre */
    public function ordonner_pieces( array $ids ): void {
        $pieces     = $this->repo->find_pieces();
        $categories = array_column( $pieces, 'categorie_id', 'id' );
        $categorie  = (int) ( $categories[ (int) ( $ids[0] ?? 0 ) ] ?? 0 );
        Ordre::verifier( $ids, array_column( array_filter( $pieces, fn( $p ) => (int) $p['categorie_id'] === $categorie ), 'id' ) );
        $this->ordonner( $ids, $this->repo->update_piece( ... ) );
    }

    private function ordonner( array $ids, callable $update ): void {
        $this->transaction->executer( function () use ( $ids, $update ) {
            foreach ( array_values( $ids ) as $i => $id ) {
                $update( (int) $id, [ 'ordre' => $i + 1 ] );
            }
        } );
    }

    private function nom( mixed $nom ): string {
        return Texte::nettoyer( $nom, 100, 'Le nom', true );
    }

    private function categorie_or_fail( int $id ): void {
        $this->repo->find_categorie( $id ) ?? throw new NotFoundException( "Catégorie #$id introuvable." );
    }

    private function piece_or_fail( int $id ): void {
        $this->repo->find_piece( $id ) ?? throw new NotFoundException( "Pièce #$id introuvable." );
    }
}
