<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Planning des gardes : affectations, rappels et nom des gardiens figé sur la facture. */
class Migration218 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $charset = $wpdb->get_charset_collate();

        $wpdb->query( "CREATE TABLE IF NOT EXISTS {$p}garde (
            sejour_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            rappel_1_pour DATE NULL,
            rappel_2_pour DATE NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (sejour_id, user_id)
        ) {$charset}" );

        if ( ! $wpdb->get_results( "SHOW COLUMNS FROM {$p}facture LIKE 'accueil_snapshot'" ) ) {
            $wpdb->query( "ALTER TABLE {$p}facture ADD COLUMN accueil_snapshot VARCHAR(500) NOT NULL DEFAULT ''" );
        }

        foreach ( [
            [ 'garde_rappel_1_jours', '8', 'Premier rappel aux gardiens, en jours avant l\'arrivée' ],
            [ 'garde_rappel_2_jours', '1', 'Second rappel aux gardiens, en jours avant l\'arrivée' ],
        ] as [ $cle, $valeur, $description ] ) {
            $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO {$p}config_site (cle, valeur, description) VALUES (%s, %s, %s)",
                $cle, $valeur, $description
            ) );
        }
    }
}
