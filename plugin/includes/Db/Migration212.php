<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Statut PROFORMA : facture envoyée au locataire, non réglée et encore annulable. */
class Migration212 {

    public static function run(): void {
        global $wpdb;
        $table   = $wpdb->prefix . 'locagest_facture';
        $colonne = $wpdb->get_row( "SHOW COLUMNS FROM {$table} LIKE 'statut'" );
        if ( $colonne && ! str_contains( $colonne->Type, 'PROFORMA' ) ) {
            $wpdb->query( "ALTER TABLE {$table} MODIFY COLUMN statut ENUM('BROUILLON','EMISE','PAYEE','INVALIDE','PROFORMA') NOT NULL DEFAULT 'BROUILLON'" );
        }
    }
}
