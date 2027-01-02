<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Api;

use Locagest\Api\SejourController;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Service\FactureService;
use Locagest\Service\PaiementService;
use Locagest\Service\SejourService;
use Locagest\Service\SupplementService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

/** Règle de confidentialité : un séjour non confirmé est inaccessible hors resp. location et trésorier. */
class SejourControllerNonConfirmeTest extends LocagestUnitTestCase {

    private function controller( LigneSejourRepository $ligne_repo ): SejourController {
        $sejour_repo = Mockery::mock( SejourRepository::class );
        $sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'NON_CONFIRME' ] );

        return new SejourController(
            $sejour_repo,
            Mockery::mock( SejourService::class ),
            Mockery::mock( FactureService::class ),
            Mockery::mock( PaiementService::class ),
            Mockery::mock( SupplementService::class ),
            $ligne_repo,
            $this->garde(),
        );
    }

    private function garde(): \Locagest\Service\GardeService {
        $garde = Mockery::mock( \Locagest\Service\GardeService::class );
        $garde->shouldReceive( 'enrichir' )->andReturnArg( 0 );
        return $garde;
    }

    private function request( string $role ): \WP_REST_Request {
        $request = Mockery::mock( \WP_REST_Request::class );
        $request->shouldReceive( 'get_param' )->with( '_jwt_user_roles' )->andReturn( [ $role ] );
        $request->shouldReceive( 'get_param' )->with( 'id' )->andReturn( 1 );
        return $request;
    }

    public function test_gardien_et_administrateur_sont_refuses(): void {
        $ligne_repo = Mockery::mock( LigneSejourRepository::class );
        $ligne_repo->shouldNotReceive( 'find_by_sejour' );

        foreach ( [ 'locagest_gardien', 'locagest_administrateur' ] as $role ) {
            $response = $this->controller( $ligne_repo )->get_lignes( $this->request( $role ) );
            $this->assertSame( 403, $response->get_status() );
        }
    }

    public function test_le_gardien_ne_change_pas_le_statut(): void {
        $sejour_service = Mockery::mock( SejourService::class );
        $sejour_service->shouldReceive( 'update_horaires' )->once()
            ->with( 1, [ 'heure_depart_reel' => '10:00' ] )->andReturn( [] );
        $sejour_repo = Mockery::mock( SejourRepository::class );
        $sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $facture_service = Mockery::mock( FactureService::class );
        $facture_service->shouldReceive( 'correction_payee_ouverte' )->andReturn( false );
        $controller = new SejourController(
            $sejour_repo, $sejour_service, $facture_service, Mockery::mock( PaiementService::class ),
            Mockery::mock( SupplementService::class ), Mockery::mock( LigneSejourRepository::class ),
            $this->garde(),
        );
        $request = $this->request( 'locagest_gardien' );
        $request->shouldReceive( 'get_json_params' )->andReturn( [ 'heure_depart_reel' => '10:00', 'statut' => 'ANNULE' ] );

        $this->assertSame( 200, $controller->patch_horaires( $request )->get_status() );
    }

    public function test_resp_location_a_acces(): void {
        $sejour_repo = Mockery::mock( SejourRepository::class );
        $sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'NON_CONFIRME' ] );
        $facture_service = Mockery::mock( FactureService::class );
        $facture_service->shouldReceive( 'lignes' )->once()->with( 1 )->andReturn( [] );
        $controller = new SejourController(
            $sejour_repo, Mockery::mock( SejourService::class ), $facture_service, Mockery::mock( PaiementService::class ),
            Mockery::mock( SupplementService::class ), Mockery::mock( LigneSejourRepository::class ),
            $this->garde(),
        );

        $this->assertSame( 200, $controller->get_lignes( $this->request( 'locagest_resp_location' ) )->get_status() );
    }

    public function test_la_recherche_est_reservee_au_responsable_et_au_tresorier(): void {
        foreach ( [ 'locagest_gardien' => null, 'locagest_resp_location' => 'dupont' ] as $role => $attendue ) {
            $sejour_repo = Mockery::mock( SejourRepository::class );
            $sejour_repo->shouldReceive( 'find_paginated' )->once()
                ->with( null, 0, 20, false, 'DESC', $attendue, null, $role === 'locagest_gardien' )->andReturn( [ 'items' => [] ] );
            $sejour_service = Mockery::mock( SejourService::class );
            $sejour_service->shouldReceive( 'enrich_list_with_categories' )->andReturnArg( 0 );
            $controller = new SejourController(
                $sejour_repo, $sejour_service, Mockery::mock( FactureService::class ), Mockery::mock( PaiementService::class ),
                Mockery::mock( SupplementService::class ), Mockery::mock( LigneSejourRepository::class ),
            $this->garde(),
            );
            $request = Mockery::mock( \WP_REST_Request::class );
            $request->shouldReceive( 'get_param' )->andReturnUsing( fn( $cle ) => [ '_jwt_user_roles' => [ $role ], 'q' => 'dupont' ][ $cle ] ?? null );

            $this->assertSame( 200, $controller->list( $request )->get_status() );
        }
    }

    public function test_un_sejour_annule_est_inaccessible_au_gardien(): void {
        $sejour_repo = Mockery::mock( SejourRepository::class );
        $sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'ANNULE' ] );
        $facture_service = Mockery::mock( FactureService::class );
        $facture_service->shouldNotReceive( 'get_by_sejour' );
        $sejour_service = Mockery::mock( SejourService::class );
        $sejour_service->shouldNotReceive( 'get_detail' );
        $controller = new SejourController(
            $sejour_repo, $sejour_service, $facture_service, Mockery::mock( PaiementService::class ),
            Mockery::mock( SupplementService::class ), Mockery::mock( LigneSejourRepository::class ),
            $this->garde(),
        );

        $this->assertSame( 403, $controller->get( $this->request( 'locagest_gardien' ) )->get_status() );
        $this->assertSame( 403, $controller->get_facture( $this->request( 'locagest_gardien' ) )->get_status() );
    }

    public function test_seul_le_tresorier_confirme_un_virement(): void {
        $sejour_repo = Mockery::mock( SejourRepository::class );
        $sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $facture_service = Mockery::mock( FactureService::class );
        $facture_service->shouldNotReceive( 'regler' );
        $controller = new SejourController(
            $sejour_repo, Mockery::mock( SejourService::class ), $facture_service, Mockery::mock( PaiementService::class ),
            Mockery::mock( SupplementService::class ), Mockery::mock( LigneSejourRepository::class ),
            $this->garde(),
        );
        $request = $this->request( 'locagest_gardien' );
        $request->shouldReceive( 'get_param' )->with( 'mode' )->andReturn( 'VIREMENT' );

        $this->assertSame( 403, $controller->regler_facture( $request )->get_status() );
        $this->assertSame( 403, $controller->add_paiement( $request )->get_status() );
    }

    public function test_un_motif_non_textuel_donne_400(): void {
        $sejour_repo = Mockery::mock( SejourRepository::class );
        $sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $facture_service = Mockery::mock( FactureService::class );
        $facture_service->shouldNotReceive( 'generer' );
        $controller = new SejourController(
            $sejour_repo, Mockery::mock( SejourService::class ), $facture_service, Mockery::mock( PaiementService::class ),
            Mockery::mock( SupplementService::class ), Mockery::mock( LigneSejourRepository::class ),
            $this->garde(),
        );
        $request = $this->request( 'locagest_tresorier' );
        $request->shouldReceive( 'get_json_params' )->andReturn( [ 'motif' => [ 'x' ] ] );

        $this->assertSame( 400, $controller->generer_facture( $request )->get_status() );
    }
}
