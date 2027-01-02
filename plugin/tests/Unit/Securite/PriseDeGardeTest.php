<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Brain\Monkey\Functions;
use Locagest\Api\Auth;
use Locagest\Api\GardeController;
use Locagest\Service\GardeService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class PriseDeGardeTest extends LocagestUnitTestCase {

    public function test_seul_le_role_gardien_prend_ou_quitte_une_garde(): void {
        $permissions = [];
        Functions\when( 'register_rest_route' )->alias( function ( $ns, $route, $args ) use ( &$permissions ) {
            if ( str_ends_with( $route, '/gardes/moi' ) ) $permissions[ $args['methods'] ] = $args['permission_callback'];
        } );
        Functions\when( 'is_wp_error' )->alias( fn( $v ) => $v instanceof \WP_Error );
        Functions\when( 'home_url' )->justReturn( 'https://test.local' );
        $comptes = [];
        Functions\when( 'get_userdata' )->alias( function ( $id ) use ( &$comptes ) { return $comptes[ $id ]; } );

        ( new GardeController( Mockery::mock( GardeService::class ) ) )->register_routes();
        $this->assertEqualsCanonicalizing( [ 'POST', 'DELETE' ], array_keys( $permissions ) );

        $roles = [ 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier', 'locagest_administrateur' ];
        foreach ( $roles as $i => $role ) {
            $comptes[ $i + 1 ] = new \WP_User( $i + 1, [ $role ] );
            $jeton = Auth::generate_token( $comptes[ $i + 1 ] )['token'];

            foreach ( $permissions as $permission ) {
                $reponse = $permission( new \WP_REST_Request( headers: [ 'Authorization' => "Bearer $jeton" ] ) );
                $this->assertSame( $role === 'locagest_gardien', $reponse === true, $role );
            }
        }
    }

    public function test_seul_le_resp_location_gere_le_planning(): void {
        $permissions = [];
        Functions\when( 'register_rest_route' )->alias( function ( $ns, $route, $args ) use ( &$permissions ) {
            if ( ! str_ends_with( $route, '/gardes/moi' ) ) $permissions[] = $args['permission_callback'];
        } );
        Functions\when( 'is_wp_error' )->alias( fn( $v ) => $v instanceof \WP_Error );
        Functions\when( 'home_url' )->justReturn( 'https://test.local' );
        $comptes = [];
        Functions\when( 'get_userdata' )->alias( function ( $id ) use ( &$comptes ) { return $comptes[ $id ]; } );

        ( new GardeController( Mockery::mock( GardeService::class ) ) )->register_routes();
        $this->assertCount( 3, $permissions );

        foreach ( [ 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier' ] as $i => $role ) {
            $comptes[ $i + 1 ] = new \WP_User( $i + 1, [ $role ] );
            $jeton = Auth::generate_token( $comptes[ $i + 1 ] )['token'];

            foreach ( $permissions as $permission ) {
                $reponse = $permission( new \WP_REST_Request( headers: [ 'Authorization' => "Bearer $jeton" ] ) );
                $this->assertSame( $role === 'locagest_resp_location', $reponse === true, $role );
            }
        }
    }

    public function test_seul_un_gardien_reserve_un_creneau_le_resp_peut_les_lire(): void {
        $routes = [];
        Functions\when( 'register_rest_route' )->alias( function ( $ns, $route, $args ) use ( &$routes ) {
            $routes[] = [ $args['methods'], $args['permission_callback'] ];
        } );
        Functions\when( 'is_wp_error' )->alias( fn( $v ) => $v instanceof \WP_Error );
        Functions\when( 'home_url' )->justReturn( 'https://test.local' );
        $comptes = [];
        Functions\when( 'get_userdata' )->alias( function ( $id ) use ( &$comptes ) { return $comptes[ $id ]; } );

        ( new \Locagest\Api\ReservationGardeController( Mockery::mock( \Locagest\Service\ReservationGardeService::class ) ) )->register_routes();
        $this->assertCount( 4, $routes );

        foreach ( [ 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier' ] as $i => $role ) {
            $comptes[ $i + 1 ] = new \WP_User( $i + 1, [ $role ] );
            $jeton = Auth::generate_token( $comptes[ $i + 1 ] )['token'];

            foreach ( $routes as [ $methode, $permission ] ) {
                $attendu = $role === 'locagest_gardien' || ( $methode === 'GET' && $role === 'locagest_resp_location' );
                $this->assertSame( $attendu, $permission( new \WP_REST_Request( headers: [ 'Authorization' => "Bearer $jeton" ] ) ) === true, "$role $methode" );
            }
        }
    }
}
