<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\PaiementRepository;
use Locagest\Utils\Transaction;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

/**
 * Réception de l'acompte d'un séjour : un seul par séjour, corrigeable tant qu'aucune facture
 * n'est établie. Il est ensuite déduit comme tout paiement.
 */
class AcompteService {

    private const MODES = [ 'CHEQUE', 'VIREMENT' ];

    public function __construct(
        private readonly PaiementRepository    $paiement_repo,
        private readonly FactureService        $facture_service,
        private readonly BonReservationService $bon_service,
        private readonly FileService           $file_service,
    ) {}

    /** @return array { montant_propose, modifiable, acompte: ?array } */
    public function consulter( int $sejour_id ): array {
        // Montant retenu sur le bon de réservation ; vérifie aussi que le séjour existe.
        $propose = (float) $this->bon_service->lister( $sejour_id )['acompte'];
        $acompte = $this->trouver( $sejour_id );
        if ( $acompte ) {
            $acompte['nb_photos'] = count( self::photos( $acompte ) );
            unset( $acompte['photo_cheque_path'] );
        }
        return [
            'montant_propose' => $propose,
            'modifiable'      => ! $this->facture_service->est_facture( $sejour_id ),
            'acompte'         => $acompte,
        ];
    }

    /**
     * Confirme la réception de l'acompte, ou corrige la saisie précédente.
     *
     * @param array $data   { montant, mode: CHEQUE|VIREMENT, date_paiement, reference? }
     * @param array $photos [ ['content' => string, 'mime' => string] ], facultatives
     */
    public function enregistrer( int $sejour_id, array $data, array $photos, bool $tresorier ): array {
        $acompte = $this->valider( $data );
        $this->exiger_droit_virement( $acompte['mode'], $tresorier );
        $obsoletes = [];

        $this->facture_service->avant_facturation(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour_id, $acompte, $photos, $tresorier, &$obsoletes ) {
                $ancien  = $this->trouver( $sejour_id );
                $chemins = [];
                if ( $ancien ) {
                    $this->exiger_droit_virement( $ancien['mode'], $tresorier );
                    $chemins = self::photos( $ancien );
                    $this->paiement_repo->delete( (int) $ancien['id'] );
                }
                // Nouvelles photos ou virement : les anciennes ne servent plus.
                if ( $photos || $acompte['mode'] !== 'CHEQUE' ) {
                    $obsoletes = $chemins;
                    $chemins   = [];
                }

                // Une nouvelle ligne : les noms de fichiers dépendent de son identifiant, rien n'est écrasé.
                $id = $this->paiement_repo->create( [ 'sejour_id' => $sejour_id, 'type' => 'ACOMPTE', 'notes' => '' ] + $acompte );
                Transaction::verifier( $id ?: false );

                if ( $acompte['mode'] === 'CHEQUE' ) {
                    foreach ( $photos as $i => $photo ) {
                        $chemins[] = $ecrits[] = $this->file_service->save_cheque( $id, $photo['content'], $photo['mime'], $i );
                    }
                }
                if ( $chemins ) $this->paiement_repo->update( $id, [ 'photo_cheque_path' => json_encode( $chemins ) ] );
            }
        );
        // Seulement une fois l'enregistrement validé.
        array_map( $this->file_service->supprimer( ... ), $obsoletes );

        return $this->consulter( $sejour_id );
    }

    public function supprimer( int $sejour_id, bool $tresorier ): array {
        $obsoletes = $this->facture_service->avant_facturation( $sejour_id, function () use ( $sejour_id, $tresorier ) {
            $ancien = $this->trouver( $sejour_id )
                ?? throw new NotFoundException( "Aucun acompte pour le séjour #$sejour_id." );
            $this->exiger_droit_virement( $ancien['mode'], $tresorier );
            $this->paiement_repo->delete( (int) $ancien['id'] );
            return self::photos( $ancien );
        } );
        array_map( $this->file_service->supprimer( ... ), $obsoletes );

        return $this->consulter( $sejour_id );
    }

    private function trouver( int $sejour_id ): ?array {
        foreach ( $this->paiement_repo->find_by_sejour( $sejour_id ) as $paiement ) {
            if ( ( $paiement['type'] ?? '' ) === 'ACOMPTE' ) return $paiement;
        }
        return null;
    }

    private static function photos( array $paiement ): array {
        return (array) ( json_decode( (string) ( $paiement['photo_cheque_path'] ?? '' ), true ) ?: [] );
    }

    private function exiger_droit_virement( string $mode, bool $tresorier ): void {
        if ( $mode === 'VIREMENT' && ! $tresorier ) {
            throw new ForbiddenException( "Seul le trésorier confirme la réception d'un virement." );
        }
    }

    private function valider( array $data ): array {
        $montant = str_replace( ',', '.', (string) ( $data['montant'] ?? '' ) );
        if ( ! is_numeric( $montant ) || round( (float) $montant, 2 ) <= 0 ) {
            throw new InvalidInputException( 'Le montant doit être supérieur à 0.' );
        }
        if ( ! in_array( $data['mode'] ?? '', self::MODES, true ) ) {
            throw new InvalidInputException( 'Mode attendu : CHEQUE ou VIREMENT.' );
        }
        $date = (string) ( $data['date_paiement'] ?? '' );
        $lue  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
        if ( ! $lue || $lue->format( 'Y-m-d' ) !== $date || $date > current_time( 'Y-m-d' ) ) {
            throw new InvalidInputException( "La date de réception est obligatoire et ne peut pas être future." );
        }
        return [
            'montant'       => round( (float) $montant, 2 ),
            'mode'          => $data['mode'],
            'reference'     => mb_substr( trim( (string) ( $data['reference'] ?? '' ) ), 0, 100 ),
            'date_paiement' => $date,
        ];
    }
}
