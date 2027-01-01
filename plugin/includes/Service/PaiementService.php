<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\PaiementRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

class PaiementService {

    public function __construct(
        private readonly PaiementRepository $paiement_repo,
        private readonly FactureRepository  $facture_repo,
        private readonly SejourService      $sejour_service,
        private readonly FileService        $file_service,
    ) {}

    public function list_by_sejour( int $sejour_id ): array {
        $this->sejour_service->find_or_fail( $sejour_id );
        return $this->paiement_repo->find_by_sejour( $sejour_id );
    }

    /**
     * Enregistre un paiement pour un séjour.
     * @param array $data { montant, mode, reference?, date_paiement, notes? }
     */
    public function enregistrer( int $sejour_id, array $data ): array {
        $this->sejour_service->find_or_fail( $sejour_id );
        $this->validate( $data );
        $facture = $this->facture_repo->find_by_sejour( $sejour_id );
        // Le numéro couvre aussi le brouillon laissé par une proforma dont le PDF a échoué.
        if ( $facture && ( ( $facture['statut'] ?? '' ) === 'PROFORMA' || str_starts_with( (string) ( $facture['numero'] ?? '' ), 'PF-' ) ) ) {
            throw new ConflictException( 'Une proforma est en cours : réglez-la au lieu de saisir un paiement.' );
        }

        $id = $this->paiement_repo->create( [
            'sejour_id'     => $sejour_id,
            'montant'       => (float) $data['montant'],
            'mode'          => $data['mode'],
            'reference'     => $data['reference'] ?? '',
            'date_paiement' => $data['date_paiement'],
            'notes'         => $data['notes'] ?? '',
        ] );

        $paiement = [ 'id' => $id ] + $data + [ 'sejour_id' => $sejour_id ];

        // Marquer la facture PAYEE si le total encaissé couvre le total facturé
        if ( $facture ) {
            $total_encaisse = $this->paiement_repo->total_encaisse( $sejour_id );
            if ( $total_encaisse >= (float) $facture['montant_total'] ) {
                $this->facture_repo->update( (int) $facture['id'], [ 'statut' => 'PAYEE' ] );
            }
        }

        return array_map( $this->sans_chemin( ... ), $this->paiement_repo->find_by_sejour( $sejour_id ) );
    }

    /** Le chemin interne des photos ne sort pas de l'API. */
    private function sans_chemin( array $paiement ): array {
        unset( $paiement['photo_cheque_path'] );
        return $paiement;
    }

    /** Durée pendant laquelle le gardien revoit les photos de chèque après le départ. */
    private const JOURS_CONSULTATION_GARDIEN = 7;

    /**
     * Paiements d'un séjour : le chemin des photos est remplacé par leur nombre, nul si
     * elles ne sont plus consultables.
     */
    public function list_pour_consultation( int $sejour_id, bool $gardien_seul ): array {
        $visibles = $this->photos_consultables( $this->sejour_service->find_or_fail( $sejour_id ), $gardien_seul );

        return array_map( function ( array $paiement ) use ( $visibles ): array {
            $nb = $visibles ? count( $this->chemins_photos( $paiement ) ) : 0;
            return $this->sans_chemin( $paiement ) + [ 'nb_photos' => $nb ];
        }, $this->paiement_repo->find_by_sejour( $sejour_id ) );
    }

    /** Liens temporaires vers les photos de chèque d'un paiement. */
    public function urls_photos( int $sejour_id, int $paiement_id, bool $gardien_seul ): array {
        if ( ! $this->photos_consultables( $this->sejour_service->find_or_fail( $sejour_id ), $gardien_seul ) ) {
            throw new ForbiddenException( "Les photos ne sont plus consultables : le séjour est terminé depuis plus d'une semaine." );
        }
        foreach ( $this->paiement_repo->find_by_sejour( $sejour_id ) as $paiement ) {
            if ( (int) $paiement['id'] === $paiement_id ) {
                return array_map( fn( $chemin ) => $this->file_service->url_temporaire( $chemin ), $this->chemins_photos( $paiement ) );
            }
        }
        throw new NotFoundException( "Paiement #$paiement_id introuvable pour ce séjour." );
    }

    private function photos_consultables( array $sejour, bool $gardien_seul ): bool {
        if ( ! $gardien_seul ) return true;

        $limite = date( 'Y-m-d', strtotime( $sejour['date_fin'] . ' +' . self::JOURS_CONSULTATION_GARDIEN . ' days' ) );
        return current_time( 'Y-m-d' ) <= $limite;
    }

    private function chemins_photos( array $paiement ): array {
        return (array) ( json_decode( (string) ( $paiement['photo_cheque_path'] ?? '' ), true ) ?: [] );
    }

    /** Refuse de toucher aux justificatifs d'une facture réglée. */
    public function exiger_non_reglee( int $sejour_id ): void {
        $facture = $this->facture_repo->find_by_sejour( $sejour_id );
        if ( $facture && $facture['statut'] === 'PAYEE' ) {
            throw new ImmuabiliteFactureException( $facture['numero'] );
        }
    }

    /**
     * Attache une ou plusieurs photos à un paiement.
     * @param array $files Tableau de ['content' => string, 'mime' => string]
     */
    public function attacher_photos( int $paiement_id, array $files ): void {
        $paths = [];
        foreach ( $files as $i => $file ) {
            $paths[] = $this->file_service->save_cheque( $paiement_id, $file['content'], $file['mime'], $i );
        }
        $this->paiement_repo->update( $paiement_id, [ 'photo_cheque_path' => json_encode( $paths ) ] );
    }

    private function validate( array $data ): void {
        $modes_valides = [ 'CHEQUE', 'VIREMENT', 'ESPECES' ];
        if ( empty( $data['montant'] ) || (float) $data['montant'] <= 0 ) {
            throw new InvalidInputException( 'Le montant doit être supérieur à 0.' );
        }
        if ( ! in_array( $data['mode'] ?? '', $modes_valides, true ) ) {
            throw new InvalidInputException( 'Mode de paiement invalide. Valeurs : ' . implode( ', ', $modes_valides ) );
        }
        if ( empty( $data['date_paiement'] ) ) {
            throw new InvalidInputException( 'La date de paiement est obligatoire.' );
        }
    }
}
