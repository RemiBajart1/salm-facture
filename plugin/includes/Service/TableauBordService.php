<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\TableauBordRepository;

/** Tableau de bord trésorier : dernières factures, collecte des poubelles, stock de fioul. */
class TableauBordService {

    private const NB_FACTURES = 10;

    public function __construct( private readonly TableauBordRepository $repo ) {}

    /** @param string $jour Date du jour (AAAA-MM-JJ) */
    public function consulter( string $jour ): array {
        $aujourdhui = new \DateTimeImmutable( $jour );
        $debut_mois = $aujourdhui->modify( 'first day of previous month' );
        $poubelles  = $this->repo->poubelles_videes(
            $debut_mois->format( 'Y-m-01' ),
            $debut_mois->format( 'Y-m-t' )
        );

        return [
            'factures'  => array_map( fn( $f ) => [
                'id'         => (int) $f['id'],
                'numero'     => $f['numero'],
                'type'       => $f['type'],
                'statut'     => $f['statut'],
                'montant'    => (float) $f['montant_total'],
                'dateSejour' => $f['date_debut'],
                'locataire'  => (string) $f['locataire'],
            ], $this->repo->dernieres_factures( self::NB_FACTURES ) ),
            'poubelles' => [
                'mois'       => $debut_mois->format( 'Y-m' ),
                'ordures'    => (int) ( $poubelles['POUBELLES_ORDURES'] ?? 0 ),
                'recyclable' => (int) ( $poubelles['POUBELLES_RECYCLABLE'] ?? 0 ),
            ],
            'fioul'     => $this->fioul( $aujourdhui->modify( '-12 months' )->format( 'Y-m-d' ), $jour ),
        ];
    }

    /** Relevés datés de l'arrivée ou du départ, par ordre chronologique. */
    private function fioul( string $depuis, string $jour ): array {
        $arrivee = $this->repo->item_releve_arrivee();
        $releves = [];
        foreach ( $this->repo->releves_fioul( $depuis ) as $r ) {
            $a_l_arrivee = (int) $r['item_id'] === $arrivee;
            $date        = $a_l_arrivee ? $r['date_debut'] : $r['date_fin'];
            // Un relevé saisi d'avance sur un séjour futur n'est pas un stock constaté.
            if ( $date > $jour ) continue;
            $releves[] = [
                'sejour'    => $r['date_debut'],
                'date'      => $date,
                'moment'    => $a_l_arrivee ? 'ARRIVEE' : 'DEPART',
                'locataire' => (string) $r['locataire'],
                'litres'    => (int) $r['valeur'],
            ];
        }
        // À date égale, le groupe arrivé le premier passe avant ; pour un même séjour, l'arrivée avant le départ.
        usort( $releves, fn( $a, $b ) => [ $a['date'], $a['sejour'], $a['moment'] ] <=> [ $b['date'], $b['sejour'], $b['moment'] ] );
        return array_map( fn( $r ) => array_diff_key( $r, [ 'sejour' => 0 ] ), $releves );
    }
}
