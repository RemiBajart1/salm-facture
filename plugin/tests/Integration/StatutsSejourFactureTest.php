<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Db\Migration216;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\SejourRepository;

/** Phases calculées d'après les dates, migration des anciens statuts et âge d'une proforma. */
class StatutsSejourFactureTest extends LocagestIntegrationTestCase {

    private function sejour( string $debut, string $fin ): int {
        return ( new SejourRepository() )->create( [
            'date_debut' => $debut, 'date_fin' => $fin, 'nb_nuits' => 2, 'statut' => 'PLANIFIE', 'min_personnes_total' => 40,
        ] );
    }

    private function trouves( string $statut ): array {
        $items = ( new SejourRepository() )->find_paginated( $statut, 0, 20, false, 'ASC' )['items'];
        return array_map( 'intval', array_column( $items, 'id' ) );
    }

    public function test_le_filtre_deduit_la_phase_des_dates(): void {
        $jour   = fn( int $n ) => date( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " $n days" ) );
        $passe  = $this->sejour( $jour( -10 ), $jour( -8 ) );
        $actuel = $this->sejour( $jour( -1 ), $jour( 1 ) );
        $futur  = $this->sejour( $jour( 8 ), $jour( 10 ) );

        $this->assertSame( [ $passe ], $this->trouves( 'TERMINE' ) );
        $this->assertSame( [ $actuel ], $this->trouves( 'EN_COURS' ) );
        $this->assertSame( [ $futur ], $this->trouves( 'PLANIFIE' ) );
    }

    public function test_la_migration_ramene_les_anciens_statuts_a_planifie(): void {
        $table = self::$wpdb->prefix . 'locagest_sejour';
        $id    = $this->sejour( '2027-03-05', '2027-03-07' );
        self::$wpdb->query( "ALTER TABLE {$table} MODIFY COLUMN statut ENUM('NON_CONFIRME','PLANIFIE','EN_COURS','TERMINE','ANNULE') NOT NULL DEFAULT 'PLANIFIE'" );
        self::$wpdb->update( $table, [ 'statut' => 'TERMINE' ], [ 'id' => $id ] );

        Migration216::run();

        $this->assertSame( 'PLANIFIE', self::$wpdb->get_var( "SELECT statut FROM {$table} WHERE id = {$id}" ) );
    }

    public function test_l_age_se_compte_depuis_la_premiere_proforma_de_la_facture_en_cours(): void {
        $repo   = new FactureRepository();
        $table  = self::$wpdb->prefix . 'locagest_facture';
        $sejour = $this->sejour( '2027-03-05', '2027-03-07' );
        $creer  = function ( string $numero, int $heures ) use ( $table, $sejour ) {
            self::$wpdb->query( self::$wpdb->prepare(
                "INSERT INTO {$table} (sejour_id, numero, statut, date_emission, date_echeance, created_at)
                 VALUES (%d, %s, 'INVALIDE', CURDATE(), CURDATE(), NOW() - INTERVAL %d HOUR)",
                $sejour, $numero, $heures
            ) );
        };

        $creer( 'PF-2027-1-1', 1 );
        $this->assertFalse( $repo->proforma_plus_ancienne_que( $sejour, 4 ) );
        $creer( 'PF-2027-1-2', 5 );
        $this->assertTrue( $repo->proforma_plus_ancienne_que( $sejour, 4 ) );
        // Après une facture définitive, le décompte repart de zéro.
        $creer( 'FAC-2027-901', 0 );
        $creer( 'PF-2027-1-3', 0 );
        $this->assertFalse( $repo->proforma_plus_ancienne_que( $sejour, 4 ) );
    }
}
