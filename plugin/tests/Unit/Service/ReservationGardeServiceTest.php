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
use Locagest\Service\ReservationGardeService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Mockery;

class ReservationGardeServiceTest extends LocagestUnitTestCase {

    private const CRENEAU = [ 'id' => 3, 'user_id' => 7, 'arrivee' => '2027-03-05 20:00:00', 'depart' => '2027-03-07 18:00:00' ];

    private ReservationGardeService $service;
    private ReservationGardeRepository $repo;
    private GardeRepository $gardes;
    private SejourRepository $sejours;
    private GardeService $garde_service;
    /** @var string[] « destinataire|sujet » */
    private array $envois = [];
    /** @var string[] */
    private array $messages = [];

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2027-01-02' );
        Functions\when( 'get_userdata' )->justReturn( (object) [ 'user_email' => 'marie@test.fr' ] );

        $this->repo          = Mockery::mock( ReservationGardeRepository::class );
        $this->gardes        = Mockery::mock( GardeRepository::class );
        $this->sejours       = Mockery::mock( SejourRepository::class );
        $this->garde_service = Mockery::mock( GardeService::class );
        $this->garde_service->shouldReceive( 'est_gardien' )->andReturn( true );
        $this->garde_service->shouldReceive( 'nom' )->andReturn( 'Marie D.' );
        $this->garde_service->shouldReceive( 'est_de_garde' )->andReturn( false )->byDefault();
        $config = Mockery::mock( ConfigSiteRepository::class );
        $config->shouldReceive( 'get' )->andReturn( 'resp@test.fr' );
        $email = Mockery::mock( EmailService::class );
        $email->shouldReceive( 'envoyer_message' )->andReturnUsing( function ( string $to, string $sujet, string $message ) {
            $this->envois[]   = "$to|$sujet";
            $this->messages[] = $message;
            return true;
        } );
        $this->service = new ReservationGardeService( $this->repo, $this->gardes, $this->sejours, $config, $email, $this->garde_service );
    }

    private function sejour( string $statut = 'PLANIFIE', array $champs = [] ): array {
        return $champs + [ 'id' => 1, 'statut' => $statut, 'date_debut' => '2027-03-05', 'date_fin' => '2027-03-07',
            'heure_arrivee_prevue' => '18:00:00', 'heure_depart_prevu' => '16:00:00' ];
    }

    public function test_reserver_sur_une_location_confirmee_affecte_avec_alerte_horaire(): void {
        $this->repo->shouldReceive( 'creer' )->once();
        $this->sejours->shouldReceive( 'find_entre' )->andReturn( [ $this->sejour() ] );
        $this->gardes->shouldReceive( 'ajouter' )->once()->with( 1, 7, [ 'arrivee' => '2027-03-05 20:00:00', 'depart' => '2027-03-07 18:00:00' ] );

        $this->service->reserver( 7, '2027-03-05 20:00', '2027-03-07 18:00' );

        $this->assertSame( [ 'marie@test.fr|Vous êtes de garde', 'resp@test.fr|Nouvelle garde' ], $this->envois );
        $this->assertStringContainsString( "ne couvrent pas l'arrivée", $this->messages[0] );
    }

    public function test_reserver_sur_une_demande_previent_le_resp_sans_affecter(): void {
        $this->repo->shouldReceive( 'creer' )->once();
        $this->sejours->shouldReceive( 'find_entre' )->andReturn( [ $this->sejour( 'NON_CONFIRME' ) ] );
        $this->gardes->shouldNotReceive( 'ajouter' );

        $this->service->reserver( 7, '2027-03-05 20:00', '2027-03-07 18:00' );

        $this->assertSame( [ "resp@test.fr|Un gardien s'est proposé" ], $this->envois );
    }

    public function test_la_confirmation_affecte_les_gardiens_proposes_sur_les_bons_jours(): void {
        $this->sejours->shouldReceive( 'find_by_id' )->andReturn( $this->sejour() );
        $this->repo->shouldReceive( 'find_depuis' )->andReturn( [
            self::CRENEAU,
            [ 'id' => 4, 'user_id' => 8, 'arrivee' => '2027-03-06 10:00:00', 'depart' => '2027-03-06 18:00:00' ],
        ] );
        $this->gardes->shouldReceive( 'ajouter' )->once()->with( 1, 7, Mockery::any() );

        $this->service->sejour_confirme( 1 );
    }

    public function test_une_modification_previent_sans_retirer_ni_reaffecter(): void {
        $this->sejours->shouldReceive( 'find_by_id' )->andReturn( $this->sejour( 'PLANIFIE', [ 'heure_arrivee_prevue' => '14:00:00' ] ) );
        $this->gardes->shouldReceive( 'find_par_sejours' )->andReturn( [ [ 'user_id' => 8 ] ] );
        $this->gardes->shouldNotReceive( 'supprimer', 'ajouter' );
        // Créneau déjà sur les anciennes dates : le gardien, retiré depuis, ne revient pas.
        $this->repo->shouldReceive( 'find_depuis' )->andReturn( [ self::CRENEAU ] );

        $this->service->sejour_modifie( $this->sejour() );

        $this->assertSame( [ 'marie@test.fr|Location modifiée' ], $this->envois );
    }

    public function test_une_modification_sans_changement_de_dates_ne_dit_rien(): void {
        $this->sejours->shouldReceive( 'find_by_id' )->andReturn( $this->sejour() );

        $this->service->sejour_modifie( $this->sejour() );

        $this->assertSame( [], $this->envois );
    }

    public function test_l_annulation_previent_les_gardiens(): void {
        $this->sejours->shouldReceive( 'find_by_id' )->andReturn( $this->sejour( 'ANNULE' ) );
        $this->gardes->shouldReceive( 'find_par_sejours' )->andReturn( [ [ 'user_id' => 7 ] ] );

        $this->service->sejour_annule( 1 );

        $this->assertSame( [ 'marie@test.fr|Location annulée' ], $this->envois );
    }

    public function test_on_ne_touche_pas_au_creneau_d_un_autre(): void {
        $this->repo->shouldReceive( 'find' )->andReturn( self::CRENEAU );
        $this->repo->shouldNotReceive( 'supprimer' );

        $this->expectException( ForbiddenException::class );
        $this->service->annuler( 3, 8 );
    }

    public function test_un_creneau_devenu_garde_ne_s_annule_plus(): void {
        $this->repo->shouldReceive( 'find' )->andReturn( self::CRENEAU );
        $this->sejours->shouldReceive( 'find_entre' )->andReturn( [ $this->sejour() ] );
        $this->garde_service->shouldReceive( 'est_de_garde' )->andReturn( true );
        $this->repo->shouldNotReceive( 'supprimer' );

        $this->expectException( ConflictException::class );
        $this->service->annuler( 3, 7 );
    }
}
