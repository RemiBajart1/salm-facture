<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Brain\Monkey\Functions;
use Locagest\Plugin;
use Locagest\Tests\Unit\LocagestUnitTestCase;

class RoutesProtegeesTest extends LocagestUnitTestCase {

    /** Publiques par conception : connexion, téléchargement par lien signé, notification HelloAsso revérifiée par l'API,
     *  disponibilités du calendrier du site (dates et états seuls). */
    private const PUBLIQUES = [ '/auth/token', '/files/download', '/helloasso/notification', '/disponibilites' ];

    public function test_toutes_les_routes_exigent_une_authentification(): void {
        $routes = [];
        Functions\when( 'register_rest_route' )->alias( function ( $ns, $route, $args ) use ( &$routes ) {
            foreach ( isset( $args['methods'] ) ? [ $args ] : $args as $definition ) {
                $routes[] = [ $route, $definition['permission_callback'] ?? null ];
            }
        } );
        Functions\when( 'is_wp_error' )->alias( fn( $v ) => $v instanceof \WP_Error );
        $GLOBALS['wpdb'] = new class { public string $prefix = 'wp_'; };

        $plugin = Plugin::instance_for_tests();
        $plugin->register_routes();
        $plugin->register_file_download_route();
        unset( $GLOBALS['wpdb'] );

        $this->assertGreaterThan( 30, count( $routes ) );
        foreach ( $routes as [ $route, $permission ] ) {
            if ( in_array( $route, self::PUBLIQUES, true ) ) continue;

            $this->assertInstanceOf( \Closure::class, $permission, "Route sans contrôle d'accès : $route" );
            $refus = $permission( new \WP_REST_Request() );
            $this->assertInstanceOf( \WP_Error::class, $refus, "Route ouverte sans jeton : $route" );
        }
    }
}
