<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Repository\SejourCategorieRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Repository\TarifPersonneRepository;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Mockery;

class SejourEnCoursTest extends LocagestUnitTestCase {

    private SejourService $service;
    private SejourRepository $repo;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2025-07-12' );
        $this->repo = Mockery::mock( SejourRepository::class );
        $categories = Mockery::mock( SejourCategorieRepository::class );
        $categories->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->service = Mockery::mock( SejourService::class . '[find_or_fail,get_detail]', [
            $this->repo,
            $categories,
            Mockery::mock( TarifPersonneRepository::class ),
            Mockery::mock( LocataireRepository::class ),
            Mockery::mock( ConfigSiteRepository::class ),
        ] );
        $this->service->shouldReceive( 'get_detail' )->andReturn( [] );
    }

    private function sejour( string $statut, string $debut = '2025-07-05' ): void {
        $this->service->shouldReceive( 'find_or_fail' )->andReturn( [ 'id' => 1, 'statut' => $statut, 'date_debut' => $debut ] );
    }

    public function test_marquer_retire_les_autres_sejours_en_cours(): void {
        $this->sejour( 'TERMINE' );
        $this->repo->shouldReceive( 'find_ids_marquables' )->andReturn( [ 1 ] );
        $this->repo->shouldReceive( 'find_en_cours' )->andReturn( [
            [ 'id' => '2', 'date_debut' => '2025-07-19' ],
            [ 'id' => '3', 'date_debut' => '2025-06-01' ],
        ] );
        $this->repo->shouldReceive( 'update' )->once()->with( 2, [ 'statut' => 'PLANIFIE' ] );
        $this->repo->shouldReceive( 'update' )->once()->with( 3, [ 'statut' => 'TERMINE' ] );
        $this->repo->shouldReceive( 'update' )->once()->with( 1, [ 'statut' => 'EN_COURS' ] );

        $this->service->marquer_en_cours( 1 );
    }

    public function test_marquer_refuse_un_autre_sejour(): void {
        $this->sejour( 'PLANIFIE' );
        $this->repo->shouldReceive( 'find_ids_marquables' )->andReturn( [ 8, 9 ] );
        $this->repo->shouldNotReceive( 'update' );

        $this->expectException( ConflictException::class );
        $this->service->marquer_en_cours( 1 );
    }

    public function test_terminer_un_sejour_commence(): void {
        $this->sejour( 'EN_COURS' );
        $this->repo->shouldReceive( 'update' )->once()->with( 1, [ 'statut' => 'TERMINE' ] );

        $this->service->terminer_en_cours( 1 );
    }

    public function test_terminer_refuse_un_sejour_pas_en_cours(): void {
        $this->sejour( 'PLANIFIE' );
        $this->repo->shouldNotReceive( 'update' );

        $this->expectException( ConflictException::class );
        $this->service->terminer_en_cours( 1 );
    }
}
