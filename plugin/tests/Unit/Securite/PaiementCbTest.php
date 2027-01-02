<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Brain\Monkey\Functions;
use Locagest\Api\PagePaiement;
use Locagest\Api\PaiementCbController;
use Locagest\Service\PaiementCbService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class PaiementCbTest extends LocagestUnitTestCase {

    private function requete( array $corps, array $roles = [] ): \WP_REST_Request {
        $request = Mockery::mock( \WP_REST_Request::class );
        $request->shouldReceive( 'get_json_params' )->andReturn( $corps );
        $request->shouldReceive( 'get_param' )->andReturnUsing( fn( $nom ) => [ 'id' => 3, '_jwt_user_id' => 7, '_jwt_user_roles' => $roles ][ $nom ] ?? null );
        return $request;
    }

    public function test_chaque_role_ne_propose_que_son_paiement(): void {
        $service = Mockery::mock( PaiementCbService::class );
        $service->shouldNotReceive( 'demander' );
        $controller = new PaiementCbController( $service );

        $this->assertSame( 403, $controller->demander( $this->requete( [ 'objet' => 'ACOMPTE' ], [ 'locagest_gardien' ] ) )->get_status() );
        $this->assertSame( 403, $controller->demander( $this->requete( [ 'objet' => 'SOLDE' ], [ 'locagest_resp_location' ] ) )->get_status() );
    }

    public function test_le_gardien_passe_par_le_controle_de_visibilite_pas_le_resp_location(): void {
        $service = Mockery::mock( PaiementCbService::class );
        $service->shouldReceive( 'exiger_visible_au_gardien' )->twice()->with( 3 );
        $service->shouldReceive( 'etat' )->twice()->andReturn( [] );
        $service->shouldReceive( 'verifier' )->once()->andReturn( 0 );
        $controller = new PaiementCbController( $service );

        $controller->etat( $this->requete( [], [ 'locagest_gardien' ] ) );
        $controller->etat( $this->requete( [], [ 'locagest_gardien', 'locagest_resp_location' ] ) );
        $controller->verifier( $this->requete( [], [ 'locagest_gardien' ] ) );
    }

    public function test_une_notification_sans_jeton_est_ignoree(): void {
        $service = Mockery::mock( PaiementCbService::class );
        $service->shouldNotReceive( 'notifier' );
        $controller = new PaiementCbController( $service );

        $this->assertSame( 200, $controller->notifier( $this->requete( [ 'metadata' => [ 'jeton' => [ 'x' ] ] ] ) )->get_status() );
        $this->assertSame( 200, $controller->notifier( $this->requete( [] ) )->get_status() );
    }

    public function test_la_page_echappe_le_texte_et_ne_propose_de_payer_que_ce_qui_est_du(): void {
        $page = [ 'libelle' => 'Solde <script>', 'montant' => 1234.5, 'etat' => 'A_PAYER' ];

        $html = PagePaiement::rendre( $page, false );
        $this->assertStringContainsString( 'lang="fr"', $html );
        $this->assertStringNotContainsString( '<script>', $html );
        $this->assertStringContainsString( '1 234,50 €', $html );
        $this->assertStringContainsString( 'Payer par carte', $html );
        $this->assertStringContainsString( 'ne payez pas une seconde fois', PagePaiement::rendre( $page, true ) );
        $this->assertStringNotContainsString( '<form', PagePaiement::rendre( [ 'etat' => 'REGLE' ] + $page, false ) );
        $this->assertStringNotContainsString( '<form', PagePaiement::rendre( [ 'etat' => 'INDISPONIBLE' ] + $page, false ) );
        $this->assertStringNotContainsString( 'réglé', PagePaiement::rendre( [ 'etat' => 'SANS_OBJET' ] + $page, false ) );
    }
}
