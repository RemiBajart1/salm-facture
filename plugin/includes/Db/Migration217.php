<?php

declare(strict_types=1);

namespace Locagest\Db;

/** L'acompte est un paiement identifié comme tel. */
class Migration217 {

    public static function run(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'locagest_paiement';
        if ( ! $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'type'" ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN type ENUM('REGLEMENT','ACOMPTE') NOT NULL DEFAULT 'REGLEMENT'" );
        }
    }
}
