<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Transaction;

class FactureRepository {

    private string $table;
    private string $seq_table;

    public function __construct() {
        global $wpdb;
        $this->table     = $wpdb->prefix . 'locagest_facture';
        $this->seq_table = $wpdb->prefix . 'locagest_facture_sequence';
    }

    /**
     * Retourne la facture active (non invalidée) d'un séjour, ou null.
     */
    public function find_active_by_sejour( int $sejour_id ): ?array {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE sejour_id = %d AND statut != 'INVALIDE' ORDER BY id DESC LIMIT 1",
                $sejour_id
            ),
            ARRAY_A
        ) ?: null;
    }

    /**
     * Alias de compatibilité — retourne la facture active.
     */
    public function find_by_sejour( int $sejour_id ): ?array {
        return $this->find_active_by_sejour( $sejour_id );
    }

    /** La première proforma depuis la dernière facture du séjour date-t-elle de plus de N heures ? */
    public function proforma_plus_ancienne_que( int $sejour_id, int $heures ): bool {
        global $wpdb;
        // Comparé en base : created_at et NOW() sont dans le même fuseau.
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT MIN(created_at) < NOW() - INTERVAL %d HOUR FROM {$this->table}
             WHERE sejour_id = %d AND LEFT(numero,3) = 'PF-'
               AND id > (SELECT COALESCE(MAX(id), 0) FROM {$this->table} WHERE sejour_id = %d AND LEFT(numero,3) = 'FAC')",
            $heures, $sejour_id, $sejour_id
        ) );
    }

    /** Met à la file, jusqu'à la fin de la transaction, les écritures de facture d'un même séjour. */
    public function verrouiller_sejour( int $sejour_id ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->query( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}locagest_sejour WHERE id = %d FOR UPDATE",
            $sejour_id
        ) ) );
    }

    /** Toutes les factures d'un séjour, annulées comprises : sert à numéroter ses proformas. */
    public function count_by_sejour( int $sejour_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table} WHERE sejour_id = %d", $sejour_id ) );
    }

    public function find_by_id( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ),
            ARRAY_A
        ) ?: null;
    }

    public function create( array $data ): int {
        global $wpdb;
        $wpdb->insert( $this->table, $data );
        return (int) $wpdb->insert_id;
    }

    public function update( int $id, array $data ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->update( $this->table, $data, [ 'id' => $id ] ) );
    }

    /** Une proforma n'est pas un document légal : elle disparaît une fois la facture émise. */
    public function supprimer_proforma( int $id ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$this->table} WHERE id = %d AND LEFT(numero, 3) = 'PF-'",
            $id
        ) ) );
    }

    /**
     * Prochain numéro de facture, au format FAC-YYYY-NNN. À appeler dans une transaction : la
     * ligne de séquence reste verrouillée jusqu'à sa validation, et un échec ne laisse pas de trou.
     */
    public function next_numero_dans_transaction(): string {
        global $wpdb;
        $annee = (int) current_time( 'Y' );

        Transaction::verifier( $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$this->seq_table} (annee, dernier_numero) VALUES (%d, 0)
             ON DUPLICATE KEY UPDATE dernier_numero = dernier_numero",
            $annee
        ) ) );
        $wpdb->query( $wpdb->prepare(
            "SELECT dernier_numero FROM {$this->seq_table} WHERE annee = %d FOR UPDATE",
            $annee
        ) );
        Transaction::verifier( $wpdb->query( $wpdb->prepare(
            "UPDATE {$this->seq_table} SET dernier_numero = dernier_numero + 1 WHERE annee = %d",
            $annee
        ) ) );
        $num = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT dernier_numero FROM {$this->seq_table} WHERE annee = %d",
            $annee
        ) );

        return sprintf( 'FAC-%d-%03d', $annee, $num );
    }
}
