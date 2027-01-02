<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\ChecklistRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\GardeRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Service\ChecklistService;
use Locagest\Service\EmailService;
use Locagest\Service\GardeService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Mockery;

class ChecklistServiceTest extends LocagestUnitTestCase {

    private ChecklistService $service;
    private ChecklistRepository $repo;
    private SejourService $sejour_service;
    private GardeRepository $garde_repo;
    private SejourRepository $sejour_repo;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2025-07-12' );
        $this->repo           = Mockery::mock( ChecklistRepository::class );
        $this->sejour_service = Mockery::mock( SejourService::class );
        $this->garde_repo     = Mockery::mock( GardeRepository::class );
        $this->sejour_repo    = Mockery::mock( SejourRepository::class );
        $this->garde_repo->shouldReceive( 'find' )->andReturn( [ 'user_id' => 7 ] )->byDefault();
        $this->service        = new ChecklistService(
            $this->repo,
            $this->sejour_service,
            new GardeService( $this->garde_repo, $this->sejour_repo, Mockery::mock( ConfigSiteRepository::class ), Mockery::mock( EmailService::class ), Mockery::mock( \Locagest\Repository\ReservationGardeRepository::class ) ),
        );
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

    public function test_saisir_refuse_avant_l_arrivee(): void {
        $this->sejour( '2025-08-01', '2025-08-03' );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( ConflictException::class );
        $this->service->saisir( 1, 5, '1', 7 );
    }

    public function test_saisir_refuse_des_que_le_sejour_suivant_est_arrive(): void {
        $this->sejour( '2025-07-01', '2025-07-03' );
        $this->sejour_repo->shouldReceive( 'existe_arrivee_entre' )->andReturn( true );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( ConflictException::class );
        $this->service->saisir( 1, 5, '1', 7 );
    }

    public function test_saisir_refuse_un_gardien_non_affecte(): void {
        $this->sejour();
        $this->garde_repo->shouldReceive( 'find' )->andReturn( null );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( ForbiddenException::class );
        $this->service->saisir( 1, 5, '1', 7 );
    }

    public function test_saisir_refuse_un_sejour_non_confirme(): void {
        $this->sejour_service->shouldReceive( 'find_or_fail' )->andReturn( [ 'id' => 1, 'statut' => 'NON_CONFIRME' ] );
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

    public function test_pour_sejour_annule_est_refuse(): void {
        $this->sejour_service->shouldReceive( 'find_or_fail' )->andReturn( [ 'id' => 1, 'statut' => 'ANNULE' ] );

        $this->expectException( \Locagest\Utils\Exceptions\ForbiddenException::class );
        $this->service->pour_sejour( 1 );
    }

    public function test_un_compte_gestionnaire_consulte_la_checklist_d_un_sejour_annule(): void {
        $this->sejour_service->shouldReceive( 'find_or_fail' )
            ->andReturn( [ 'id' => 1, 'statut' => 'ANNULE', 'date_debut' => '2025-07-01', 'date_fin' => '2025-07-03' ] );
        $this->repo->shouldReceive( 'find_saisies' )->andReturn( [] );
        $this->repo->shouldReceive( 'find_items' )->andReturn( [] );
        $this->repo->shouldReceive( 'find_listes' )->andReturn( [] );

        $this->assertFalse( $this->service->pour_sejour( 1, true )['modifiable'] );
    }

    public function test_pour_sejour_passe_reste_modifiable_et_exclut_les_listes_posterieures(): void {
        $this->sejour( '2025-07-01', '2025-07-03' );
        $this->repo->shouldReceive( 'find_saisies' )->andReturn( [ 5 => '1' ] );
        $this->repo->shouldReceive( 'find_items' )->andReturn( [ [ 'id' => '5', 'checklist_id' => '2' ] ] );
        $this->repo->shouldReceive( 'find_listes' )->once()->with( '2025-07-03' )->andReturn( [ [ 'id' => '2' ] ] );

        $this->sejour_repo->shouldReceive( 'existe_arrivee_entre' )->andReturn( false );

        $result = $this->service->pour_sejour( 1, false, 7 );

        $this->assertTrue( $result['modifiable'] );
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

    public function test_saisir_refuse_un_nombre_negatif(): void {
        $this->sejour();
        $this->item( 'NOMBRE' );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( InvalidInputException::class );
        $this->service->saisir( 1, 5, '-3', 7 );
    }

    /** @dataProvider releves_hors_bornes */
    public function test_saisir_refuse_un_releve_hors_bornes( string $type, string $valeur ): void {
        $this->sejour();
        $this->item( $type );
        $this->repo->shouldNotReceive( 'save_saisie' );

        $this->expectException( InvalidInputException::class );
        $this->service->saisir( 1, 5, $valeur, 7 );
    }

    public static function releves_hors_bornes(): array {
        return [ [ 'TEMPERATURE', '100' ], [ 'TEMPERATURE', '55,5' ], [ 'POUBELLES', '11' ], [ 'POUBELLES', '-1' ] ];
    }

    public function test_saisir_accepte_les_bornes_de_temperature_et_de_poubelles(): void {
        $this->sejour();
        $this->item( 'TEMPERATURE' );
        $this->repo->shouldReceive( 'save_saisie' )->once()->with( 1, 5, '99', 7 );

        $this->service->saisir( 1, 5, '99', 7 );
    }

    public function test_modifier_item_enregistre_l_aide(): void {
        $this->item( 'CASE' );
        $this->repo->shouldReceive( 'update_item' )->once()
            ->with( 5, [ 'libelle' => 'Portail', 'type' => 'CASE', 'aide' => 'Clé au bureau' ] );

        $this->service->modifier_item( 5, 'Portail', 'CASE', ' Clé au bureau ' );
    }

    public function test_modifier_item_refuse_une_aide_trop_longue(): void {
        $this->item( 'CASE' );
        $this->repo->shouldNotReceive( 'update_item' );

        $this->expectException( InvalidInputException::class );
        $this->service->modifier_item( 5, 'Portail', 'CASE', str_repeat( 'a', 501 ) );
    }
}
