<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\ChecklistRepository;
use Locagest\Service\ChecklistService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Mockery;

class ChecklistServiceTest extends LocagestUnitTestCase {

    private ChecklistService $service;
    private ChecklistRepository $repo;
    private SejourService $sejour_service;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2025-07-12' );
        $this->repo           = Mockery::mock( ChecklistRepository::class );
        $this->sejour_service = Mockery::mock( SejourService::class );
        $this->service        = new ChecklistService( $this->repo, $this->sejour_service );
    }

    private function sejour( string $debut = '2025-07-11', string $fin = '2025-07-13' ): void {
        $this->sejour_service->shouldReceive( 'find_or_fail' )
            ->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE', 'date_debut' => $debut, 'date_fin' => $fin ] );
    }

    private function item( string $type ): void {
        $this->repo->shouldReceive( 'find_item' )->andReturn( [ 'id' => 5, 'checklist_id' => 2, 'type' => $type ] );
        $this->repo->shouldReceive( 'find_liste' )->andReturn( [ 'id' => 2, 'created_at' => '2025-01-01 00:00:00' ] );
    }

    public function test_saisir_enregistre_pendant_le_sejour(): void {
        $this->sejour();
        $this->item( 'NOMBRE' );
        $this->repo->shouldReceive( 'save_saisie' )->once()->with( 1, 5, '3', 7 );

        $this->service->saisir( 1, 5, ' 3 ', 7 );
    }

    public function test_saisir_accepte_une_virgule_decimale(): void {
        $this->sejour();
        $this->item( 'NOMBRE' );
        $this->repo->shouldReceive( 'save_saisie' )->once()->with( 1, 5, '12.5', 7 );

        $this->service->saisir( 1, 5, '12,5', 7 );
    }

    public function test_creer_liste_refuse_un_nom_trop_long(): void {
        $this->repo->shouldNotReceive( 'create_liste' );

        $this->expectException( InvalidInputException::class );
        $this->service->creer_liste( str_repeat( 'a', 201 ) );
    }

    public function test_saisir_vide_efface_la_saisie(): void {
        $this->sejour();
        $this->item( 'CASE' );
        $this->repo->shouldReceive( 'delete_saisie' )->once()->with( 1, 5 );

        $this->service->saisir( 1, 5, '', 7 );
    }

    public function test_saisir_refuse_un_sejour_passe(): void {
        $this->sejour( '2025-07-01', '2025-07-03' );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( ConflictException::class );
        $this->service->saisir( 1, 5, '1', 7 );
    }

    /** @dataProvider litres_acceptes */
    public function test_saisir_accepte_des_litres_dans_les_bornes( string $litres ): void {
        $this->sejour();
        $this->item( 'LITRES' );
        $this->repo->shouldReceive( 'save_saisie' )->once()->with( 1, 5, $litres, 7 );

        $this->service->saisir( 1, 5, $litres, 7 );
    }

    public static function litres_acceptes(): array {
        return [ [ '0' ], [ '1250' ], [ '40000' ] ];
    }

    /** @dataProvider litres_refuses */
    public function test_saisir_refuse_des_litres_hors_bornes( string $litres ): void {
        $this->sejour();
        $this->item( 'LITRES' );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( InvalidInputException::class );
        $this->service->saisir( 1, 5, $litres, 7 );
    }

    public static function litres_refuses(): array {
        return [ [ '40001' ], [ '-1' ], [ '12.5' ] ];
    }

    public function test_saisir_refuse_un_texte_pour_un_nombre(): void {
        $this->sejour();
        $this->item( 'NOMBRE' );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( InvalidInputException::class );
        $this->service->saisir( 1, 5, 'trois', 7 );
    }

    public function test_pour_sejour_passe_est_en_lecture_seule_et_exclut_les_listes_posterieures(): void {
        $this->sejour( '2025-07-01', '2025-07-03' );
        $this->repo->shouldReceive( 'find_saisies' )->andReturn( [ 5 => '1' ] );
        $this->repo->shouldReceive( 'find_items' )->andReturn( [ [ 'id' => '5', 'checklist_id' => '2' ] ] );
        $this->repo->shouldReceive( 'find_listes' )->once()->with( '2025-07-03' )->andReturn( [ [ 'id' => '2' ] ] );

        $result = $this->service->pour_sejour( 1 );

        $this->assertFalse( $result['modifiable'] );
        $this->assertSame( '1', $result['checklists'][0]['items'][0]['valeur'] );
    }

    public function test_supprimer_item_avec_donnees_demande_confirmation(): void {
        $this->item( 'CASE' );
        $this->repo->shouldReceive( 'count_saisies_item' )->andReturn( 2 );
        $this->repo->shouldNotReceive( 'delete_item' );

        $this->expectException( ConflictException::class );
        $this->service->supprimer_item( 5, false );
    }

    public function test_supprimer_item_avec_donnees_confirme(): void {
        $this->item( 'CASE' );
        $this->repo->shouldReceive( 'count_saisies_item' )->andReturn( 2 );
        $this->repo->shouldReceive( 'delete_item' )->once()->with( 5 );

        $this->service->supprimer_item( 5, true );
    }

    public function test_un_ordre_partiel_ou_etranger_est_refuse(): void {
        $this->repo->shouldReceive( 'find_items' )->andReturn( [
            [ 'id' => 1, 'checklist_id' => 2 ], [ 'id' => 3, 'checklist_id' => 2 ], [ 'id' => 4, 'checklist_id' => 9 ],
        ] );
        $this->repo->shouldNotReceive( 'update_item' );

        $this->expectException( InvalidInputException::class );
        $this->service->ordonner_items( [ 3, 4 ] );
    }
}
