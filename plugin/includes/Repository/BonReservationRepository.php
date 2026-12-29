<?php

declare(strict_types=1);

namespace Locagest\Repository;

class BonReservationRepository {

    private string $table;
    private string $seq_table;

    public function __construct() {
        global $wpdb;
        $this->table     = $wpdb->prefix . 'locagest_bon_reservation';
        $this->seq_table = $wpdb->prefix . 'locagest_bon_sequence';
    }

    /** Bons d'un séjour, le plus récent (seul valide) en premier. */
    public function find_by_sejour( int $sejour_id ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE sejour_id = %d ORDER BY id DESC", $sejour_id ),
            ARRAY_A
        ) ?: [];
    }

    public function create( array $data ): void {
        global $wpdb;
        if ( $wpdb->insert( $this->table, $data ) === false ) {
            throw new \RuntimeException( 'Enregistrement du bon de réservation en échec.' );
        }
    }

    /** Numéro suivant, attribué en une seule requête atomique. Format : BR-YYYY-NNN */
    public function next_numero(): string {
        global $wpdb;
        $annee = (int) current_time( 'Y' );
        $ok    = $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$this->seq_table} (annee, dernier_numero) VALUES (%d, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE dernier_numero = LAST_INSERT_ID(dernier_numero + 1)",
            $annee
        ) );
        if ( $ok === false ) {
            throw new \RuntimeException( 'Numérotation du bon de réservation en échec.' );
        }
        return sprintf( 'BR-%d-%03d', $annee, (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ) );
    }
}
