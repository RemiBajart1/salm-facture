<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Db\Migration213;
use Locagest\Repository\PieceRepository;
use Locagest\Repository\TravailRepository;
use Locagest\Service\PhotoService;
use Locagest\Service\SejourService;
use Locagest\Service\TravailService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Mockery;

class TravailServiceTest extends LocagestUnitTestCase {

    private const SAISIE = [ 'titre' => 'Fuite', 'piece_id' => 4, 'description' => 'Robinet', 'urgent' => true ];

    private TravailService $service;
    private TravailRepository $repo;
    private PieceRepository $piece_repo;
    private SejourService $sejour_service;
    private PhotoService $photo_service;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'wp_check_invalid_utf8' )->returnArg();
        Functions\when( 'get_userdata' )->justReturn( false );
        $this->repo       = Mockery::mock( TravailRepository::class );
        $this->piece_repo = Mockery::mock( PieceRepository::class );
        $this->sejour_service = Mockery::mock( SejourService::class );
        $this->photo_service  = Mockery::mock( PhotoService::class );
        $this->service        = new TravailService( $this->repo, $this->piece_repo, $this->sejour_service, $this->photo_service );
    }

    private function existant( array $reponses = [] ): void {
        $this->repo->shouldReceive( 'find' )->andReturn( [ 'id' => 1, 'piece_id' => 4 ] );
        $this->repo->shouldReceive( 'find_reponses' )->andReturn( $reponses );
    }

    public function test_cree_un_signalement(): void {
        $this->piece_repo->shouldReceive( 'find_piece' )->andReturn( [ 'actif' => '1' ] );
        $this->repo->shouldReceive( 'create' )->once()->with( [
            'titre' => 'Fuite', 'piece_id' => 4, 'precision_lieu' => '', 'description' => 'Robinet',
            'urgent' => 1, 'sejour_id' => null, 'user_id' => 7,
        ] )->andReturn( 12 );

        $this->assertSame( 12, $this->service->creer( self::SAISIE, 7 ) );
    }

    public function test_la_liste_indique_les_reponses_et_la_derniere_activite(): void {
        $this->repo->shouldReceive( 'find_all' )->andReturn( [ [
            'id' => '1', 'titre' => 'Fuite', 'piece_id' => '4', 'piece_nom' => 'Chaufferie', 'categorie_id' => '2',
            'categorie_nom' => 'Sous-sol', 'precision_lieu' => '', 'description' => 'Robinet', 'urgent' => '0',
            'sejour_id' => null, 'statut' => 'EN_COURS', 'user_id' => '7', 'created_at' => '2025-07-01 10:00:00',
            'nb_reponses' => '2', 'derniere_activite' => '2025-07-08 09:00:00',
        ] ] );

        $travail = $this->service->lister()[0];

        $this->assertSame( 2, $travail['nb_reponses'] );
        $this->assertSame( '2025-07-08 09:00:00', $travail['derniere_activite'] );
    }

    public function test_les_photos_d_un_signalement_ne_sont_pas_limitees(): void {
        $this->existant();
        $this->photo_service->shouldReceive( 'ajouter' )->once()->with( 'TRAVAIL', 1, [], 7, null );

        $this->service->ajouter_photos( 1, [], 7 );
    }

    public function test_refuse_une_piece_retiree(): void {
        $this->piece_repo->shouldReceive( 'find_piece' )->andReturn( [ 'actif' => '0' ] );

        $this->expectException( InvalidInputException::class );
        $this->service->creer( self::SAISIE, 7 );
    }

    public function test_garde_la_piece_retiree_d_un_signalement_existant(): void {
        $this->existant();
        $this->repo->shouldReceive( 'update' )->once();

        $this->service->modifier( 1, self::SAISIE );
    }

    public function test_n_est_plus_modifiable_apres_une_reponse(): void {
        $this->existant( [ [ 'id' => 3 ] ] );
        $this->repo->shouldNotReceive( 'update' );

        $this->expectException( ConflictException::class );
        $this->service->modifier( 1, self::SAISIE );
    }

    public function test_repondre_exige_un_statut_connu(): void {
        $this->existant();
        $this->repo->shouldNotReceive( 'create_reponse' );

        $this->expectException( InvalidInputException::class );
        $this->service->repondre( 1, [ 'statut' => 'NOUVEAU' ], 7 );
    }

    public function test_repondre_enregistre_le_statut(): void {
        $this->existant();
        $this->repo->shouldReceive( 'create_reponse' )->once()
            ->with( [ 'statut' => 'RESOLU', 'commentaire' => 'Joint changé', 'user_id' => 7, 'travail_id' => 1 ] );

        $this->service->repondre( 1, [ 'statut' => 'RESOLU', 'commentaire' => 'Joint changé' ], 7 );
    }

    public function test_ne_modifie_pas_la_reponse_d_un_autre_signalement(): void {
        $this->existant( [ [ 'id' => 3 ] ] );
        $this->repo->shouldNotReceive( 'update_reponse' );

        $this->expectException( NotFoundException::class );
        $this->service->modifier_reponse( 1, 9, [ 'statut' => 'RESOLU' ] );
    }

    public function test_modifie_une_reponse_du_signalement(): void {
        $this->existant( [ [ 'id' => '3' ] ] );
        $this->repo->shouldReceive( 'update_reponse' )->once()->with( 3, 'RESOLU', 'Fait' );

        $this->service->modifier_reponse( 1, 3, [ 'statut' => 'RESOLU', 'commentaire' => 'Fait' ] );
    }

    public function test_n_ajoute_pas_de_photo_apres_une_reponse(): void {
        $this->existant( [ [ 'id' => 3 ] ] );
        $this->photo_service->shouldNotReceive( 'ajouter' );

        $this->expectException( ConflictException::class );
        $this->service->ajouter_photos( 1, [ [ 'content' => 'x', 'mime' => 'image/jpeg' ] ], 7 );
    }

    public function test_ne_supprime_pas_de_photo_apres_une_reponse(): void {
        $this->existant( [ [ 'id' => 3 ] ] );
        $this->photo_service->shouldNotReceive( 'supprimer' );

        $this->expectException( ConflictException::class );
        $this->service->supprimer_photo( 1, 2 );
    }

    public function test_refuse_un_sejour_inconnu(): void {
        $this->piece_repo->shouldReceive( 'find_piece' )->andReturn( [ 'actif' => '1' ] );
        $this->sejour_service->shouldReceive( 'find_or_fail' )->with( 99 )
            ->andThrow( new NotFoundException( 'Séjour #99 introuvable.' ) );
        $this->repo->shouldNotReceive( 'create' );

        $this->expectException( NotFoundException::class );
        $this->service->creer( self::SAISIE + [ 'sejour_id' => 99 ], 7 );
    }

    public function test_les_chambres_par_defaut_sont_detaillees(): void {
        $pieces = Migration213::pieces_par_defaut();

        $this->assertContains( 'Chambre 004', $pieces['Rez-de-chaussée'] );
        $this->assertContains( 'Chambre 118', $pieces['1er étage'] );
        $this->assertNotContains( 'Chambre 108', $pieces['1er étage'] );
    }
}
