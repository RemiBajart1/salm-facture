<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Service\SejourService;
use Locagest\Service\SupplementService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\NotFoundException;
use Mockery;

class SupplementServiceRetirerTest extends LocagestUnitTestCase {

    private function sejours(): SejourService {
        $sejours = Mockery::mock( SejourService::class );
        $sejours->shouldReceive( 'find_or_fail' )->andReturn( [ 'statut' => 'PLANIFIE' ] );
        return $sejours;
    }

    private function service( $ligne_repo, ?array $facture ): SupplementService {
        $facture_repo = Mockery::mock( FactureRepository::class );
        $facture_repo->shouldReceive( 'find_active_by_sejour' )->andReturn( $facture );
        return new SupplementService( $ligne_repo, Mockery::mock( ConfigItemRepository::class ), $this->sejours(), $facture_repo );
    }

    public function test_retire_un_supplement_du_sejour(): void {
        $repo = Mockery::mock( LigneSejourRepository::class );
        $repo->shouldReceive( 'find_by_id' )->andReturn( [ 'sejour_id' => 1, 'type_ligne' => 'LIBRE' ] );
        $repo->shouldReceive( 'delete' )->once()->with( 5 );

        $this->service( $repo, null )->retirer( 1, 5 );
    }

    public function test_refuse_la_ligne_d_un_autre_sejour(): void {
        $repo = Mockery::mock( LigneSejourRepository::class );
        $repo->shouldReceive( 'find_by_id' )->andReturn( [ 'sejour_id' => 2, 'type_ligne' => 'LIBRE' ] );
        $repo->shouldNotReceive( 'delete' );

        $this->expectException( NotFoundException::class );
        $this->service( $repo, null )->retirer( 1, 5 );
    }

    public function test_refuse_de_retirer_un_item_obligatoire(): void {
        $repo = Mockery::mock( LigneSejourRepository::class );
        $repo->shouldReceive( 'find_by_id' )->andReturn( [ 'sejour_id' => 1, 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => 3 ] );
        $repo->shouldNotReceive( 'delete' );
        $items = Mockery::mock( ConfigItemRepository::class );
        $items->shouldReceive( 'find_by_id' )->andReturn( [ 'obligatoire' => '1' ] );
        $facture_repo = Mockery::mock( FactureRepository::class );
        $facture_repo->shouldReceive( 'find_active_by_sejour' )->andReturn( null );

        $this->expectException( \Locagest\Utils\Exceptions\InvalidInputException::class );
        ( new SupplementService( $repo, $items, $this->sejours(), $facture_repo ) )->retirer( 1, 5 );
    }

    public function test_refuse_sur_un_sejour_facture(): void {
        $repo = Mockery::mock( LigneSejourRepository::class );
        $repo->shouldNotReceive( 'delete' );

        $this->expectException( ImmuabiliteFactureException::class );
        $this->service( $repo, [ 'numero' => 'FAC-1', 'statut' => 'EMISE' ] )->retirer( 1, 5 );
    }
}
