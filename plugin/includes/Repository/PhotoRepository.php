<?php

declare(strict_types=1);

namespace Locagest\Repository;

class PhotoRepository {

    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'locagest_photo';
    }

    public function find_by_objet( string $objet, int $objet_id ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE objet = %s AND objet_id = %d ORDER BY id", $objet, $objet_id ),
            ARRAY_A
        ) ?: [];
    }

    public function create( string $objet, int $objet_id, string $path, int $user_id ): void {
        global $wpdb;
        if ( $wpdb->insert( $this->table, compact( 'objet', 'objet_id', 'path', 'user_id' ) ) === false ) {
            throw new \RuntimeException( 'Écriture de la photo en échec.' );
        }
    }

    public function delete( int $id ): void {
        global $wpdb;
        if ( $wpdb->delete( $this->table, [ 'id' => $id ] ) === false ) {
            throw new \RuntimeException( 'Suppression de la photo en échec.' );
        }
    }
}
