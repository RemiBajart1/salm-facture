<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Domain\Enums\StatutFacture;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

class SupplementService {

    public function __construct(
        private readonly LigneSejourRepository $ligne_repo,
        private readonly ConfigItemRepository  $item_repo,
        private readonly SejourService         $sejour_service,
        private readonly ?FactureRepository    $facture_repo = null,
        private readonly ?EmailService         $email_service = null,
    ) {}

    /**
     * Ajoute un supplément (catalogue ou libre) à un séjour.
     * @param array $data {
     *   type: 'SUPPLEMENT'|'LIBRE',
     *   config_item_id?: int,    // Si SUPPLEMENT
     *   libelle?: string,        // Si LIBRE
     *   prix_unitaire?: float,   // Si LIBRE
     *   quantite: float,
     * }
     */
    public function ajouter( int $sejour_id, array $data ): array {
        $sejour = $this->sejour_service->find_or_fail( $sejour_id );
        SejourService::check_non_annule( $sejour );
        $this->check_facture_not_locked( $sejour_id );
        $type = $data['type'] ?? 'SUPPLEMENT';

        if ( $type === 'SUPPLEMENT' ) {
            return $this->ajouter_catalogue( $sejour, $data );
        }
        return $this->ajouter_libre( $sejour, $data );
    }

    /** Retire un supplément (catalogue ou libre) saisi sur ce séjour. */
    public function retirer( int $sejour_id, int $ligne_id ): void {
        SejourService::check_non_annule( $this->sejour_service->find_or_fail( $sejour_id ) );
        $this->check_facture_not_locked( $sejour_id );
        $ligne = $this->ligne_repo->find_by_id( $ligne_id );
        if ( ! $ligne || (int) $ligne['sejour_id'] !== $sejour_id || ! in_array( $ligne['type_ligne'], [ 'SUPPLEMENT', 'LIBRE' ], true ) ) {
            throw new NotFoundException( "Supplément #$ligne_id introuvable sur ce séjour." );
        }
        $item = ! empty( $ligne['config_item_id'] ) ? $this->item_repo->find_by_id( (int) $ligne['config_item_id'] ) : null;
        if ( ! empty( $item['obligatoire'] ) ) {
            throw new InvalidInputException( 'Un item obligatoire ne peut pas être retiré (indiquer « déjà membre »).' );
        }
        $this->ligne_repo->delete( $ligne_id );
    }

    private function ajouter_catalogue( array $sejour, array $data ): array {
        $sejour_id = (int) $sejour['id'];
        if ( empty( $data['config_item_id'] ) ) {
            throw new InvalidInputException( 'config_item_id requis pour un supplément catalogue.' );
        }
        $item = $this->item_repo->find_by_id( (int) $data['config_item_id'] );
        if ( ! $item || ! $item['actif'] ) {
            throw new NotFoundException( "Item catalogue #{$data['config_item_id']} introuvable ou inactif." );
        }

        if ( FactureCalculService::est_chauffage( $item ) && (int) ( $sejour['nb_nuits'] ?? 0 ) > 0 ) {
            throw new InvalidInputException( "Le chauffage en option est réservé aux journées sans nuitée." );
        }

        if ( (bool) ( $item['obligatoire'] ?? false ) ) {
            return $this->ajouter_obligatoire( $sejour_id, $item, $data );
        }

        $this->exiger_nombre( $data['quantite'] ?? 1, 'La quantité' );
        // Quantité = 1 si unité SEJOUR
        $quantite = $item['unite'] === 'SEJOUR' ? 1.0 : max( 1.0, (float) ( $data['quantite'] ?? 1 ) );
        $total    = round( $quantite * (float) $item['prix_unitaire'], 2 );

        $existing = $this->ligne_repo->find_by_sejour_and_config_item( $sejour_id, (int) $item['id'] );
        if ( $existing ) {
            $this->ligne_repo->update( (int) $existing['id'], [
                'libelle'       => $item['libelle'],
                'quantite'      => $quantite,
                'prix_unitaire' => $item['prix_unitaire'],
                'prix_total'    => $total,
                'statut'        => 'CONFIRME',
            ] );
            return $this->ligne_repo->find_by_id( (int) $existing['id'] );
        }

        $id = $this->ligne_repo->create( [
            'sejour_id'      => $sejour_id,
            'type_ligne'     => 'SUPPLEMENT',
            'libelle'        => $item['libelle'],
            'quantite'       => $quantite,
            'prix_unitaire'  => $item['prix_unitaire'],
            'prix_total'     => $total,
            'config_item_id' => $item['id'],
            'statut'         => 'CONFIRME',
        ] );

        return $this->ligne_repo->find_by_id( $id );
    }

    /**
     * Upsert d'un item obligatoire (ex: carte de membre).
     * Si quantite = 0 : "déjà membre", prix_total = 0.
     * Remplace toute ligne existante pour ce config_item sur ce séjour.
     */
    private function ajouter_obligatoire( int $sejour_id, array $item, array $data ): array {
        $this->exiger_nombre( $data['quantite'] ?? 1, 'La quantité' );
        $deja_membre = isset( $data['quantite'] ) && (float) $data['quantite'] === 0.0;
        $quantite    = $deja_membre ? 0.0 : 1.0;
        $prix        = (float) $item['prix_unitaire'];
        $total       = $deja_membre ? 0.0 : round( $prix, 2 );
        $libelle     = $deja_membre
            ? $item['libelle'] . ' – Déjà membre pour l\'année civile'
            : $item['libelle'];

        $existing = $this->ligne_repo->find_by_sejour_and_config_item( $sejour_id, (int) $item['id'] );
        if ( $existing ) {
            $this->ligne_repo->update( (int) $existing['id'], [
                'libelle'       => $libelle,
                'quantite'      => $quantite,
                'prix_unitaire' => $prix,
                'prix_total'    => $total,
                'statut'        => 'CONFIRME',
            ] );
            return $this->ligne_repo->find_by_id( (int) $existing['id'] );
        }

        $id = $this->ligne_repo->create( [
            'sejour_id'      => $sejour_id,
            'type_ligne'     => 'SUPPLEMENT',
            'libelle'        => $libelle,
            'quantite'       => $quantite,
            'prix_unitaire'  => $prix,
            'prix_total'     => $total,
            'config_item_id' => (int) $item['id'],
            'statut'         => 'CONFIRME',
        ] );

        return $this->ligne_repo->find_by_id( $id );
    }

    private function exiger_nombre( mixed $valeur, string $nom ): void {
        if ( ! is_numeric( $valeur ) || $valeur < 0 ) {
            throw new InvalidInputException( "$nom doit être un nombre positif ou nul." );
        }
    }

    private function check_facture_not_locked( int $sejour_id ): void {
        if ( ! $this->facture_repo ) return;
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        if ( StatutFacture::verrouillee( $facture ) ) {
            throw new ImmuabiliteFactureException( $facture['numero'] );
        }
    }

    private function ajouter_libre( array $sejour, array $data ): array {
        if ( empty( $data['libelle'] ) ) {
            throw new InvalidInputException( 'Le libellé est obligatoire pour une saisie libre.' );
        }
        $this->exiger_nombre( $data['prix_unitaire'] ?? null, 'Le prix unitaire' );
        $this->exiger_nombre( $data['quantite'] ?? 1, 'La quantité' );

        $quantite = max( 0.001, (float) ( $data['quantite'] ?? 1 ) );
        $total    = round( $quantite * (float) $data['prix_unitaire'], 2 );

        $id = $this->ligne_repo->create( [
            'sejour_id'     => (int) $sejour['id'],
            'type_ligne'    => 'LIBRE',
            'libelle'       => $data['libelle'],
            'quantite'      => $quantite,
            'prix_unitaire' => (float) $data['prix_unitaire'],
            'prix_total'    => $total,
            'statut'        => 'CONFIRME',
        ] );

        // Saisie hors catalogue : pas de validation, une simple alerte.
        $this->email_service?->alerter_item_ajoute( $sejour, $data['libelle'], $total );

        return $this->ligne_repo->find_by_id( $id );
    }
}
