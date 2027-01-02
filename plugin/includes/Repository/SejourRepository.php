<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Transaction;

class SejourRepository {

    private string $table;
    private string $table_locataire;
    private string $table_facture;
    private string $table_ligne;
    private string $table_bon;

    public function __construct() {
        global $wpdb;
        $this->table           = $wpdb->prefix . 'locagest_sejour';
        $this->table_locataire = $wpdb->prefix . 'locagest_locataire';
        $this->table_facture   = $wpdb->prefix . 'locagest_facture';
        $this->table_ligne     = $wpdb->prefix . 'locagest_ligne_sejour';
        $this->table_bon       = $wpdb->prefix . 'locagest_bon_reservation';
    }

    /** SELECT de base avec JOIN locataire (snapshots nom / email / téléphone). */
    private function select_with_locataire(): string {
        return "SELECT s.*,
                       l.nom       AS locataire_nom_snapshot,
                       l.email     AS locataire_email_snapshot,
                       l.telephone AS locataire_telephone_snapshot,
                       l.adresse   AS locataire_adresse_snapshot,
                       l.code_postal AS locataire_code_postal_snapshot,
                       l.ville     AS locataire_ville_snapshot,
                       (SELECT f.numero FROM {$this->table_facture} f
                         WHERE f.sejour_id = s.id AND f.statut IN ('EMISE', 'PAYEE') AND f.correction_ouverte_le IS NOT NULL
                         ORDER BY f.id DESC LIMIT 1) AS facture_en_correction,
                       (SELECT e.numero FROM {$this->table_facture} e
                         WHERE e.sejour_id = s.id AND e.type = 'FACTURE' AND e.statut IN ('EMISE', 'PAYEE')
                         ORDER BY e.id DESC LIMIT 1) AS facture_active,
                       -- Un complément impayé suffit à garder le séjour « Facturé »
                       (SELECT a.statut FROM {$this->table_facture} a
                         WHERE a.sejour_id = s.id AND a.type IN ('FACTURE', 'COMPLEMENT') AND a.statut IN ('EMISE', 'PAYEE')
                         ORDER BY a.statut = 'EMISE' DESC, a.id DESC LIMIT 1) AS facture_statut,
                       (SELECT b.numero FROM {$this->table_bon} b
                         WHERE b.sejour_id = s.id ORDER BY b.id DESC LIMIT 1) AS bon_numero
                FROM {$this->table} s
                LEFT JOIN {$this->table_locataire} l ON s.locataire_id = l.id";
    }

    public function find_by_id( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( "{$this->select_with_locataire()} WHERE s.id = %d", $id ),
            ARRAY_A
        ) ?: null;
    }

    /** Séjours non annulés qui ont au moins un jour entre ces deux dates (incluses). */
    public function find_entre( string $depuis, string $jusqua ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE statut <> 'ANNULE' AND date_debut <= %s AND date_fin >= %s ORDER BY date_debut, id",
            $jusqua, $depuis
        ), ARRAY_A ) ?: [];
    }

    /** Un autre séjour confirmé est-il arrivé entre ces deux dates (incluses) ? */
    public function existe_arrivee_entre( int $sejour_id, string $depuis, string $jusqua ): bool {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT 1 FROM {$this->table}
             WHERE id <> %d AND date_debut BETWEEN %s AND %s AND statut NOT IN ('ANNULE', 'NON_CONFIRME')
             LIMIT 1",
            $sejour_id,
            $depuis,
            $jusqua
        ) );
    }

    /** Retourne le séjour en cours (basé sur la date du jour) ou null. */
    public function find_current(): ?array {
        global $wpdb;
        $today = current_time( 'Y-m-d' );
        return $wpdb->get_row(
            $wpdb->prepare(
                "{$this->select_with_locataire()}
                 WHERE s.date_debut <= %s AND s.date_fin >= %s AND s.statut NOT IN ('ANNULE', 'NON_CONFIRME')
                 ORDER BY s.date_debut ASC LIMIT 1",
                $today,
                $today
            ),
            ARRAY_A
        ) ?: null;
    }

    /**
     * Liste paginée avec filtre optionnel sur le statut.
     * @param bool $actifs_only Si true, exclut les séjours dont date_fin < aujourd'hui
     * @param string $order 'ASC' ou 'DESC' pour le tri par date_debut
     * @param ?string $recherche N° de bon ou de facture, nom ou email du locataire, objet du séjour (partiel)
     * @param ?string $date 'YYYY-MM-DD' : séjours présents ce jour-là
     * @return array{items: array, total: int, page: int, size: int}
     */
    public function find_paginated( ?string $statut, int $page, int $size, bool $actifs_only = false, string $order = 'DESC', ?string $recherche = null, ?string $date = null, bool $sans_annules = false ): array {
        global $wpdb;
        $offset = $page * $size;
        $order  = $order === 'ASC' ? 'ASC' : 'DESC';

        $where_parts = [];
        $params      = [];

        // Avec un paramètre : la requête sans paramètre ignore la clause WHERE.
        if ( $sans_annules ) {
            $where_parts[] = 's.statut <> %s';
            $params[]      = 'ANNULE';
        }
        // « En cours » et « Terminé » ne sont pas enregistrés : ce sont des dates d'un séjour confirmé.
        $dates = [
            'PLANIFIE' => 's.date_debut > %s',
            'EN_COURS' => '%s BETWEEN s.date_debut AND s.date_fin',
            'TERMINE'  => 's.date_fin < %s',
        ];
        if ( isset( $dates[ (string) $statut ] ) ) {
            $where_parts[] = "s.statut = 'PLANIFIE' AND {$dates[ $statut ]}";
            $params[]      = current_time( 'Y-m-d' );
        } elseif ( $statut ) {
            $where_parts[] = 's.statut = %s';
            $params[]      = $statut;
        }
        if ( $actifs_only ) {
            $where_parts[] = 's.date_fin >= %s';
            $params[]      = current_time( 'Y-m-d' );
        }

        if ( $date ) {
            $where_parts[] = '%s BETWEEN s.date_debut AND s.date_fin';
            $params[]      = $date;
        }
        if ( $recherche ) {
            // Tous les numéros émis sont cherchés, y compris remplacés ou annulés.
            $where_parts[] = "(s.objet_sejour LIKE %s
                OR EXISTS (SELECT 1 FROM {$this->table_locataire} lr WHERE lr.id = s.locataire_id AND (lr.nom LIKE %s OR lr.email LIKE %s))
                OR EXISTS (SELECT 1 FROM {$this->table_bon} br WHERE br.sejour_id = s.id AND br.numero LIKE %s)
                OR EXISTS (SELECT 1 FROM {$this->table_facture} fr WHERE fr.sejour_id = s.id AND fr.numero LIKE %s))";
            $like   = '%' . $wpdb->esc_like( $recherche ) . '%';
            $params = array_merge( $params, array_fill( 0, 5, $like ) );
        }

        $where_clause = $where_parts ? 'WHERE ' . implode( ' AND ', $where_parts ) : '';

        if ( $params ) {
            $count_sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table} s $where_clause", ...$params );
            $total     = (int) $wpdb->get_var( $count_sql );
            $items_sql = $wpdb->prepare(
                "{$this->select_with_locataire()} $where_clause ORDER BY s.date_debut $order, s.id $order LIMIT %d OFFSET %d",
                ...array_merge( $params, [ $size, $offset ] )
            );
        } else {
            $total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table}" );
            $items_sql = $wpdb->prepare(
                "{$this->select_with_locataire()} ORDER BY s.date_debut $order, s.id $order LIMIT %d OFFSET %d",
                $size, $offset
            );
        }

        $items = $wpdb->get_results( $items_sql, ARRAY_A ) ?: [];
        return [ 'items' => $items, 'total' => $total, 'page' => $page, 'size' => $size ];
    }

    /** Statut, date d'arrivée et montant facturé des séjours arrivant depuis une date. */
    public function find_pour_statistiques( string $depuis ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT s.id, s.statut, s.date_debut,
                        (SELECT SUM(f.montant_total) FROM {$this->table_facture} f
                          WHERE f.sejour_id = s.id AND f.statut IN ('EMISE', 'PAYEE')) AS montant_facture,
                        NOT EXISTS (SELECT 1 FROM {$this->table_facture} g
                          WHERE g.sejour_id = s.id AND g.type = 'FACTURE' AND g.statut IN ('EMISE', 'PAYEE')) AS sans_facture_finale
                 FROM {$this->table} s WHERE s.date_debut >= %s",
                $depuis
            ),
            ARRAY_A
        ) ?: [];
    }

    /** Dates et statut des séjours non annulés qui ne sont pas terminés : rien sur le locataire. */
    public function find_occupations( string $jour ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT date_debut, date_fin, statut FROM {$this->table}
             WHERE statut <> 'ANNULE' AND date_fin >= %s ORDER BY date_debut, id",
            $jour
        ), ARRAY_A ) ?: [];
    }

    /** Nombre de séjours non annulés touchant la période, bornes comprises. */
    public function compter_entre( string $debut, string $fin ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE statut <> 'ANNULE' AND date_debut <= %s AND date_fin >= %s",
            $fin, $debut
        ) );
    }

    /**
     * Séjours non annulés occupant ces dates. Un départ le jour d'une arrivée n'est pas un chevauchement ;
     * deux journées à la même date en sont un.
     *
     * @param int $exclure Séjour en cours de modification, 0 à la création.
     */
    public function find_chevauchements( string $debut, string $fin, int $exclure = 0 ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "{$this->select_with_locataire()}
                 WHERE s.statut <> 'ANNULE' AND s.id <> %d
                   AND ((s.date_debut < %s AND s.date_fin > %s) OR (s.date_debut = %s AND s.date_fin = %s))
                 ORDER BY s.date_debut ASC, s.id ASC",
                $exclure, $fin, $debut, $debut, $fin
            ),
            ARRAY_A
        ) ?: [];
    }

    public function create( array $data ): int {
        global $wpdb;
        Transaction::verifier( $wpdb->insert( $this->table, $data ) );
        return (int) $wpdb->insert_id;
    }

    public function update( int $id, array $data ): void {
        global $wpdb;
        Transaction::verifier( $wpdb->update( $this->table, $data, [ 'id' => $id ] ) );
    }
}
