<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Brain\Monkey\Functions;
use Locagest\Api\HelloAssoController;
use Locagest\Repository\HelloAssoConfigRepository;
use Locagest\Service\HelloAssoClient;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class HelloAssoConfigTest extends LocagestUnitTestCase {

    private array $options = [];
    private array $appels  = [];
    private int   $statut  = 200;

    protected function setUp(): void {
        parent::setUp();
        if ( ! defined( 'LOCAGEST_ENCRYPTION_KEY' ) ) define( 'LOCAGEST_ENCRYPTION_KEY', str_repeat( 'k', 32 ) );
        Functions\when( 'get_option' )->alias( fn( $nom, $defaut = false ) => $this->options[ $nom ] ?? $defaut );
        Functions\when( 'update_option' )->alias( function ( $nom, $valeur ) { $this->options[ $nom ] = $valeur; return true; } );
        Functions\when( 'wp_remote_post' )->alias( function ( $url, $args ) { $this->appels[] = [ $url, $args['body'] ]; return []; } );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn() => $this->statut );
        Functions\when( 'is_wp_error' )->justReturn( false );
    }

    private function enregistrer( array $corps ): \WP_REST_Response {
        $request = Mockery::mock( \WP_REST_Request::class );
        $request->shouldReceive( 'get_json_params' )->andReturn( $corps );
        return ( new HelloAssoController( new HelloAssoConfigRepository(), new HelloAssoClient() ) )->enregistrer( $request );
    }

    private const SAISIE = [ 'organisation' => 'ucjg-salm', 'client_id' => 'abc', 'client_secret' => 'tres-secret' ];

    public function test_le_secret_est_chiffre_et_jamais_renvoye(): void {
        $reponse = $this->enregistrer( self::SAISIE );

        $this->assertSame( 200, $reponse->get_status() );
        $this->assertTrue( $reponse->get_data()['secret_defini'] );
        $this->assertStringNotContainsString( 'tres-secret', json_encode( $reponse->get_data() ) );
        $this->assertStringNotContainsString( 'tres-secret', base64_decode( $this->options['locagest_helloasso']['secret'] ) );
        $this->assertSame( 'tres-secret', ( new HelloAssoConfigRepository() )->secret() );
        $this->assertSame( 'https://api.helloasso.com/oauth2/token', $this->appels[0][0] );
    }

    public function test_un_secret_vide_conserve_le_precedent(): void {
        $this->enregistrer( self::SAISIE );
        $reponse = $this->enregistrer( [ 'organisation' => 'autre', 'client_id' => 'abc', 'client_secret' => '' ] );

        $this->assertSame( 200, $reponse->get_status() );
        $this->assertSame( 'tres-secret', $this->appels[1][1]['client_secret'] );
    }

    public function test_un_nouveau_client_id_exige_son_secret(): void {
        $this->enregistrer( self::SAISIE );
        $reponse = $this->enregistrer( [ 'organisation' => 'ucjg-salm', 'client_id' => 'xyz', 'client_secret' => '' ] );

        $this->assertSame( 400, $reponse->get_status() );
        $this->assertCount( 1, $this->appels );
    }

    public function test_des_identifiants_refuses_ne_sont_pas_enregistres(): void {
        $this->statut = 401;

        $this->assertSame( 400, $this->enregistrer( self::SAISIE )->get_status() );
        $this->assertSame( [], $this->options );
    }

    public function test_helloasso_injoignable_ne_met_pas_la_saisie_en_cause(): void {
        $this->statut = 500;

        $this->assertSame( 502, $this->enregistrer( self::SAISIE )->get_status() );
        $this->assertSame( [], $this->options );
    }

    public function test_un_identifiant_d_association_qui_change_l_adresse_est_refuse(): void {
        $reponse = $this->enregistrer( [ 'organisation' => '../autre' ] + self::SAISIE );

        $this->assertSame( 400, $reponse->get_status() );
        $this->assertSame( [], $this->appels );
    }
}
