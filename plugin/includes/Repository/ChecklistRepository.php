<?php

declare(strict_types=1);

namespace Locagest\Repository;

class ChecklistRepository {

    private string $liste;
    private string $item;
    private string $saisie;

    public function __construct() {
        global $wpdb;
        $this->liste  = $wpdb->prefix . 'locagest_checklist';
        $this->item   = $wpdb->prefix . 'locagest_checklist_item';
        $this->saisie = $wpdb->prefix . 'locagest_checklist_saisie';
    }

    /** @param ?string $creees_au_plus_tard 'YYYY-MM-DD' : exclut les listes créées après cette date */
    public function find_listes( ?string $creees_au_plus_tard = null ): array {
        global $wpdb;
        $where = $creees_au_plus_tard === null
            ? ''
            : $wpdb->prepare( 'WHERE DATE(created_at) <= %s', $creees_au_plus_tard );
        return $wpdb->get_results( "SELECT * FROM {$this->liste} $where ORDER BY ordre, id", ARRAY_A ) ?: [];
    }

    /** Items de toutes les listes, avec le nombre de saisies existantes. */
    public function find_items(): array {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT i.*, (SELECT COUNT(*) FROM {$this->saisie} s WHERE s.item_id = i.id) AS nb_saisies
             FROM {$this->item} i ORDER BY i.ordre, i.id",
            ARRAY_A
        ) ?: [];
    }

    public function find_liste( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->liste} WHERE id = %d", $id ), ARRAY_A ) ?: null;
    }

    public function find_item( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->item} WHERE id = %d", $id ), ARRAY_A ) ?: null;
    }

    public function create_liste( string $nom ): int {
        global $wpdb;
        $ordre = 1 + (int) $wpdb->get_var( "SELECT MAX(ordre) FROM {$this->liste}" );
        $this->verifier( $wpdb->insert( $this->liste, [ 'nom' => $nom, 'ordre' => $ordre, 'created_at' => current_time( 'mysql' ) ] ) );
        return (int) $wpdb->insert_id;
    }

    public function update_liste( int $id, array $data ): void {
        global $wpdb;
        $this->verifier( $wpdb->update( $this->liste, $data, [ 'id' => $id ] ) );
    }

    public function delete_liste( int $id ): void {
        global $wpdb;
        $this->en_transaction( function () use ( $wpdb, $id ) {
            $this->verifier( $wpdb->query( $wpdb->prepare(
                "DELETE s FROM {$this->saisie} s JOIN {$this->item} i ON i.id = s.item_id WHERE i.checklist_id = %d",
                $id
            ) ) );
            $this->verifier( $wpdb->delete( $this->item, [ 'checklist_id' => $id ] ) );
            $this->verifier( $wpdb->delete( $this->liste, [ 'id' => $id ] ) );
        } );
    }

    public function create_item( int $checklist_id, string $libelle, string $type ): int {
        global $wpdb;
        $ordre = 1 + (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT MAX(ordre) FROM {$this->item} WHERE checklist_id = %d",
            $checklist_id
        ) );
        $this->verifier( $wpdb->insert( $this->item, compact( 'checklist_id', 'libelle', 'type', 'ordre' ) ) );
        return (int) $wpdb->insert_id;
    }

    public function update_item( int $id, array $data ): void {
        global $wpdb;
        $this->verifier( $wpdb->update( $this->item, $data, [ 'id' => $id ] ) );
    }

    public function delete_item( int $id ): void {
        global $wpdb;
        $this->en_transaction( function () use ( $wpdb, $id ) {
            $this->verifier( $wpdb->delete( $this->saisie, [ 'item_id' => $id ] ) );
            $this->verifier( $wpdb->delete( $this->item, [ 'id' => $id ] ) );
        } );
    }

    public function count_saisies_item( int $item_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->saisie} WHERE item_id = %d", $item_id ) );
    }

    public function count_saisies_liste( int $checklist_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->saisie} s JOIN {$this->item} i ON i.id = s.item_id WHERE i.checklist_id = %d",
            $checklist_id
        ) );
    }

    /** @return array<int, string> valeur saisie, indexée par item_id */
    public function find_saisies( int $sejour_id ): array {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT item_id, valeur FROM {$this->saisie} WHERE sejour_id = %d", $sejour_id ),
            ARRAY_A
        ) ?: [];
        return array_column( $rows, 'valeur', 'item_id' );
    }

    public function save_saisie( int $sejour_id, int $item_id, string $valeur, int $user_id ): void {
        global $wpdb;
        $this->verifier( $wpdb->replace( $this->saisie, compact( 'sejour_id', 'item_id', 'valeur', 'user_id' ) ) );
    }

    public function delete_saisie( int $sejour_id, int $item_id ): void {
        global $wpdb;
        $this->verifier( $wpdb->delete( $this->saisie, compact( 'sejour_id', 'item_id' ) ) );
    }

    /** Tout ou rien pour les écritures multiples (tables InnoDB). */
    public function en_transaction( callable $ecritures ): void {
        global $wpdb;
        $wpdb->query( 'START TRANSACTION' );
        try {
            $ecritures();
        } catch ( \Throwable $e ) {
            $wpdb->query( 'ROLLBACK' );
            throw $e;
        }
        $wpdb->query( 'COMMIT' );
    }

    private function verifier( int|bool $resultat ): void {
        if ( $resultat === false ) {
            throw new \RuntimeException( 'Écriture checklist en échec.' );
        }
    }
}
