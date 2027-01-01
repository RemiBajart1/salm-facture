<?php

declare(strict_types=1);

namespace Locagest\Repository;

/** Pièces et catégories. Rien n'est effacé : les anciens signalements gardent leur lieu. */
class PieceRepository {

    private string $categorie;
    private string $piece;

    public function __construct() {
        global $wpdb;
        $this->categorie = $wpdb->prefix . 'locagest_piece_categorie';
        $this->piece     = $wpdb->prefix . 'locagest_piece';
    }

    /** Catégories actives. */
    public function find_categories(): array {
        global $wpdb;
        return $wpdb->get_results( "SELECT id, nom FROM {$this->categorie} WHERE actif = 1 ORDER BY ordre, id", ARRAY_A ) ?: [];
    }

    /** Pièces actives. */
    public function find_pieces(): array {
        global $wpdb;
        return $wpdb->get_results( "SELECT id, categorie_id, nom FROM {$this->piece} WHERE actif = 1 ORDER BY ordre, id", ARRAY_A ) ?: [];
    }

    public function find_categorie( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->categorie} WHERE id = %d AND actif = 1", $id ), ARRAY_A ) ?: null;
    }

    /** Pièce, même retirée de la liste. */
    public function find_piece( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->piece} WHERE id = %d", $id ), ARRAY_A ) ?: null;
    }

    public function create_categorie( string $nom ): int {
        global $wpdb;
        $ordre = 1 + (int) $wpdb->get_var( "SELECT MAX(ordre) FROM {$this->categorie}" );
        $this->verifier( $wpdb->insert( $this->categorie, compact( 'nom', 'ordre' ) ) );
        return (int) $wpdb->insert_id;
    }

    public function create_piece( int $categorie_id, string $nom ): int {
        global $wpdb;
        $ordre = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(ordre) FROM {$this->piece} WHERE categorie_id = %d", $categorie_id ) );
        $this->verifier( $wpdb->insert( $this->piece, compact( 'categorie_id', 'nom', 'ordre' ) ) );
        return (int) $wpdb->insert_id;
    }

    public function update_categorie( int $id, array $data ): void {
        global $wpdb;
        $this->verifier( $wpdb->update( $this->categorie, $data, [ 'id' => $id ] ) );
    }

    public function update_piece( int $id, array $data ): void {
        global $wpdb;
        $this->verifier( $wpdb->update( $this->piece, $data, [ 'id' => $id ] ) );
    }

    public function retirer_pieces_de( int $categorie_id ): void {
        global $wpdb;
        $this->verifier( $wpdb->update( $this->piece, [ 'actif' => 0 ], [ 'categorie_id' => $categorie_id ] ) );
    }

    private function verifier( int|bool $resultat ): void {
        if ( $resultat === false ) {
            throw new \RuntimeException( 'Écriture des pièces en échec.' );
        }
    }
}
