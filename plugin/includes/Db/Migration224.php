<?php

declare(strict_types=1);

namespace Locagest\Db;

/**
 * Checklist : ordures et recyclable comptés séparément. Les types « POUBELLES_* » désignent les
 * poubelles vidées par la collecte, totalisées au tableau de bord même si l'item est renommé.
 */
class Migration224 {

    private const FAITE = 'locagest_migration_224';

    /** @return bool faux si la conversion est à rejouer */
    public static function run(): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'locagest_checklist_item';

        // Une seule fois : un item supprimé ensuite par l'administrateur ne doit pas revenir.
        if ( get_option( self::FAITE ) ) return true;

        $colonne = $wpdb->get_row( "SHOW COLUMNS FROM {$table} LIKE 'type'" );
        if ( ! str_contains( (string) ( $colonne->Type ?? '' ), "'POUBELLES_ORDURES'" ) ) {
            $modifiee = $wpdb->query( "ALTER TABLE {$table} MODIFY COLUMN type ENUM('CASE','NOMBRE','TEXTE','LITRES','TEMPERATURE','POUBELLES','POUBELLES_ORDURES','POUBELLES_RECYCLABLE') NOT NULL DEFAULT 'CASE'" );
            // Sans les nouveaux types, MariaDB enregistrerait un type vide sans erreur.
            if ( $modifiee === false ) return false;
        }

        // Tout ou rien, témoin compris : interrompue, la conversion se rejoue en entier.
        $wpdb->query( 'START TRANSACTION' );
        // Les saisies existantes restent sur l'item d'origine, devenu « ordures ».
        $reussie = self::dedoubler(
            'Nombre de poubelles vidées par la collecte des déchets',
            [ "Nombre de poubelles d'ordures ménagères vidées par la collecte des déchets", 'POUBELLES_ORDURES' ],
            [ 'Nombre de poubelles de recyclable vidées par la collecte des déchets', 'POUBELLES_RECYCLABLE' ],
        ) && self::dedoubler(
            'Nombre de poubelles sorties',
            [ "Nombre de poubelles d'ordures ménagères sorties", 'POUBELLES' ],
            [ 'Nombre de poubelles de recyclable sorties', 'POUBELLES' ],
        );
        if ( ! $reussie ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }
        update_option( self::FAITE, 1 );
        $wpdb->query( 'COMMIT' );
        return true;
    }

    /** @param array{string,string} $ordures @param array{string,string} $recyclable */
    private static function dedoubler( string $libelle, array $ordures, array $recyclable ): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'locagest_checklist_item';

        // Item renommé, supprimé ou retypé : rien à convertir.
        $item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE libelle = %s AND type = 'POUBELLES' LIMIT 1 FOR UPDATE", $libelle ), ARRAY_A );
        // Une lecture en échec rend aussi null : à rejouer.
        if ( ! $item ) return $wpdb->last_error === '';

        $decales = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ordre = ordre + 1 WHERE checklist_id = %d AND ordre > %d", $item['checklist_id'], $item['ordre'] ) );
        return $decales !== false
            && $wpdb->update( $table, [ 'libelle' => $ordures[0], 'type' => $ordures[1] ], [ 'id' => $item['id'] ] ) !== false
            && $wpdb->insert( $table, [
                'checklist_id' => $item['checklist_id'],
                'libelle'      => $recyclable[0],
                'type'         => $recyclable[1],
                'ordre'        => (int) $item['ordre'] + 1,
            ] ) !== false;
    }
}
