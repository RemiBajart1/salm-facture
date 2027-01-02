<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Paiement par carte : mode CB, demandes (liens) et checkouts HelloAsso. */
class Migration218 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $collate = $wpdb->get_charset_collate();

        $wpdb->query( "ALTER TABLE {$p}paiement MODIFY COLUMN mode ENUM('CHEQUE','VIREMENT','ESPECES','CB') NOT NULL" );
        $wpdb->query( "CREATE TABLE IF NOT EXISTS {$p}demande_cb (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sejour_id BIGINT UNSIGNED NOT NULL,
  objet ENUM('ACOMPTE','SOLDE') NOT NULL,
  montant_centimes INT UNSIGNED NOT NULL,
  jeton CHAR(64) NOT NULL,
  auteur_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY unique_jeton (jeton),
  KEY idx_sejour (sejour_id)
) $collate" );
        $wpdb->query( "CREATE TABLE IF NOT EXISTS {$p}checkout_cb (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  demande_id BIGINT UNSIGNED NOT NULL,
  checkout_id BIGINT UNSIGNED NOT NULL,
  montant_centimes INT UNSIGNED NOT NULL,
  redirect_url VARCHAR(1000) NOT NULL,
  etat ENUM('EN_ATTENTE','PAYE') NOT NULL DEFAULT 'EN_ATTENTE',
  paiement_helloasso VARCHAR(40) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_demande (demande_id)
) $collate" );
    }
}
