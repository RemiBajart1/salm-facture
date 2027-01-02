<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\TableauBordRepository;
use Locagest\Service\TableauBordService;
use Locagest\Tests\Unit\LocagestUnitTestCase;

class TableauBordServiceTest extends LocagestUnitTestCase {

    private function repo( array $poubelles = [], array $releves = [] ) {
        $repo = \Mockery::mock( TableauBordRepository::class );
        $repo->shouldReceive( 'dernieres_factures' )->andReturn( [] );
        $repo->shouldReceive( 'poubelles_videes' )->with( '2026-12-01', '2026-12-31' )->andReturn( $poubelles );
        $repo->shouldReceive( 'item_releve_arrivee' )->andReturn( 24 );
        $repo->shouldReceive( 'releves_fioul' )->with( '2026-01-02' )->andReturn( $releves );
        return $repo;
    }

    public function test_les_poubelles_sont_celles_du_mois_civil_precedent(): void {
        $tableau = ( new TableauBordService( $this->repo( [ 'POUBELLES_ORDURES' => '6' ] ) ) )->consulter( '2027-01-02' );

        $this->assertSame( [ 'mois' => '2026-12', 'ordures' => 6, 'recyclable' => 0 ], $tableau['poubelles'] );
    }

    public function test_le_fioul_est_date_de_l_arrivee_ou_du_depart_et_trie(): void {
        $sejour  = [ 'date_debut' => '2026-12-19', 'date_fin' => '2026-12-21', 'locataire' => 'Martin' ];
        $futur   = [ 'date_debut' => '2027-02-06', 'date_fin' => '2027-02-07', 'locataire' => 'Futur' ];
        $releves = [
            $sejour + [ 'item_id' => '25', 'valeur' => '7100' ],
            $sejour + [ 'item_id' => '24', 'valeur' => '7800' ],
            $futur + [ 'item_id' => '24', 'valeur' => '5000' ],
        ];

        $fioul = ( new TableauBordService( $this->repo( [], $releves ) ) )->consulter( '2027-01-02' )['fioul'];

        $this->assertSame( [ '2026-12-19', '2026-12-21' ], array_column( $fioul, 'date' ) );
        $this->assertSame( [ 'ARRIVEE', 'DEPART' ], array_column( $fioul, 'moment' ) );
        $this->assertSame( [ 7800, 7100 ], array_column( $fioul, 'litres' ) );
    }

    public function test_a_date_egale_les_releves_suivent_l_ordre_reel(): void {
        $veille  = [ 'date_debut' => '2026-12-18', 'date_fin' => '2026-12-19', 'locataire' => 'Barr' ];
        $journee = [ 'date_debut' => '2026-12-19', 'date_fin' => '2026-12-19', 'locataire' => 'Martin' ];
        $releves = [
            $journee + [ 'item_id' => '25', 'valeur' => '7900' ],
            $journee + [ 'item_id' => '24', 'valeur' => '8000' ],
            $veille + [ 'item_id' => '25', 'valeur' => '8100' ],
        ];

        $fioul = ( new TableauBordService( $this->repo( [], $releves ) ) )->consulter( '2027-01-02' )['fioul'];

        $this->assertSame( [ 8100, 8000, 7900 ], array_column( $fioul, 'litres' ) );
    }
}
