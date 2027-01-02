<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Repository\PeriodeIndisponibleRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Service\DisponibiliteService;

class DisponibiliteWorkflowTest extends LocagestIntegrationTestCase {

    public function test_une_periode_saisie_apparait_au_calendrier_puis_disparait(): void {
        $service = new DisponibiliteService( new PeriodeIndisponibleRepository(), new SejourRepository() );
        $jour    = gmdate( 'Y-m-d', strtotime( '+30 days' ) );

        $cree = $service->creer( [ 'date_debut' => $jour, 'date_fin' => $jour, 'motif' => 'Travaux' ] );

        $this->assertSame( 0, $cree['sejours_concernes'] );
        $this->assertSame( 'Travaux', $service->periodes()[0]['motif'] );
        $this->assertSame( [ [ 'debut' => $jour, 'fin' => $jour, 'etat' => 'INDISPONIBLE' ] ], $service->occupations_publiques() );

        $service->supprimer( $cree['id'] );
        $this->assertSame( [], $service->occupations_publiques() );
    }

    public function test_les_sejours_bloquent_leurs_dates_sauf_annules_ou_termines(): void {
        $repo = new SejourRepository();
        $le   = static fn( int $jours ): string => gmdate( 'Y-m-d', strtotime( "$jours days" ) );
        foreach ( [ [ 'PLANIFIE', 10 ], [ 'NON_CONFIRME', 20 ], [ 'ANNULE', 30 ], [ 'PLANIFIE', -30 ] ] as [ $statut, $jours ] ) {
            $repo->create( [ 'date_debut' => $le( $jours ), 'date_fin' => $le( $jours + 2 ), 'statut' => $statut, 'notes' => '' ] );
        }
        $service = new DisponibiliteService( new PeriodeIndisponibleRepository(), $repo );

        $this->assertSame( [
            [ 'debut' => $le( 10 ), 'fin' => $le( 12 ), 'etat' => 'RESERVE' ],
            [ 'debut' => $le( 20 ), 'fin' => $le( 22 ), 'etat' => 'ATTENTE' ],
        ], $service->occupations_publiques() );
        // Bornes comprises ; le séjour annulé ne compte pas.
        $this->assertSame( 1, $repo->compter_entre( $le( 12 ), $le( 13 ) ) );
        $this->assertSame( 0, $repo->compter_entre( $le( 30 ), $le( 32 ) ) );
    }
}
