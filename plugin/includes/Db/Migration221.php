<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Périodes où la maison n'est pas à louer, saisies par le responsable location. */
class Migration221 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $collate = $wpdb->get_charset_collate();

        $wpdb->query( "CREATE TABLE IF NOT EXISTS {$p}periode_indisponible (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  date_debut DATE NOT NULL,
  date_fin DATE NOT NULL,
  motif VARCHAR(200) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dates (date_debut, date_fin)
) $collate" );
    }
}
