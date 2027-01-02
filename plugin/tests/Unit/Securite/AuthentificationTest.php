<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Brain\Monkey\Functions;
use Firebase\JWT\JWT;
use Locagest\Api\Auth;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\AuditLog;
use Locagest\Utils\LimiteConnexion;

class AuthentificationTest extends LocagestUnitTestCase {

    private function requete( array $roles_du_jeton ): \WP_REST_Request {
        $jeton = JWT::encode( [ 'user_id' => 3, 'roles' => $roles_du_jeton, 'exp' => time() + 60 ], LOCAGEST_JWT_SECRET, 'HS256' );
        return new \WP_REST_Request( 'GET', '/locagest/v1/sejours', [ 'Authorization' => "Bearer $jeton" ] );
    }

    public function test_les_roles_viennent_du_compte_et_non_du_jeton(): void {
        Functions\when( 'is_wp_error' )->alias( fn( $v ) => $v instanceof \WP_Error );
        Functions\when( 'get_userdata' )->justReturn( new \WP_User( 3, [ 'locagest_gardien' ] ) );
        $requete = $this->requete( [ 'locagest_tresorier' ] );

        $refus = Auth::require_role( 'locagest_tresorier' )( $requete );

        $this->assertInstanceOf( \WP_Error::class, $refus );
        $this->assertSame( 403, $refus->data['status'] );
    }

    public function test_un_compte_supprime_perd_l_acces(): void {
        Functions\when( 'get_userdata' )->justReturn( false );

        $refus = Auth::require_auth( $this->requete( [ 'locagest_tresorier' ] ) );

        $this->assertSame( 401, $refus->data['status'] );
    }

    public function test_un_compte_bloque_est_refuse_meme_avec_le_bon_mot_de_passe(): void {
        Functions\when( 'get_user_by' )->justReturn( new \WP_User( 3 ) );
        Functions\when( 'get_transient' )->justReturn( 5 );

        $refus = LimiteConnexion::verifier( new \WP_User( 3 ), 'resp' );

        $this->assertInstanceOf( \WP_Error::class, $refus );
        $this->assertSame( LimiteConnexion::CODE, $refus->code );
    }

    public function test_les_variantes_d_un_identifiant_partagent_le_compteur(): void {
        // « resp@test.fr » et « resp » désignent le même compte.
        Functions\when( 'get_user_by' )->alias( fn( $champ ) => new \WP_User( 3 ) );
        $cles = [];
        Functions\when( 'get_transient' )->justReturn( 0 );
        Functions\when( 'set_transient' )->alias( function ( $cle ) use ( &$cles ) { $cles[] = $cle; } );

        LimiteConnexion::echec( 'resp' );
        LimiteConnexion::echec( 'resp@test.fr' );

        $this->assertCount( 2, $cles );
        $this->assertSame( $cles[0], $cles[1] );
    }

    public function test_une_modification_est_tracee_avec_son_auteur(): void {
        $fichier = tempnam( sys_get_temp_dir(), 'audit' );
        $log     = ini_set( 'error_log', $fichier );

        AuditLog::tracer_modification( new \WP_REST_Response( null, 200 ), null, new \WP_REST_Request( 'PATCH', '/locagest/v1/admin/config', params: [ '_jwt_user_id' => 3 ] ) );
        AuditLog::tracer_modification( new \WP_REST_Response( null, 200 ), null, new \WP_REST_Request( 'GET', '/locagest/v1/sejours' ) );
        AuditLog::tracer_modification( new \WP_REST_Response( null, 401 ), null, new \WP_REST_Request( 'DELETE', '/locagest/v1/admin/tarifs/1', params: [ '_jwt_user_id' => 99 ] ) );
        ini_set( 'error_log', (string) $log );

        $lignes = file( $fichier );
        unlink( $fichier );
        $this->assertCount( 2, $lignes );
        $this->assertStringContainsString( 'user=3 PATCH /locagest/v1/admin/config status=200', $lignes[0] );
        $this->assertStringContainsString( 'user=0 DELETE', $lignes[1] );
    }

    public function test_un_jeton_limite_au_gardien_ne_donne_pas_les_autres_droits(): void {
        Functions\when( 'home_url' )->justReturn( 'https://exemple.test' );
        $compte = new \WP_User( 1, [ 'locagest_gardien', 'locagest_tresorier' ] );
        Functions\when( 'get_userdata' )->justReturn( $compte );
        $jeton   = Auth::generate_token( $compte, [ 'locagest_gardien' ] )['token'];
        $requete = new \WP_REST_Request( 'GET', '/', [ 'Authorization' => 'Bearer ' . $jeton ] );

        $this->assertTrue( Auth::require_auth( $requete ) );
        $this->assertSame( [ 'locagest_gardien' ], $requete->get_param( '_jwt_user_roles' ) );
    }
}
