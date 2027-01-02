<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Transaction;

class ReservationGardeRepository {

    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'locagest_reservation_garde';
    }

    public function find( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ), ARRAY_A ) ?: null;
    }

    /** Créneaux dont le départ est à cette date ou après, par arrivée. */
    public function find_depuis( string $date ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE depart >= %s ORDER BY arrivee, id", "$date 00:00:00" ),
            ARRAY_A
        ) ?: [];
    }

    /** @param array{arrivee:string,depart:string} $creneau */
    public function creer( int $user_id, array $creneau ): int {
        global $wpdb;
        Transaction::verifier( $wpdb->insert( $this->table, $creneau + [ 'user_id' => $user_id, 'updated_at' => current_time( 'mysql' ) ] ) );
        return (int) $wpdb->insert_id;
    }

    public function modifier( int $id, array $creneau ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->update( $this->table, $creneau + [ 'updated_at' => current_time( 'mysql' ) ], [ 'id' => $id ] ) );
    }

    public function supprimer( int $id ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->delete( $this->table, [ 'id' => $id ] ) );
    }
}
