<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\PieceRepository;
use Locagest\Service\PieceService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Transaction;
use Mockery;

class PieceServiceTest extends LocagestUnitTestCase {

    private PieceService $service;
    private PieceRepository $repo;

    protected function setUp(): void {
        parent::setUp();
        $this->repo  = Mockery::mock( PieceRepository::class );
        $transaction = Mockery::mock( Transaction::class );
        $transaction->shouldReceive( 'executer' )->andReturnUsing( fn( callable $ecritures ) => $ecritures() );
        $this->service = new PieceService( $this->repo, $transaction );
    }

    private function pieces(): void {
        $this->repo->shouldReceive( 'find_pieces' )->andReturn( [
            [ 'id' => '1', 'categorie_id' => '1', 'nom' => 'Cave' ],
            [ 'id' => '2', 'categorie_id' => '1', 'nom' => 'Chaufferie' ],
            [ 'id' => '3', 'categorie_id' => '2', 'nom' => 'Bureau' ],
        ] );
    }

    public function test_retirer_une_categorie_retire_aussi_ses_pieces(): void {
        $this->repo->shouldReceive( 'find_categorie' )->andReturn( [ 'id' => 1 ] );
        $this->repo->shouldReceive( 'retirer_pieces_de' )->once()->with( 1 );
        $this->repo->shouldReceive( 'update_categorie' )->once()->with( 1, [ 'actif' => 0 ] );

        $this->service->retirer_categorie( 1 );
    }

    public function test_ordonne_les_pieces_d_une_categorie(): void {
        $this->pieces();
        $this->repo->shouldReceive( 'update_piece' )->once()->with( 2, [ 'ordre' => 1 ] );
        $this->repo->shouldReceive( 'update_piece' )->once()->with( 1, [ 'ordre' => 2 ] );

        $this->service->ordonner_pieces( [ 2, 1 ] );
    }

    public function test_refuse_un_ordre_perime(): void {
        $this->pieces();
        $this->repo->shouldNotReceive( 'update_piece' );

        $this->expectException( InvalidInputException::class );
        $this->service->ordonner_pieces( [ 1, 3 ] );
    }

    public function test_ordonne_les_categories(): void {
        $this->repo->shouldReceive( 'find_categories' )->andReturn( [ [ 'id' => '1' ], [ 'id' => '2' ] ] );
        $this->repo->shouldReceive( 'update_categorie' )->once()->with( 2, [ 'ordre' => 1 ] );
        $this->repo->shouldReceive( 'update_categorie' )->once()->with( 1, [ 'ordre' => 2 ] );

        $this->service->ordonner_categories( [ 2, 1 ] );
    }
}
