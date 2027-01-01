<?php

declare(strict_types=1);

namespace Locagest\Db;

/** « En cours » et « Terminé » se déduisent des dates : le statut ne garde que la réservation. */
class Migration216 {

    public static function run(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'locagest_sejour';
        $wpdb->query( "UPDATE {$table} SET statut = 'PLANIFIE' WHERE statut IN ('EN_COURS','TERMINE')" );
        $wpdb->query( "ALTER TABLE {$table} MODIFY COLUMN statut ENUM('NON_CONFIRME','PLANIFIE','ANNULE') NOT NULL DEFAULT 'PLANIFIE'" );
    }
}
