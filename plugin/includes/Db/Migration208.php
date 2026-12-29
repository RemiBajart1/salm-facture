<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Bon de réservation : statut NON_CONFIRME, champs de réservation, bons et textes du modèle. */
class Migration208 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $collate = $wpdb->get_charset_collate();

        $wpdb->query( "ALTER TABLE {$p}sejour MODIFY COLUMN statut ENUM('NON_CONFIRME','PLANIFIE','EN_COURS','TERMINE','ANNULE') NOT NULL DEFAULT 'PLANIFIE'" );

        // Ces champs étaient envoyés par le formulaire mais n'avaient pas de colonne.
        $cols = [
            'mode_paiement'        => "VARCHAR(20) NOT NULL DEFAULT ''",
            'date_limite_paiement' => 'DATE NULL',
            'options_presaisies'   => 'TEXT NULL',
            'montant_acompte'      => 'DECIMAL(10,2) NULL',
            'annule_non_confirme'  => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
        foreach ( $cols as $col => $definition ) {
            $exists = (int) $wpdb->get_var( $wpdb->prepare(
                'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
                $p . 'sejour',
                $col
            ) );
            if ( ! $exists ) {
                $wpdb->query( "ALTER TABLE {$p}sejour ADD COLUMN $col $definition" );
            }
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bon_reservation (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sejour_id BIGINT UNSIGNED NOT NULL,
            numero VARCHAR(20) NOT NULL,
            date_generation DATETIME NOT NULL,
            montant_acompte DECIMAL(10,2) NOT NULL,
            pdf_path VARCHAR(500) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY unique_numero (numero),
            KEY idx_sejour (sejour_id)
        ) $collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bon_sequence (
            annee INT NOT NULL,
            dernier_numero INT NOT NULL,
            PRIMARY KEY  (annee)
        ) $collate;" );

        $textes = [
            [ 'bon_introduction', 'Nous avons le plaisir de vous confirmer les informations de votre demande de séjour.', 'Bon de réservation : texte d\'introduction' ],
            [ 'bon_conditions', '', 'Bon de réservation : conditions de réservation' ],
            [ 'bon_pied', '', 'Bon de réservation : pied de page' ],
        ];
        foreach ( $textes as [ $cle, $valeur, $description ] ) {
            $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO {$p}config_site (cle, valeur, description) VALUES (%s, %s, %s)",
                $cle, $valeur, $description
            ) );
        }
    }
}
