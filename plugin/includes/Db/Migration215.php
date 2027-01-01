<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Règles comptables : avoirs et compléments, données figées par document, correction ouverte. */
class Migration215 {

    public static function run(): void {
        global $wpdb;
        $p = $wpdb->prefix . 'locagest_';

        $colonnes = [
            'type'                  => "ENUM('FACTURE','COMPLEMENT','AVOIR') NOT NULL DEFAULT 'FACTURE'",
            'facture_origine_id'    => 'BIGINT UNSIGNED NULL',
            'paiement_anterieur_id' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'lignes_snapshot'       => 'LONGTEXT NULL',
            'periode_snapshot'      => 'VARCHAR(255) NULL',
            'mention_tva_snapshot'  => "VARCHAR(200) NOT NULL DEFAULT ''",
            'pdf_origine_path'      => "VARCHAR(500) NOT NULL DEFAULT ''",
            'correction_ouverte_le' => 'DATETIME NULL',
        ];
        foreach ( $colonnes as $nom => $definition ) {
            if ( ! $wpdb->get_results( "SHOW COLUMNS FROM {$p}facture LIKE '{$nom}'" ) ) {
                $wpdb->query( "ALTER TABLE {$p}facture ADD COLUMN {$nom} {$definition}" );
            }
        }

        // Les avoirs ont leur propre suite de numéros.
        if ( ! $wpdb->get_results( "SHOW COLUMNS FROM {$p}facture_sequence LIKE 'serie'" ) ) {
            $wpdb->query( "ALTER TABLE {$p}facture_sequence ADD COLUMN serie VARCHAR(4) NOT NULL DEFAULT 'FAC', DROP PRIMARY KEY, ADD PRIMARY KEY (annee, serie)" );
        }

        $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$p}config_site (cle, valeur, description) VALUES (%s, %s, %s)",
            'mention_tva', 'TVA non applicable, art. 293 B du CGI', 'Mention de TVA portée sur les factures'
        ) );

        self::figer_les_factures_existantes( $p );
    }

    /** Les factures en cours verrouillent la saisie : ses lignes sont celles qui ont été facturées. */
    private static function figer_les_factures_existantes( string $p ): void {
        global $wpdb;
        $factures = $wpdb->get_results(
            "SELECT f.id, f.sejour_id, s.statut AS statut_sejour, s.date_debut, s.date_fin, s.nb_nuits
             FROM {$p}facture f JOIN {$p}sejour s ON s.id = f.sejour_id
             WHERE f.statut IN ('EMISE','PAYEE') AND f.lignes_snapshot IS NULL",
            ARRAY_A
        );
        foreach ( $factures as $f ) {
            $lignes = $wpdb->get_results( $wpdb->prepare(
                "SELECT type_ligne, libelle, quantite, prix_unitaire, prix_total FROM {$p}ligne_sejour WHERE sejour_id = %d ORDER BY ordre, id",
                $f['sejour_id']
            ), ARRAY_A );
            if ( $f['statut_sejour'] === 'ANNULE' ) {
                $lignes = array_values( array_filter( $lignes, fn( $l ) => in_array( $l['type_ligne'], [ 'HEBERGEMENT', 'ENERGIE' ], true ) ) );
            }
            $wpdb->update( "{$p}facture", [
                'lignes_snapshot'  => json_encode( $lignes, JSON_UNESCAPED_UNICODE ),
                'periode_snapshot' => json_encode( [ 'date_debut' => $f['date_debut'], 'date_fin' => $f['date_fin'], 'nb_nuits' => $f['nb_nuits'] ] ),
            ], [ 'id' => $f['id'] ] );
        }
    }
}
