<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\SejourRepository;
use Locagest\Service\BonReservationService;
use Locagest\Service\SejourService;
use Locagest\Service\SejourStatistiquesService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class SejourStatistiquesServiceTest extends LocagestUnitTestCase {

    private function sejour( int $id, string $statut, string $date, ?string $facture = null ): array {
        return [ 'id' => $id, 'statut' => $statut, 'date_debut' => $date, 'montant_facture' => $facture ];
    }

    public function test_totaux_par_annee(): void {
        // Le séjour du 8 janvier 2027 est passé : réalisé, plus « planifié ».
        \Brain\Monkey\Functions\when( 'current_time' )->justReturn( '2027-02-01' );
        $repo = Mockery::mock( SejourRepository::class );
        $repo->shouldReceive( 'find_pour_statistiques' )->with( '2026-01-01' )->andReturn( [
            $this->sejour( 1, 'PLANIFIE', '2026-05-01', '1000.00' ),
            $this->sejour( 2, 'PLANIFIE', '2027-01-08', '500.00' ),
            $this->sejour( 3, 'PLANIFIE', '2027-06-01' ),
            $this->sejour( 4, 'NON_CONFIRME', '2027-07-01' ),
            // Annulé avec frais : facturé, mais ni compté ni prévu
            $this->sejour( 5, 'ANNULE', '2027-08-01', '200.00' ),
            $this->sejour( 6, 'ANNULE', '2027-09-01' ),
            $this->sejour( 7, 'PLANIFIE', '2028-03-01' ),
        ] );
        $sejour_service = Mockery::mock( SejourService::class );
        $sejour_service->shouldReceive( 'get_detail' )->andReturnUsing( fn( $id ) => [ 'id' => $id ] );
        $bon_service = Mockery::mock( BonReservationService::class );
        $bon_service->shouldReceive( 'estimer' )->twice()
            ->andReturn( [ 'lignes' => [ [ 'prix_total' => 700.0 ], [ 'prix_total' => 50.0 ] ], 'nb_personnes' => 40 ] );

        $stats = ( new SejourStatistiquesService( $repo, $sejour_service, $bon_service ) )->calculer( 2027 );

        $this->assertSame( 2, $stats['sejours'] );
        // N+2 sans séjour : non affiché
        $this->assertSame( [ [ 'annee' => 2027, 'nombre' => 1 ], [ 'annee' => 2028, 'nombre' => 1 ] ], $stats['planifies'] );
        $this->assertSame( 1000.0, $stats['ca']['precedent']['facture'] );
        $this->assertSame( [ 'annee' => 2027, 'facture' => 700.0, 'previsionnel' => 750.0 ], $stats['ca']['courant'] );
        $this->assertSame( 750.0, $stats['ca']['suivant']['previsionnel'] );
    }
}
