<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Code postal et ville du locataire ; les adresses déjà saisies restent telles quelles. */
class Migration222 {

    public static function run(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'locagest_locataire';

        foreach ( [ 'code_postal' => 'VARCHAR(10)', 'ville' => 'VARCHAR(100)' ] as $colonne => $type ) {
            if ( ! $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE '{$colonne}'" ) ) {
                $wpdb->query( "ALTER TABLE {$table} ADD COLUMN {$colonne} {$type} NOT NULL DEFAULT ''" );
            }
        }
    }
}
