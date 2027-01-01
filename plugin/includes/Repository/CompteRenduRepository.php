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

    /**
     * Écrit seulement si la version en base est celle lue par l'appelant : une seule requête,
     * deux enregistrements simultanés ne peuvent pas s'écraser.
     *
     * @param ?int $version null : le compte-rendu n'existe pas encore
     * @return ?int nouvelle version, null si un autre a écrit entre-temps
     */
    public function save( int $sejour_id, string $commentaire, int $user_id, ?int $version ): ?int {
        global $wpdb;
        $updated_at = current_time( 'mysql' );
        $requete    = $version === null
            ? $wpdb->prepare(
                "INSERT IGNORE INTO {$this->table} (sejour_id, commentaire, user_id, updated_at, version) VALUES (%d, %s, %d, %s, 1)",
                $sejour_id, $commentaire, $user_id, $updated_at
            )
            : $wpdb->prepare(
                "UPDATE {$this->table} SET commentaire = %s, user_id = %d, updated_at = %s, version = version + 1
                 WHERE sejour_id = %d AND version = %d",
                $commentaire, $user_id, $updated_at, $sejour_id, $version
            );

        $lignes = $wpdb->query( $requete );
        if ( $lignes === false ) {
            throw new \RuntimeException( 'Écriture du compte-rendu en échec.' );
        }
        return $lignes === 1 ? ( $version ?? 0 ) + 1 : null;
    }
}
