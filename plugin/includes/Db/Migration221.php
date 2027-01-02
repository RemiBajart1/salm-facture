<?php

declare(strict_types=1);

namespace Locagest\Db;

/**
 * Checklist : types « TEMPERATURE » (0 à 99 °C) et « POUBELLES » (0 à 10), texte d'aide par item,
 * un relevé de température par chauffe-eau (il y en a deux).
 */
class Migration221 {

    private const TEMPERATURES = 'Relevés de température des chauffe-eau';
    private const POUBELLES    = [ 'Nombre de poubelles vidées par la collecte des déchets', 'Nombre de poubelles sorties' ];

    public static function run(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'locagest_checklist_item';

        if ( ! $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'aide'" ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN aide VARCHAR(500) NOT NULL DEFAULT ''" );
        }

        // Conversion une seule fois : les choix ultérieurs de l'administrateur sont conservés.
        $colonne = $wpdb->get_row( "SHOW COLUMNS FROM {$table} LIKE 'type'" );
        if ( str_contains( (string) ( $colonne->Type ?? '' ), "'TEMPERATURE'" ) ) return;

        $wpdb->query( "ALTER TABLE {$table} MODIFY COLUMN type ENUM('CASE','NOMBRE','TEXTE','LITRES','TEMPERATURE','POUBELLES') NOT NULL DEFAULT 'CASE'" );

        // Les saisies existantes sont conservées, même hors des nouvelles bornes.
        foreach ( self::POUBELLES as $libelle ) {
            $wpdb->update( $table, [ 'type' => 'POUBELLES' ], [ 'libelle' => $libelle, 'type' => 'NOMBRE' ] );
        }

        // Item renommé, supprimé ou retypé : rien à convertir.
        $item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE libelle = %s AND type = 'TEXTE' LIMIT 1", self::TEMPERATURES ), ARRAY_A );
        if ( ! $item ) return;

        $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ordre = ordre + 1 WHERE checklist_id = %d AND ordre > %d", $item['checklist_id'], $item['ordre'] ) );
        $wpdb->update( $table, [ 'libelle' => 'Température du chauffe-eau 1', 'type' => 'TEMPERATURE' ], [ 'id' => $item['id'] ] );
        $wpdb->insert( $table, [
            'checklist_id' => $item['checklist_id'],
            'libelle'      => 'Température du chauffe-eau 2',
            'type'         => 'TEMPERATURE',
            'ordre'        => (int) $item['ordre'] + 1,
        ] );
    }
}
