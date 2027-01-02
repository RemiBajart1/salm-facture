<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Transaction;

/** Demandes de paiement CB (un lien chacune) et leurs checkouts HelloAsso, à part des paiements. */
class PaiementCbRepository {

    private string $demandes;
    private string $checkouts;

    public function __construct() {
        global $wpdb;
        $this->demandes  = $wpdb->prefix . 'locagest_demande_cb';
        $this->checkouts = $wpdb->prefix . 'locagest_checkout_cb';
    }

    public function creer_demande( array $data ): int {
        global $wpdb;
        Transaction::verifier( $wpdb->insert( $this->demandes, $data ) );
        return (int) $wpdb->insert_id;
    }

    public function demande_par_jeton( string $jeton ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->demandes} WHERE jeton = %s", $jeton ), ARRAY_A ) ?: null;
    }

    /** @return list<array> */
    public function demandes( int $sejour_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->demandes} WHERE sejour_id = %d ORDER BY id", $sejour_id ), ARRAY_A ) ?: [];
    }

    public function creer_checkout( array $data ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->insert( $this->checkouts, $data ) );
    }

    /** Checkouts du séjour, avec la demande à laquelle ils répondent. */
    public function checkouts( int $sejour_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT c.*, d.objet, d.auteur_id FROM {$this->checkouts} c JOIN {$this->demandes} d ON d.id = c.demande_id
             WHERE d.sejour_id = %d ORDER BY c.id",
            $sejour_id
        ), ARRAY_A ) ?: [];
    }

    /** Vrai une seule fois : deux notifications ne comptent pas deux paiements. */
    public function marquer_paye( int $id, int $montant_centimes, string $paiement_helloasso ): bool {
        global $wpdb;
        $lignes = $wpdb->update(
            $this->checkouts,
            [ 'etat' => 'PAYE', 'montant_centimes' => $montant_centimes, 'paiement_helloasso' => $paiement_helloasso ],
            [ 'id' => $id, 'etat' => 'EN_ATTENTE' ]
        );
        Transaction::verifier( $lignes );
        return $lignes === 1;
    }
}
