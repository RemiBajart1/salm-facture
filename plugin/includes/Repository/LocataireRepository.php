<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Transaction;

class LocataireRepository {

    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'locagest_locataire';
    }

    public function find_by_id( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ),
            ARRAY_A
        ) ?: null;
    }

    public function update( int $id, array $data ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->update( $this->table, $data, [ 'id' => $id ] ) );
    }

    /** Recherche par nom ou email (LIKE, max 20 résultats). */
    public function search( string $q ): array {
        global $wpdb;
        $like = '%' . $wpdb->esc_like( $q ) . '%';
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE nom LIKE %s OR email LIKE %s ORDER BY nom ASC LIMIT 20",
                $like,
                $like
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Upsert par email : met à jour le nom et les seules coordonnées fournies si l'email existe déjà.
     * Retourne l'ID du locataire.
     */
    public function upsert_by_email( string $nom, string $email, array $coordonnees = [] ): int {
        global $wpdb;
        $fiche    = [ 'nom' => $nom ] + $coordonnees;
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->table} WHERE email = %s", $email ) );
        if ( $existing ) {
            Transaction::verifier( $wpdb->update( $this->table, $fiche, [ 'id' => $existing ] ) );
            return (int) $existing;
        }
        $vides = [ 'telephone' => '', 'adresse' => '', 'code_postal' => '', 'ville' => '' ];
        Transaction::verifier( $wpdb->insert( $this->table, $fiche + [ 'email' => $email ] + $vides ) );
        return (int) $wpdb->insert_id;
    }
}
