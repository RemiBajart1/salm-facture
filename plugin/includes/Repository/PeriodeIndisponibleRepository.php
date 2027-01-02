<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Transaction;

class PeriodeIndisponibleRepository {

    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'locagest_periode_indisponible';
    }

    /** Périodes non terminées à la date donnée, les plus proches d'abord. */
    public function find_depuis( string $jour ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT id, date_debut, date_fin, motif FROM {$this->table} WHERE date_fin >= %s ORDER BY date_debut, id",
            $jour
        ), ARRAY_A ) ?: [];
    }

    public function find_by_id( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$this->table} WHERE id = %d", $id ), ARRAY_A ) ?: null;
    }

    public function create( array $data ): int {
        global $wpdb;
        Transaction::verifier( $wpdb->insert( $this->table, $data ) );
        return (int) $wpdb->insert_id;
    }

    public function update( int $id, array $data ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->update( $this->table, $data, [ 'id' => $id ] ) );
    }

    public function delete( int $id ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->delete( $this->table, [ 'id' => $id ] ) );
    }
}
