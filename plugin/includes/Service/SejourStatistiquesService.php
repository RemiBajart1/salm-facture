<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\SejourRepository;

/** Totaux de la page « Séjours et factures », sur tous les séjours, par année d'arrivée. */
class SejourStatistiquesService {

    private const NON_RETENUS = [ 'NON_CONFIRME', 'ANNULE' ];

    public function __construct(
        private readonly SejourRepository      $sejour_repo,
        private readonly SejourService         $sejour_service,
        private readonly BonReservationService $bon_service,
    ) {}

    /**
     * Le prévisionnel est le reste à facturer des séjours confirmés, estimé comme sur le bon de réservation.
     * Pour l'année N+1, il comprend aussi ce qui y serait déjà facturé.
     */
    public function calculer( int $annee ): array {
        $precedente = $annee - 1;
        $suivante   = $annee + 1;
        $sejours    = 0;
        $planifies  = [ $annee => 0, $suivante => 0, $annee + 2 => 0 ];
        $facture    = [ $precedente => 0.0, $annee => 0.0, $suivante => 0.0 ];
        $reste      = [ $annee => 0.0, $suivante => 0.0 ];

        foreach ( $this->sejour_repo->find_pour_statistiques( "$precedente-01-01" ) as $sejour ) {
            $an       = (int) substr( (string) $sejour['date_debut'], 0, 4 );
            $confirme = ! in_array( $sejour['statut'], self::NON_RETENUS, true );

            if ( $an === $annee && $confirme ) $sejours++;
            // « Planifiés » : confirmés et à venir.
            if ( $sejour['statut'] === 'PLANIFIE' && $sejour['date_debut'] > current_time( 'Y-m-d' ) && isset( $planifies[ $an ] ) ) $planifies[ $an ]++;

            // Facture émise ou payée, frais d'annulation compris
            if ( $sejour['montant_facture'] !== null ) {
                if ( isset( $facture[ $an ] ) ) $facture[ $an ] += (float) $sejour['montant_facture'];
            }
            // Reste à facturer ; une facture d'acompte seule n'en couvre qu'une partie.
            $deja = (float) ( $sejour['montant_facture'] ?? 0 );
            $attendu = $sejour['montant_facture'] === null || ! empty( $sejour['sans_facture_finale'] );
            if ( $attendu && $confirme && isset( $reste[ $an ] ) ) {
                $reste[ $an ] += max( 0, $this->estimation( (int) $sejour['id'] ) - $deja );
            }
        }

        if ( $planifies[ $annee + 2 ] === 0 ) unset( $planifies[ $annee + 2 ] );

        return [
            'annee'     => $annee,
            'sejours'   => $sejours,
            'planifies' => array_map( fn( $an, $nombre ) => [ 'annee' => $an, 'nombre' => $nombre ], array_keys( $planifies ), $planifies ),
            'ca'        => [
                'precedent' => [ 'annee' => $precedente, 'facture' => round( $facture[ $precedente ], 2 ) ],
                'courant'   => [ 'annee' => $annee, 'facture' => round( $facture[ $annee ], 2 ), 'previsionnel' => round( $reste[ $annee ], 2 ) ],
                'suivant'   => [ 'annee' => $suivante, 'previsionnel' => round( $facture[ $suivante ] + $reste[ $suivante ], 2 ) ],
            ],
        ];
    }

    private function estimation( int $sejour_id ): float {
        $estimation = $this->bon_service->estimer( $this->sejour_service->get_detail( $sejour_id ) );
        return (float) array_sum( array_column( $estimation['lignes'], 'prix_total' ) );
    }
}
