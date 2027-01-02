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
     * La facture en cours d'un séjour (hors avoirs, compléments et factures remplacées), ou null.
     */
    public function find_active_by_sejour( int $sejour_id ): ?array {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE sejour_id = %d AND type = 'FACTURE' AND statut != 'INVALIDE' ORDER BY id DESC LIMIT 1",
                $sejour_id
            ),
            ARRAY_A
        ) ?: null;
    }

    /** Factures, compléments et avoirs qui comptent dans ce qui est dû, du plus ancien au plus récent. */
    public function find_documents( int $sejour_id ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE sejour_id = %d AND statut IN ('EMISE', 'PAYEE') ORDER BY id ASC",
                $sejour_id
            ),
            ARRAY_A
        ) ?: [];
    }

    /** Tous les documents émis, factures remplacées comprises. */
    public function find_historique( int $sejour_id ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE sejour_id = %d AND statut <> 'BROUILLON' AND pdf_path <> '' ORDER BY id ASC",
                $sejour_id
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Alias de compatibilité — retourne la facture active.
     */
    public function find_by_sejour( int $sejour_id ): ?array {
        return $this->find_active_by_sejour( $sejour_id );
    }

    /** La première facture du séjour, même remplacée depuis, date-t-elle de plus de N heures ? */
    public function premiere_emission_plus_ancienne_que( int $sejour_id, int $heures ): bool {
        global $wpdb;
        // Comparé en base : created_at et NOW() sont dans le même fuseau.
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT MIN(created_at) < NOW() - INTERVAL %d HOUR FROM {$this->table} WHERE sejour_id = %d",
            $heures, $sejour_id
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

    /**
     * Prochain numéro de la série (FAC ou AV), au format FAC-YYYY-NNN. À appeler dans une transaction : la
     * ligne de séquence reste verrouillée jusqu'à sa validation, et un échec ne laisse pas de trou.
     */
    public function next_numero_dans_transaction( string $serie = 'FAC' ): string {
        global $wpdb;
        $annee = (int) current_time( 'Y' );

        Transaction::verifier( $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$this->seq_table} (annee, serie, dernier_numero) VALUES (%d, %s, 0)
             ON DUPLICATE KEY UPDATE dernier_numero = dernier_numero",
            $annee, $serie
        ) ) );
        $wpdb->query( $wpdb->prepare(
            "SELECT dernier_numero FROM {$this->seq_table} WHERE annee = %d AND serie = %s FOR UPDATE",
            $annee, $serie
        ) );
        Transaction::verifier( $wpdb->query( $wpdb->prepare(
            "UPDATE {$this->seq_table} SET dernier_numero = dernier_numero + 1 WHERE annee = %d AND serie = %s",
            $annee, $serie
        ) ) );
        $num = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT dernier_numero FROM {$this->seq_table} WHERE annee = %d AND serie = %s",
            $annee, $serie
        ) );

        return sprintf( '%s-%d-%03d', $serie, $annee, $num );
    }
}
