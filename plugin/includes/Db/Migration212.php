<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Compte-rendus de séjour et photos jointes. */
class Migration212 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}compte_rendu (
            sejour_id BIGINT UNSIGNED NOT NULL,
            commentaire TEXT NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            updated_at DATETIME NOT NULL,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            PRIMARY KEY  (sejour_id)
        ) $collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}photo (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            objet VARCHAR(20) NOT NULL,
            objet_id BIGINT UNSIGNED NOT NULL,
            path VARCHAR(255) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_objet (objet, objet_id)
        ) $collate;" );
    }
}
