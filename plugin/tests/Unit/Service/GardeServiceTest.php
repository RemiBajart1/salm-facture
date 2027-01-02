<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\GardeRepository;
use Locagest\Repository\ReservationGardeRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Service\EmailService;
use Locagest\Service\GardeService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Mockery;

class GardeServiceTest extends LocagestUnitTestCase {

    private GardeService $service;
    private GardeRepository $repo;
    private SejourRepository $sejour_repo;
    private ConfigSiteRepository $config;
    private EmailService $email;
    private ReservationGardeRepository $reservations;
    /** @var list<array> */
    private array $creneaux = [];
    /** @var string[] « destinataire|sujet » */
    private array $envois = [];

    protected function setUp(): void {
        parent::setUp();
        $comptes = [
            7 => (object) [ 'ID' => 7, 'first_name' => 'Marie', 'last_name' => 'durand', 'display_name' => 'mdurand', 'user_email' => 'marie@test.fr', 'roles' => [ 'locagest_gardien' ] ],
            8 => (object) [ 'ID' => 8, 'first_name' => 'Paul', 'last_name' => 'Martin', 'display_name' => 'pmartin', 'user_email' => 'paul@test.fr', 'roles' => [ 'locagest_gardien' ] ],
            9 => (object) [ 'ID' => 9, 'first_name' => '', 'last_name' => 'Secret', 'display_name' => 'Nom Secret', 'user_email' => 'x@test.fr', 'roles' => [ 'subscriber' ] ],
        ];
        Functions\when( 'current_time' )->justReturn( '2025-07-10' );
        Functions\when( 'get_userdata' )->alias( fn( $id ) => $comptes[ $id ] ?? false );
        Functions\when( 'get_users' )->justReturn( [ $comptes[7], $comptes[8] ] );

        $this->repo        = Mockery::mock( GardeRepository::class );
        $this->sejour_repo = Mockery::mock( SejourRepository::class );
        $this->config      = Mockery::mock( ConfigSiteRepository::class );
        $this->email       = Mockery::mock( EmailService::class );
        $this->config->shouldReceive( 'get' )->andReturnUsing( fn( $cle ) => [
            'email_resp_location' => 'resp@test.fr', 'garde_rappel_1_jours' => '8', 'garde_rappel_2_jours' => '1',
        ][ $cle ] ?? null );
        $this->email->shouldReceive( 'envoyer_message' )->andReturnUsing( function ( string $to, string $sujet ) {
            $this->envois[] = "$to|$sujet";
            return true;
        } );
        $this->reservations = Mockery::mock( ReservationGardeRepository::class );
        $this->reservations->shouldReceive( 'find_depuis' )->andReturnUsing( fn() => $this->creneaux );
        $this->service = new GardeService( $this->repo, $this->sejour_repo, $this->config, $this->email, $this->reservations );
    }

    private function sejour( string $debut, string $fin, string $statut = 'PLANIFIE', bool $precede = false ): array {
        $sejour = [ 'id' => 1, 'statut' => $statut, 'date_debut' => $debut, 'date_fin' => $fin ];
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( $sejour );
        $this->sejour_repo->shouldReceive( 'existe_arrivee_entre' )->andReturn( $precede );
        return $sejour;
    }

    /** @dataProvider sejours_prenables */
    public function test_prenable( string $debut, string $fin, string $statut, bool $precede, bool $attendu ): void {
        $this->assertSame( $attendu, $this->service->prenable( $this->sejour( $debut, $fin, $statut, $precede ) ) );
    }

    public static function sejours_prenables(): array {
        return [
            'en cours'                => [ '2025-07-09', '2025-07-11', 'PLANIFIE', false, true ],
            'à venir, même lointain'  => [ '2025-09-01', '2025-09-03', 'PLANIFIE', true, true ],
            'non confirmé'            => [ '2025-09-01', '2025-09-03', 'NON_CONFIRME', false, false ],
            'terminé, suivant arrivé' => [ '2025-07-01', '2025-07-03', 'PLANIFIE', true, false ],
        ];
    }

    public function test_un_sejour_termine_sans_gardien_se_prend_tant_que_le_compte_rendu_est_ouvert(): void {
        $this->repo->shouldReceive( 'find_par_sejours' )->andReturn( [] );

        $this->assertTrue( $this->service->prenable( $this->sejour( '2025-07-05', '2025-07-06' ) ) );
    }

    public function test_un_sejour_termine_avec_un_gardien_ne_se_prend_plus(): void {
        $this->repo->shouldReceive( 'find_par_sejours' )->andReturn( [ [ 'user_id' => 8 ] ] );

        $this->assertFalse( $this->service->prenable( $this->sejour( '2025-07-05', '2025-07-06' ) ) );
    }

    public function test_un_compte_sans_le_role_ne_bloque_pas_un_sejour_termine(): void {
        $this->repo->shouldReceive( 'find_par_sejours' )->andReturn( [ [ 'sejour_id' => 1, 'user_id' => 9 ] ] );

        $this->assertTrue( $this->service->prenable( $this->sejour( '2025-07-05', '2025-07-06' ) ) );
    }

    /** @dataProvider retraits */
    public function test_retrait_previent_le_gardien_tant_que_le_sejour_n_est_pas_fini( string $date, array $envois ): void {
        $this->sejour( $date, $date );
        $this->repo->shouldReceive( 'find' )->andReturn( [ 'user_id' => 7 ] );
        $this->repo->shouldReceive( 'supprimer' )->once()->with( 1, 7 );

        $this->service->retirer( 1, 7 );

        $this->assertSame( $envois, $this->envois );
    }

    public static function retraits(): array {
        return [
            'à venir' => [ '2025-09-01', [ 'marie@test.fr|Garde retirée' ] ],
            'passé'   => [ '2025-07-01', [] ],
        ];
    }

    public function test_pas_d_affectation_sur_une_reservation_non_confirmee(): void {
        $this->sejour( '2025-09-01', '2025-09-03', 'NON_CONFIRME' );
        $this->repo->shouldNotReceive( 'ajouter' );

        $this->expectException( ForbiddenException::class );
        $this->service->affecter( 1, 7 );
    }

    public function test_la_garde_est_acquise_sans_validation_et_le_resp_prevenu(): void {
        $this->sejour( '2025-09-01', '2025-09-03' );
        $this->repo->shouldReceive( 'find' )->andReturn( null );
        $this->repo->shouldReceive( 'ajouter' )->once()->with( 1, 7, null );
        $this->repo->shouldNotReceive( 'supprimer' );

        $this->service->prendre( 1, 7 );

        $this->assertSame( [ 'resp@test.fr|Nouvelle garde' ], $this->envois );
    }

    public function test_pas_de_garde_sur_une_reservation_non_confirmee(): void {
        $this->sejour( '2025-09-01', '2025-09-03', 'NON_CONFIRME' );
        $this->repo->shouldNotReceive( 'ajouter' );

        $this->expectException( ForbiddenException::class );
        $this->service->prendre( 1, 7 );
    }

    public function test_desistement_tardif_previent_le_resp_et_les_autres_gardiens(): void {
        $this->sejour( '2025-07-15', '2025-07-16' );
        $this->repo->shouldReceive( 'find' )->andReturn( [ 'user_id' => 7 ] );
        $this->repo->shouldReceive( 'supprimer' )->once()->with( 1, 7 );

        $this->service->se_desister( 1, 7 );

        $this->assertSame( [ 'resp@test.fr|Désistement de garde', 'paul@test.fr|Un gardien se désiste' ], $this->envois );
    }

    public function test_desistement_lointain_ne_previent_que_le_resp(): void {
        $this->sejour( '2025-09-01', '2025-09-03' );
        $this->repo->shouldReceive( 'find' )->andReturn( [ 'user_id' => 7 ] );
        $this->repo->shouldReceive( 'supprimer' )->once();

        $this->service->se_desister( 1, 7 );

        $this->assertSame( [ 'resp@test.fr|Désistement de garde' ], $this->envois );
    }

    public function test_desistement_impossible_une_fois_le_sejour_commence(): void {
        $this->sejour( '2025-07-10', '2025-07-12' );
        $this->repo->shouldReceive( 'find' )->andReturn( [ 'user_id' => 7 ] );
        $this->repo->shouldNotReceive( 'supprimer' );

        $this->expectException( ConflictException::class );
        $this->service->se_desister( 1, 7 );
    }

    public function test_seul_un_gardien_peut_etre_affecte(): void {
        $this->sejour( '2025-09-01', '2025-09-03' );
        $this->repo->shouldNotReceive( 'ajouter' );

        $this->expectException( InvalidInputException::class );
        $this->service->affecter( 1, 9 );
    }

    public function test_affectation_par_le_resp_previent_le_gardien(): void {
        $this->sejour( '2025-09-01', '2025-09-03' );
        $this->repo->shouldReceive( 'find' )->andReturn( null );
        $this->repo->shouldReceive( 'ajouter' )->once()->with( 1, 7 );

        $this->service->affecter( 1, 7 );

        $this->assertSame( [ 'marie@test.fr|Vous êtes de garde' ], $this->envois );
    }

    public function test_prenoms_de_la_facture_sans_initiale_ni_nom(): void {
        $this->repo->shouldReceive( 'find_par_sejours' )->andReturn( [
            [ 'sejour_id' => 1, 'user_id' => 7 ],
            [ 'sejour_id' => 1, 'user_id' => 8 ],
            [ 'sejour_id' => 1, 'user_id' => 9 ],
        ] );

        $this->assertSame( 'Marie et Paul', $this->service->prenoms( 1 ) );
    }

    public function test_enrichit_les_sejours_avec_prenom_et_initiale(): void {
        $sejour = $this->sejour( '2025-09-01', '2025-09-03' );
        $this->repo->shouldReceive( 'find_par_sejours' )->andReturn( [
            [ 'sejour_id' => 1, 'user_id' => 7 ],
        ] );

        [ $vu ] = $this->service->enrichir( [ $sejour ], 8 );

        $this->assertSame( [ [ 'id' => 7, 'nom' => 'Marie D.', 'arrivee' => null, 'depart' => null ] ], $vu['gardiens'] );
        $this->assertFalse( $vu['de_garde'] );
        $this->assertTrue( $vu['prenable'] );
    }

    /** @dataProvider rappels */
    public function test_rappels( string $debut, ?string $deja_1, array $marques ): void {
        $this->repo->shouldReceive( 'find_a_rappeler' )->once()->with( '2025-07-10', '2025-07-18' )->andReturn( [ [
            'sejour_id' => 1, 'user_id' => 7, 'date_debut' => $debut, 'date_fin' => $debut,
            'rappel_1_pour' => $deja_1, 'rappel_2_pour' => null,
        ] ] );
        if ( $marques ) {
            $this->repo->shouldReceive( 'marquer_rappel' )->once()->with( 1, 7, array_fill_keys( $marques, $debut ) );
        } else {
            $this->repo->shouldNotReceive( 'marquer_rappel' );
        }

        $this->service->envoyer_rappels();

        $this->assertCount( $marques ? 1 : 0, $this->envois );
    }

    public static function rappels(): array {
        return [
            'à 8 jours'                        => [ '2025-07-18', null, [ 'rappel_1_pour' ] ],
            'déjà envoyé'                      => [ '2025-07-18', '2025-07-18', [] ],
            'dates du séjour changées'         => [ '2025-07-17', '2025-07-18', [ 'rappel_1_pour' ] ],
            'la veille'                        => [ '2025-07-11', '2025-07-11', [ 'rappel_2_pour' ] ],
            'pris la veille : un seul message' => [ '2025-07-11', null, [ 'rappel_1_pour', 'rappel_2_pour' ] ],
        ];
    }

    public function test_desistement_supprime_le_creneau_reserve_sur_ces_dates(): void {
        $this->sejour( '2025-09-05', '2025-09-07' );
        $this->creneaux = [
            [ 'id' => 3, 'user_id' => 7, 'arrivee' => '2025-09-05 10:00:00', 'depart' => '2025-09-07 18:00:00' ],
            [ 'id' => 4, 'user_id' => 7, 'arrivee' => '2025-10-03 10:00:00', 'depart' => '2025-10-05 18:00:00' ],
        ];
        $this->repo->shouldReceive( 'find' )->andReturn( [ 'user_id' => 7 ] );
        $this->repo->shouldReceive( 'supprimer' )->once();
        $this->reservations->shouldReceive( 'supprimer' )->once()->with( 3 );

        $this->service->se_desister( 1, 7 );
    }

    public function test_des_horaires_hors_des_jours_d_arrivee_et_de_depart_sont_refuses(): void {
        $this->sejour( '2025-09-01', '2025-09-07' );
        $this->repo->shouldReceive( 'find' )->andReturn( null );
        $this->repo->shouldNotReceive( 'ajouter' );

        $this->expectException( InvalidInputException::class );
        $this->service->prendre( 1, 7, [ 'arrivee' => '2025-09-03 10:00:00', 'depart' => '2025-09-04 10:00:00' ] );
    }

    /** @dataProvider alertes */
    public function test_alerte_de_garde_incomplete( array $gardes, ?string $deja, int $attendus ): void {
        $this->repo->shouldReceive( 'find_arrivant' )->with( '2025-07-10', '2025-07-24' )->andReturn( [ [
            'id' => 1, 'date_debut' => '2025-07-18', 'date_fin' => '2025-07-20',
            'heure_arrivee_prevue' => '18:00:00', 'heure_depart_prevu' => '16:00:00', 'alerte_garde_pour' => $deja,
        ] ] );
        $this->repo->shouldReceive( 'find_par_sejours' )->andReturn( $gardes );
        $this->repo->shouldReceive( 'marquer_alerte' )->times( $attendus )->with( 1, '2025-07-18' );

        $this->service->envoyer_alertes();

        $this->assertCount( $attendus, $this->envois );
    }

    public static function alertes(): array {
        $depart_seul = [ 'sejour_id' => 1, 'user_id' => 7, 'arrivee' => '2025-07-20 10:00:00', 'depart' => '2025-07-20 18:00:00' ];
        return [
            'aucun gardien'          => [ [], null, 1 ],
            'personne à l\'arrivée'  => [ [ $depart_seul ], null, 1 ],
            'gardien tout le séjour' => [ [ [ 'sejour_id' => 1, 'user_id' => 8 ] ], null, 0 ],
            'déjà signalé'           => [ [], '2025-07-18', 0 ],
        ];
    }
}
