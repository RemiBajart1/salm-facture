<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Transaction;

class GardeRepository {

    private string $table;
    private string $table_sejour;

    public function __construct() {
        global $wpdb;
        $this->table        = $wpdb->prefix . 'locagest_garde';
        $this->table_sejour = $wpdb->prefix . 'locagest_sejour';
    }

    public function find( int $sejour_id, int $user_id ): ?array {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE sejour_id = %d AND user_id = %d", $sejour_id, $user_id ),
            ARRAY_A
        ) ?: null;
    }

    /** @param int[] $sejour_ids */
    public function find_par_sejours( array $sejour_ids ): array {
        global $wpdb;
        if ( ! $sejour_ids ) return [];
        $jokers = implode( ',', array_fill( 0, count( $sejour_ids ), '%d' ) );
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE sejour_id IN ($jokers) ORDER BY updated_at, user_id", ...$sejour_ids ),
            ARRAY_A
        ) ?: [];
    }

    /** Gardes de séjours confirmés arrivant entre ces deux dates (incluses). */
    public function find_a_rappeler( string $depuis, string $jusqua ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT g.*, s.date_debut, s.date_fin FROM {$this->table} g
             JOIN {$this->table_sejour} s ON s.id = g.sejour_id
             WHERE s.statut = 'PLANIFIE' AND s.date_debut BETWEEN %s AND %s",
            $depuis, $jusqua
        ), ARRAY_A ) ?: [];
    }

    /** Locations confirmées arrivant entre ces deux dates (incluses). */
    public function find_arrivant( string $depuis, string $jusqua ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$this->table_sejour} WHERE statut = 'PLANIFIE' AND date_debut BETWEEN %s AND %s",
            $depuis, $jusqua
        ), ARRAY_A ) ?: [];
    }

    public function marquer_alerte( int $sejour_id, string $date_debut ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->update( $this->table_sejour, [ 'alerte_garde_pour' => $date_debut ], [ 'id' => $sejour_id ] ) );
    }

    /** @param array{arrivee:string,depart:string}|null $presence absente : tout le séjour */
    public function ajouter( int $sejour_id, int $user_id, ?array $presence = null ): void {
        global $wpdb;
        // IGNORE : deux demandes simultanées du même gardien ne sont pas une erreur.
        Transaction::verifier( $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$this->table} (sejour_id, user_id, updated_at) VALUES (%d, %d, %s)",
            $sejour_id, $user_id, current_time( 'mysql' )
        ) ) );
        if ( $presence ) {
            Transaction::verifier( $wpdb->update( $this->table,
                [ 'arrivee' => $presence['arrivee'], 'depart' => $presence['depart'] ],
                [ 'sejour_id' => $sejour_id, 'user_id' => $user_id ] ) );
        }
    }

    /** @param array<string,string> $envoyes colonnes de rappel => date d'arrivée rappelée */
    public function marquer_rappel( int $sejour_id, int $user_id, array $envoyes ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->update( $this->table, $envoyes, [ 'sejour_id' => $sejour_id, 'user_id' => $user_id ] ) );
    }

    public function supprimer( int $sejour_id, int $user_id ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->delete( $this->table, [ 'sejour_id' => $sejour_id, 'user_id' => $user_id ] ) );
    }
}
