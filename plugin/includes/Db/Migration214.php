<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Checklist : type « LITRES » et relevé de la cuve à fioul à l'ouverture et à la fermeture. */
class Migration214 {

    private const LISTES  = [ 'Ouverture de la maison', 'Fermeture de la maison' ];
    private const LIBELLE = 'Relevé de la cuve à fioul (litres)';

    public static function run(): void {
        global $wpdb;
        $p = $wpdb->prefix . 'locagest_';

        // Une seule fois : un relevé supprimé par l'administrateur ne doit pas revenir.
        $colonne = $wpdb->get_row( "SHOW COLUMNS FROM {$p}checklist_item LIKE 'type'" );
        if ( str_contains( (string) ( $colonne->Type ?? '' ), "'LITRES'" ) ) return;

        $wpdb->query( "ALTER TABLE {$p}checklist_item MODIFY COLUMN type ENUM('CASE','NOMBRE','TEXTE','LITRES') NOT NULL DEFAULT 'CASE'" );

        foreach ( self::LISTES as $nom ) {
            // Liste renommée ou supprimée : rien à ajouter.
            $liste = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$p}checklist WHERE nom = %s LIMIT 1", $nom ) );
            if ( ! $liste ) continue;
            $ordre = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(ordre) FROM {$p}checklist_item WHERE checklist_id = %d", $liste ) );
            $wpdb->insert( "{$p}checklist_item", [
                'checklist_id' => $liste,
                'libelle'      => self::LIBELLE,
                'type'         => 'LITRES',
                'ordre'        => $ordre + 1,
            ] );
        }
    }
}
