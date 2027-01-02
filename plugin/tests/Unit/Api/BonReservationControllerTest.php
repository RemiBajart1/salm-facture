<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Api;

use Locagest\Api\BonReservationController;
use Locagest\Service\BonReservationService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class BonReservationControllerTest extends LocagestUnitTestCase {

    private function lister( string $role, array $sejour ): \WP_REST_Response {
        $service = Mockery::mock( BonReservationService::class );
        $service->shouldReceive( 'lister' )->andReturn( [ 'bons' => [ [ 'numero' => 'BR-2' ], [ 'numero' => 'BR-1' ] ] ] );
        $sejour_service = Mockery::mock( SejourService::class );
        $sejour_service->shouldReceive( 'find_or_fail' )->andReturn( $sejour );

        $request = Mockery::mock( \WP_REST_Request::class, \ArrayAccess::class );
        $request->shouldReceive( 'offsetGet' )->with( 'id' )->andReturn( 1 );
        $request->shouldReceive( 'get_param' )->with( '_jwt_user_roles' )->andReturn( [ $role ] );

        return ( new BonReservationController( $service, $sejour_service ) )->lister( $request );
    }

    public function test_gardien_refuse_tant_que_non_confirme(): void {
        $this->assertSame( 403, $this->lister( 'locagest_gardien', [ 'statut' => 'NON_CONFIRME' ] )->get_status() );
        $this->assertSame( 403, $this->lister( 'locagest_gardien', [ 'statut' => 'ANNULE', 'annule_non_confirme' => '1' ] )->get_status() );
    }

    public function test_sejour_annule_apres_confirmation_ferme_au_gardien_seul(): void {
        $this->assertSame( 403, $this->lister( 'locagest_gardien', [ 'statut' => 'ANNULE' ] )->get_status() );
        $this->assertSame( 200, $this->lister( 'locagest_resp_location', [ 'statut' => 'ANNULE' ] )->get_status() );
    }

    public function test_gardien_ne_voit_que_le_bon_valide(): void {
        $response = $this->lister( 'locagest_gardien', [ 'statut' => 'PLANIFIE' ] );

        $this->assertSame( [ [ 'numero' => 'BR-2' ] ], $response->get_data()['bons'] );
    }

    public function test_resp_location_voit_tous_les_bons(): void {
        $response = $this->lister( 'locagest_resp_location', [ 'statut' => 'NON_CONFIRME' ] );

        $this->assertCount( 2, $response->get_data()['bons'] );
    }

    public function test_un_acompte_illisible_est_refuse(): void {
        $service = Mockery::mock( BonReservationService::class );
        $service->shouldNotReceive( 'generer' );
        $request = Mockery::mock( \WP_REST_Request::class );
        $request->shouldReceive( 'get_json_params' )->andReturn( [ 'montant_acompte' => '12abc' ] );

        $response = ( new BonReservationController( $service, Mockery::mock( SejourService::class ) ) )->generer( $request );

        $this->assertSame( 400, $response->get_status() );
    }
}
