<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Créneaux de garde réservés à l'avance, présence partielle et alerte de garde incomplète. */
class Migration220 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $charset = $wpdb->get_charset_collate();

        $wpdb->query( "CREATE TABLE IF NOT EXISTS {$p}reservation_garde (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            arrivee DATETIME NOT NULL,
            depart DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_depart (depart)
        ) {$charset}" );

        // Présence NULL : le gardien est là pour tout le séjour.
        foreach ( [
            [ 'garde', 'arrivee', 'DATETIME NULL' ],
            [ 'garde', 'depart', 'DATETIME NULL' ],
            [ 'sejour', 'alerte_garde_pour', 'DATE NULL' ],
        ] as [ $table, $colonne, $type ] ) {
            if ( ! $wpdb->get_results( "SHOW COLUMNS FROM {$p}{$table} LIKE '{$colonne}'" ) ) {
                $wpdb->query( "ALTER TABLE {$p}{$table} ADD COLUMN {$colonne} {$type}" );
            }
        }
    }
}
