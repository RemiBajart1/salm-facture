<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Minimum de facturation d'une journée sans nuitée, réglable par le trésorier. */
class Migration210 {

    public static function run(): void {
        global $wpdb;
        // INSERT IGNORE : ne pas écraser une valeur déjà réglée.
        $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->prefix}locagest_config_site (cle, valeur, description) VALUES (%s, %s, %s)",
            'min_personnes_journee',
            '15',
            'Minimum de personnes facturées pour une journée sans nuitée'
        ) );
    }
}
