<?php

declare(strict_types=1);

namespace Locagest\Repository;

class CompteRenduRepository {

    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'locagest_compte_rendu';
    }

    public function find( int $sejour_id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE sejour_id = %d", $sejour_id ), ARRAY_A ) ?: null;
    }

    public function save( int $sejour_id, string $commentaire, int $user_id ): string {
        global $wpdb;
        $updated_at = current_time( 'mysql' );
        if ( $wpdb->replace( $this->table, compact( 'sejour_id', 'commentaire', 'user_id', 'updated_at' ) ) === false ) {
            throw new \RuntimeException( 'Écriture du compte-rendu en échec.' );
        }
        return $updated_at;
    }
}
