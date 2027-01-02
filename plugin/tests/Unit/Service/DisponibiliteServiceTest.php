<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\PeriodeIndisponibleRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Service\DisponibiliteService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Mockery;

class DisponibiliteServiceTest extends LocagestUnitTestCase {

    private DisponibiliteService $service;
    private PeriodeIndisponibleRepository $periodes;
    private SejourRepository $sejours;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2027-01-02' );
        Functions\when( 'wp_check_invalid_utf8' )->returnArg();
        $this->periodes = Mockery::mock( PeriodeIndisponibleRepository::class );
        $this->sejours  = Mockery::mock( SejourRepository::class );
        $this->service  = new DisponibiliteService( $this->periodes, $this->sejours );
    }

    public function test_le_calendrier_public_ne_recoit_que_des_dates_et_des_etats(): void {
        $this->sejours->shouldReceive( 'find_occupations' )->with( '2027-01-02' )->andReturn( [
            [ 'date_debut' => '2027-01-09', 'date_fin' => '2027-01-10', 'statut' => 'PLANIFIE' ],
            [ 'date_debut' => '2027-02-12', 'date_fin' => '2027-02-14', 'statut' => 'NON_CONFIRME' ],
        ] );
        $this->periodes->shouldReceive( 'find_depuis' )->andReturn( [
            [ 'id' => '1', 'date_debut' => '2027-03-13', 'date_fin' => '2027-03-14', 'motif' => 'Travaux' ],
        ] );

        $this->assertSame( [
            [ 'debut' => '2027-01-09', 'fin' => '2027-01-10', 'etat' => 'RESERVE' ],
            [ 'debut' => '2027-02-12', 'fin' => '2027-02-14', 'etat' => 'ATTENTE' ],
            [ 'debut' => '2027-03-13', 'fin' => '2027-03-14', 'etat' => 'INDISPONIBLE' ],
        ], $this->service->occupations_publiques() );
    }

    public function test_cree_une_periode_et_signale_les_sejours_concernes(): void {
        $this->periodes->shouldReceive( 'create' )->once()
            ->with( [ 'date_debut' => '2027-03-13', 'date_fin' => '2027-03-14', 'motif' => 'Travaux de printemps' ] )
            ->andReturn( 7 );
        $this->sejours->shouldReceive( 'compter_entre' )->with( '2027-03-13', '2027-03-14' )->andReturn( 1 );

        $this->assertSame( [ 'id' => 7, 'sejours_concernes' => 1 ], $this->service->creer( [
            'date_debut' => '2027-03-13', 'date_fin' => '2027-03-14', 'motif' => " Travaux\nde printemps ",
        ] ) );
    }

    public static function saisies_refusees(): array {
        return [
            'sans motif'        => [ [ 'date_debut' => '2027-03-13', 'date_fin' => '2027-03-14', 'motif' => ' ' ] ],
            'période passée'    => [ [ 'date_debut' => '2026-03-13', 'date_fin' => '2026-03-14', 'motif' => 'x' ] ],
            'fin avant début'   => [ [ 'date_debut' => '2027-03-14', 'date_fin' => '2027-03-13', 'motif' => 'x' ] ],
            'date inexistante'  => [ [ 'date_debut' => '2027-02-30', 'date_fin' => '2027-03-13', 'motif' => 'x' ] ],
            'motif trop long'   => [ [ 'date_debut' => '2027-03-13', 'date_fin' => '2027-03-14', 'motif' => str_repeat( 'a', 201 ) ] ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'saisies_refusees' )]
    public function test_refuse_une_saisie_invalide( array $saisie ): void {
        $this->periodes->shouldNotReceive( 'create' );

        $this->expectException( InvalidInputException::class );
        $this->service->creer( $saisie );
    }

    public function test_ne_supprime_pas_une_periode_inconnue(): void {
        $this->periodes->shouldReceive( 'find_by_id' )->andReturn( null );
        $this->periodes->shouldNotReceive( 'delete' );

        $this->expectException( NotFoundException::class );
        $this->service->supprimer( 9 );
    }
}
