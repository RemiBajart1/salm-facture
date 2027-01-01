<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\CacheStatistiques;
use Mockery;

class CacheStatistiquesTest extends LocagestUnitTestCase {

    private mixed $transient = false;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'get_transient' )->alias( fn() => $this->transient );
        Functions\when( 'set_transient' )->alias( function ( $cle, $valeur ): void { $this->transient = $valeur; } );
        Functions\when( 'delete_transient' )->alias( function (): void { $this->transient = false; } );
    }

    private function requete( string $methode, string $route ): \WP_REST_Request {
        $requete = Mockery::mock( \WP_REST_Request::class );
        $requete->shouldReceive( 'get_method' )->andReturn( $methode );
        $requete->shouldReceive( 'get_route' )->andReturn( $route );
        return $requete;
    }

    public function test_les_totaux_ne_sont_recalcules_qu_apres_une_modification(): void {
        \Brain\Monkey\Functions\when( 'current_time' )->justReturn( '2027-01-01' );
        $calculs = 0;
        $lire    = function ( int $annee = 2027 ) use ( &$calculs ): array {
            return CacheStatistiques::lire_ou_calculer( $annee, function ( int $an ) use ( &$calculs ): array {
                return [ 'annee' => $an, 'calcul' => ++$calculs ];
            } );
        };

        $this->assertSame( 1, $lire()['calcul'] );
        CacheStatistiques::vider_apres_modification( null, null, $this->requete( 'GET', '/locagest/v1/sejours' ) );
        CacheStatistiques::vider_apres_modification( null, null, $this->requete( 'POST', '/wp/v2/posts' ) );
        $this->assertSame( 1, $lire()['calcul'] );

        foreach ( [
            [ 'POST', '/locagest/v1/sejours' ],
            [ 'PUT', '/locagest/v1/sejours/1' ],
            [ 'POST', '/locagest/v1/sejours/1/facture' ],
        ] as $i => [ $methode, $route ] ) {
            CacheStatistiques::vider_apres_modification( null, null, $this->requete( $methode, $route ) );
            $this->assertSame( $i + 2, $lire()['calcul'], "$methode $route" );
        }

        // Changement d'année : les totaux de l'an passé ne sont pas réutilisés.
        $this->assertSame( 2028, $lire( 2028 )['annee'] );
    }
}
