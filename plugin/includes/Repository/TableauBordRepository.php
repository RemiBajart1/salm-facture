<?php

declare(strict_types=1);

namespace Locagest\Repository;

/** Lectures du tableau de bord trésorier. */
class TableauBordRepository {

    private string $p;

    public function __construct() {
        global $wpdb;
        $this->p = $wpdb->prefix . 'locagest_';
    }

    /** Documents émis ou payés, du séjour le plus récent au plus ancien. */
    public function dernieres_factures( int $limite ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT f.id, f.numero, f.type, f.statut, f.montant_total, s.date_debut, l.nom AS locataire
               FROM {$this->p}facture f
               JOIN {$this->p}sejour s ON s.id = f.sejour_id
               LEFT JOIN {$this->p}locataire l ON l.id = s.locataire_id
              WHERE f.statut IN ('EMISE', 'PAYEE')
              ORDER BY s.date_debut DESC, f.id DESC LIMIT %d",
            $limite
        ), ARRAY_A ) ?: [];
    }

    /** @return array<string,string> Total par type d'item, pour les arrivées de la période. */
    public function poubelles_videes( string $depuis, string $jusqua ): array {
        global $wpdb;
        $lignes = $wpdb->get_results( $wpdb->prepare(
            "SELECT i.type, SUM(CAST(v.valeur AS UNSIGNED)) AS total
               FROM {$this->p}checklist_saisie v
               JOIN {$this->p}checklist_item i ON i.id = v.item_id
               JOIN {$this->p}sejour s ON s.id = v.sejour_id
              WHERE i.type IN ('POUBELLES_ORDURES', 'POUBELLES_RECYCLABLE')
                AND s.statut <> 'ANNULE' AND s.date_debut BETWEEN %s AND %s
              GROUP BY i.type",
            $depuis,
            $jusqua
        ), ARRAY_A ) ?: [];
        return array_column( $lignes, 'total', 'type' );
    }

    /** Premier item « litres » dans l'ordre des listes : c'est le relevé d'arrivée. */
    public function item_releve_arrivee(): int {
        global $wpdb;
        return (int) $wpdb->get_var(
            "SELECT i.id FROM {$this->p}checklist_item i
               JOIN {$this->p}checklist c ON c.id = i.checklist_id
              WHERE i.type = 'LITRES' ORDER BY c.ordre, c.id, i.ordre, i.id LIMIT 1"
        );
    }

    /** Relevés de la cuve des séjours arrivant depuis une date. */
    public function releves_fioul( string $depuis ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT v.item_id, v.valeur, s.date_debut, s.date_fin, l.nom AS locataire
               FROM {$this->p}checklist_saisie v
               JOIN {$this->p}checklist_item i ON i.id = v.item_id
               JOIN {$this->p}sejour s ON s.id = v.sejour_id
               LEFT JOIN {$this->p}locataire l ON l.id = s.locataire_id
              WHERE i.type = 'LITRES' AND s.statut <> 'ANNULE' AND s.date_debut >= %s",
            $depuis
        ), ARRAY_A ) ?: [];
    }
}
