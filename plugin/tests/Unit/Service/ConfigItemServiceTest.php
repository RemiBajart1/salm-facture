<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\ConfigItemRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Service\ConfigItemService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Mockery;

class ConfigItemServiceTest extends LocagestUnitTestCase {

    private ConfigItemService $service;
    private ConfigItemRepository $item_repo;

    protected function setUp(): void {
        parent::setUp();
        $this->item_repo  = Mockery::mock( ConfigItemRepository::class );
        $this->service    = new ConfigItemService( $this->item_repo );
    }

    // ── create : validation ───────────────────────────────────────────────────────

    public function test_create_echoue_si_libelle_vide(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => '', 'categorie' => 'CASSE', 'prix_unitaire' => 10.0 ] );
    }

    public function test_create_echoue_si_categorie_invalide(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'INVALID', 'prix_unitaire' => 5.0 ] );
    }

    public function test_create_echoue_si_prix_negatif(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => -1.0 ] );
    }

    public function test_create_accepte_prix_zero(): void {
        $item = [ 'id' => 1, 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 0.0, 'unite' => 'UNITE', 'actif' => true ];
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( [] );
        $this->item_repo->shouldReceive( 'create' )->andReturn( 1 );
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( $item );

        $result = $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 0.0 ] );
        $this->assertSame( 1, $result['id'] );
    }

    public function test_create_echoue_si_unite_invalide(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0, 'unite' => 'HEURE' ] );
    }

    public function test_create_ordre_suit_le_max_actuel(): void {
        $actifs = [
            [ 'id' => 1, 'ordre' => 3 ],
            [ 'id' => 2, 'ordre' => 7 ],
        ];
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( $actifs );
        $this->item_repo->shouldReceive( 'create' )
            ->withArgs( fn( $data ) => $data['ordre'] === 8 )
            ->once()
            ->andReturn( 3 );
        $item = [ 'id' => 3, 'libelle' => 'Casse assiette', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0, 'unite' => 'UNITE', 'actif' => true ];
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 3 )->andReturn( $item );

        $this->service->create( [ 'libelle' => 'Casse assiette', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0 ] );
    }

    // ── update : validation partielle ────────────────────────────────────────────

    public function test_update_echoue_si_item_introuvable(): void {
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 999 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->update( 999, [ 'prix_unitaire' => 10.0 ] );
    }

    public function test_update_partiel_ne_valide_que_les_champs_fournis(): void {
        $item = [ 'id' => 1, 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0 ];
        $this->item_repo->shouldReceive( 'find_by_id' )->andReturn( $item );
        // Mise à jour prix uniquement, aucune exception attendue
        $this->item_repo->shouldReceive( 'update' )->once();

        $this->service->update( 1, [ 'prix_unitaire' => 12.0 ] );
    }

    // ── deactivate ────────────────────────────────────────────────────────────────

    public function test_deactivate_echoue_si_item_introuvable(): void {
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->deactivate( 1 );
    }

    public function test_deactivate_appelle_repo_deactivate(): void {
        $item = [ 'id' => 1, 'libelle' => 'Casse', 'actif' => true ];
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( $item );
        $this->item_repo->shouldReceive( 'deactivate' )->with( 1 )->once();

        $this->service->deactivate( 1 );
    }

    public function test_create_echoue_si_prix_illisible(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 'abc' ] );
    }
}
