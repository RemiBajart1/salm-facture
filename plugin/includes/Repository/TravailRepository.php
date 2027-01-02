<?php

declare(strict_types=1);

namespace Locagest\Repository;

class TravailRepository {

    private string $travail;
    private string $reponse;
    private string $piece;
    private string $categorie;

    public function __construct() {
        global $wpdb;
        $this->travail   = $wpdb->prefix . 'locagest_travail';
        $this->reponse   = $wpdb->prefix . 'locagest_travail_reponse';
        $this->piece     = $wpdb->prefix . 'locagest_piece';
        $this->categorie = $wpdb->prefix . 'locagest_piece_categorie';
    }

    /** Signalements avec leur lieu, le statut de la dernière réponse, le nombre de réponses et la dernière activité. */
    private function select(): string {
        return "SELECT t.*, p.nom AS piece_nom, p.categorie_id, c.nom AS categorie_nom,
                       (SELECT r.statut FROM {$this->reponse} r WHERE r.travail_id = t.id ORDER BY r.id DESC LIMIT 1) AS statut,
                       (SELECT COUNT(*) FROM {$this->reponse} r WHERE r.travail_id = t.id) AS nb_reponses,
                       COALESCE((SELECT MAX(r.created_at) FROM {$this->reponse} r WHERE r.travail_id = t.id), t.created_at) AS derniere_activite
                FROM {$this->travail} t
                JOIN {$this->piece} p ON p.id = t.piece_id
                JOIN {$this->categorie} c ON c.id = p.categorie_id";
    }

    public function find_all(): array {
        global $wpdb;
        return $wpdb->get_results( "{$this->select()} ORDER BY derniere_activite DESC, t.id DESC", ARRAY_A ) ?: [];
    }

    public function find( int $id ): ?array {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "{$this->select()} WHERE t.id = %d", $id ), ARRAY_A ) ?: null;
    }

    public function create( array $data ): int {
        global $wpdb;
        $this->verifier( $wpdb->insert( $this->travail, $data + [ 'created_at' => current_time( 'mysql' ) ] ) );
        return (int) $wpdb->insert_id;
    }

    public function update( int $id, array $data ): void {
        global $wpdb;
        $this->verifier( $wpdb->update( $this->travail, $data, [ 'id' => $id ] ) );
    }

    public function find_reponses( int $travail_id ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$this->reponse} WHERE travail_id = %d ORDER BY id", $travail_id ),
            ARRAY_A
        ) ?: [];
    }

    public function create_reponse( array $data ): void {
        global $wpdb;
        $this->verifier( $wpdb->insert( $this->reponse, $data + [ 'created_at' => current_time( 'mysql' ) ] ) );
    }

    /** L'auteur et la date d'origine ne changent pas. */
    public function update_reponse( int $id, string $statut, string $commentaire ): void {
        global $wpdb;
        $this->verifier( $wpdb->update( $this->reponse, compact( 'statut', 'commentaire' ), [ 'id' => $id ] ) );
    }

    private function verifier( int|bool $resultat ): void {
        if ( $resultat === false ) {
            throw new \RuntimeException( 'Écriture des travaux en échec.' );
        }
    }
}
