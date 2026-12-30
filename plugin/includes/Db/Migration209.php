<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Effectifs réels saisis nuit par nuit (et jour par jour pour la présence journée). */
class Migration209 {

    public static function run(): void {
        global $wpdb;
        $table  = $wpdb->prefix . 'locagest_sejour';
        $exists = (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
            $table,
            'effectifs_jours'
        ) );
        if ( ! $exists ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN effectifs_jours TEXT NULL" );
        }
    }
}
