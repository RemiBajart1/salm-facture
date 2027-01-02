<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\CompteRenduRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\GardeRepository;
use Locagest\Repository\PhotoRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Service\ChecklistService;
use Locagest\Service\CompteRenduService;
use Locagest\Service\EmailService;
use Locagest\Service\GardeService;
use Locagest\Service\FileService;
use Locagest\Service\PhotoService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Mockery;

class CompteRenduServiceTest extends LocagestUnitTestCase {

    private CompteRenduService $service;
    private CompteRenduRepository $repo;
    private SejourRepository $sejour_repo;
    private SejourService $sejour_service;
    private PhotoRepository $photo_repo;
    private FileService $file_service;
    private GardeRepository $garde_repo;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2025-07-20' );
        Functions\when( 'wp_check_invalid_utf8' )->returnArg();
        $this->repo           = Mockery::mock( CompteRenduRepository::class );
        $this->sejour_repo    = Mockery::mock( SejourRepository::class );
        $this->sejour_service = Mockery::mock( SejourService::class );
        $this->photo_repo     = Mockery::mock( PhotoRepository::class );
        $this->file_service   = Mockery::mock( FileService::class );
        $checklists           = Mockery::mock( ChecklistService::class );
        $checklists->shouldReceive( 'pour_sejour' )->andReturn( [ 'checklists' => [] ] );
        $this->garde_repo     = Mockery::mock( GardeRepository::class );
        $this->garde_repo->shouldReceive( 'find' )->andReturn( [ 'user_id' => 7 ] )->byDefault();
        $garde                = new GardeService( $this->garde_repo, $this->sejour_repo, Mockery::mock( ConfigSiteRepository::class ), Mockery::mock( EmailService::class ), Mockery::mock( \Locagest\Repository\ReservationGardeRepository::class ) );
        $this->service = new CompteRenduService(
            $this->repo, $garde, $this->sejour_service, $checklists,
            new PhotoService( $this->photo_repo, $this->file_service ),
        );
    }

    private function sejour( string $debut, string $fin, array $extra = [] ): void {
        $this->sejour_service->shouldReceive( 'find_or_fail' )->andReturn(
            $extra + [ 'id' => 1, 'statut' => 'PLANIFIE', 'date_debut' => $debut, 'date_fin' => $fin ]
        );
    }

    public function test_enregistre_pendant_le_sejour_en_gardant_les_retours_a_la_ligne(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->repo->shouldReceive( 'save' )->once()->with( 1, "Fuite\nau 2e", 7, null )->andReturn( 1 );

        $this->service->enregistrer( 1, " Fuite\r\nau 2e ", null, 7 );
    }

    public function test_reste_modifiable_apres_le_depart_tant_que_personne_n_est_arrive(): void {
        $this->sejour( '2025-07-11', '2025-07-13' );
        $this->sejour_repo->shouldReceive( 'existe_arrivee_entre' )->with( 1, '2025-07-13', '2025-07-20' )->andReturn( false );
        $this->repo->shouldReceive( 'save' )->once()->andReturn( 1 );

        $this->service->enregistrer( 1, 'RAS', null, 7 );
    }

    public function test_refuse_des_que_le_sejour_suivant_est_arrive(): void {
        $this->sejour( '2025-07-11', '2025-07-13' );
        $this->sejour_repo->shouldReceive( 'existe_arrivee_entre' )->andReturn( true );
        $this->repo->shouldNotReceive( 'save' );

        $this->expectException( ConflictException::class );
        $this->service->enregistrer( 1, 'RAS', null, 7 );
    }

    public function test_refuse_avant_l_arrivee(): void {
        $this->sejour( '2025-07-25', '2025-07-27' );

        $this->expectException( ConflictException::class );
        $this->service->enregistrer( 1, 'RAS', null, 7 );
    }

    public function test_refuse_un_sejour_annule(): void {
        $this->sejour( '2025-07-19', '2025-07-21', [ 'statut' => 'ANNULE' ] );

        $this->expectException( ConflictException::class );
        $this->service->enregistrer( 1, 'RAS', null, 7 );
    }

    public function test_consulter_totalise_les_nuitees_sans_les_journees(): void {
        $this->sejour( '2025-07-19', '2025-07-21', [ 'effectifs_jours' => json_encode( [
            'nuits'    => [
                [ 'categories' => [ [ 'id' => 1, 'nb' => 10 ], [ 'id' => 2, 'nb' => 5 ] ] ],
                [ 'categories' => [ [ 'id' => 1, 'nb' => 12 ] ] ],
            ],
            'journees' => [ [ 'categories' => [ [ 'id' => 3, 'nb' => 40 ] ] ] ],
        ] ) ] );
        $this->repo->shouldReceive( 'find' )->andReturn( null );
        $this->photo_repo->shouldReceive( 'find_by_objet' )->andReturn( [] );

        $vue = $this->service->consulter( 1, false, 7 );

        $this->assertSame( 27, $vue['nb_nuitees'] );
        $this->assertTrue( $vue['modifiable'] );
        $this->assertSame( '', $vue['commentaire'] );
    }

    public function test_consulter_sans_saisie_des_effectifs(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->repo->shouldReceive( 'find' )->andReturn( null );
        $this->photo_repo->shouldReceive( 'find_by_objet' )->andReturn( [] );

        $this->assertNull( $this->service->consulter( 1 )['nb_nuitees'] );
    }

    public function test_limite_le_nombre_de_photos(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->photo_repo->shouldReceive( 'find_by_objet' )->andReturn( array_fill( 0, 20, [ 'id' => 1 ] ) );
        $this->file_service->shouldNotReceive( 'save_photo' );

        $this->expectException( InvalidInputException::class );
        $this->service->ajouter_photos( 1, [ [ 'content' => 'x', 'mime' => 'image/jpeg' ] ], 7 );
    }

    public function test_accepte_la_vingtieme_photo(): void {
        $this->photo_repo->shouldReceive( 'find_by_objet' )->andReturn( array_fill( 0, 19, [ 'id' => 1 ] ) );
        $this->file_service->shouldReceive( 'save_photo' )->once()->andReturn( 'p' );
        $this->photo_repo->shouldReceive( 'create' )->once();

        ( new PhotoService( $this->photo_repo, $this->file_service ) )
            ->ajouter( 'TRAVAIL', 1, [ [ 'content' => 'x', 'mime' => 'image/jpeg' ] ], 7 );
    }

    public function test_ne_supprime_pas_la_photo_d_un_autre_sejour(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->photo_repo->shouldReceive( 'find_by_objet' )->andReturn( [ [ 'id' => 2, 'path' => 'p' ] ] );
        $this->photo_repo->shouldNotReceive( 'delete' );

        $this->expectException( NotFoundException::class );
        $this->service->supprimer_photo( 1, 9, 7 );
    }

    public function test_n_ecrase_pas_la_saisie_d_un_autre_gardien(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->repo->shouldReceive( 'save' )->once()->with( 1, 'RAS', 7, 2 )->andReturn( null );

        $this->expectException( ConflictException::class );
        $this->service->enregistrer( 1, 'RAS', 2, 7 );
    }

    public function test_refuse_un_gardien_non_affecte(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->garde_repo->shouldReceive( 'find' )->andReturn( null );
        $this->repo->shouldNotReceive( 'save' );

        $this->expectException( ForbiddenException::class );
        $this->service->enregistrer( 1, 'RAS', null, 7 );
    }

    public function test_refuse_un_commentaire_absent(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->repo->shouldNotReceive( 'save' );

        $this->expectException( InvalidInputException::class );
        $this->service->enregistrer( 1, null, null, 7 );
    }

    public function test_ajoute_puis_supprime_une_photo(): void {
        $this->sejour( '2025-07-19', '2025-07-21' );
        $this->photo_repo->shouldReceive( 'find_by_objet' )->andReturn( [], [ [ 'id' => 2, 'path' => 'p' ] ] );
        $this->file_service->shouldReceive( 'save_photo' )->once()->with( 'x', 'image/jpeg' )->andReturn( 'p' );
        $this->photo_repo->shouldReceive( 'create' )->once()->with( 'COMPTE_RENDU', 1, 'p', 7 );
        $this->photo_repo->shouldReceive( 'delete' )->once()->with( 2 );
        $this->file_service->shouldReceive( 'supprimer' )->once()->with( 'p' );

        $this->service->ajouter_photos( 1, [ [ 'content' => 'x', 'mime' => 'image/jpeg' ] ], 7 );
        $this->service->supprimer_photo( 1, 2, 7 );
    }
}
