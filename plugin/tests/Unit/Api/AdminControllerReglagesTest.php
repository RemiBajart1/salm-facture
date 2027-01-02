<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Api;

use Brain\Monkey\Functions;
use Locagest\Api\AdminController;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\TarifPersonneRepository;
use Locagest\Service\ConfigItemService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class AdminControllerReglagesTest extends LocagestUnitTestCase {

    private function modifier( string $cle, string $valeur, int $ecritures, string $role = 'locagest_tresorier' ): int {
        Functions\stubs( [ 'sanitize_key', 'wp_check_invalid_utf8', 'is_email' ] );
        $config = Mockery::mock( ConfigSiteRepository::class );
        $config->shouldReceive( 'patch' )->times( $ecritures );
        $config->shouldReceive( 'list_all' )->andReturn( [] );

        $request = Mockery::mock( \WP_REST_Request::class );
        $request->shouldReceive( 'get_json_params' )->andReturn( [ 'entries' => [ [ 'cle' => $cle, 'valeur' => $valeur ] ] ] );

        $request->shouldReceive( 'get_param' )->with( '_jwt_user_roles' )->andReturn( [ $role ] );

        $controller = new AdminController(
            Mockery::mock( TarifPersonneRepository::class ),
            $config,
            Mockery::mock( LigneSejourRepository::class ),
            Mockery::mock( ConfigItemService::class ),
        );
        return $controller->patch_config( $request )->get_status();
    }

    public function test_un_reglage_numerique_refuse_le_negatif_et_le_texte(): void {
        $this->assertSame( 400, $this->modifier( 'taxe_adulte_nuit', '-0.88', 0 ) );
        $this->assertSame( 400, $this->modifier( 'energie_prix_nuit', 'abc', 0 ) );
        $this->assertSame( 400, $this->modifier( 'energie_prix_nuit', '1e5', 0 ) );
        $this->assertSame( 400, $this->modifier( 'energie_nb_nuits', '1.5', 0 ) );
    }

    /** Vide, un réglage numérique serait compté pour 0 dans les factures. */
    public function test_un_reglage_numerique_vide_est_refuse(): void {
        $this->assertSame( 400, $this->modifier( 'taxe_adulte_nuit', '', 0 ) );
        $this->assertSame( 400, $this->modifier( 'energie_nb_nuits', '', 0 ) );
    }

    public function test_un_reglage_numerique_valide_est_enregistre(): void {
        $this->assertSame( 200, $this->modifier( 'taxe_adulte_nuit', '0.88', 1 ) );
    }

    public function test_le_resp_location_ne_modifie_que_les_textes_du_bon(): void {
        $this->assertSame( 200, $this->modifier( 'bon_pied', 'Merci', 1, 'locagest_resp_location' ) );
        $this->assertSame( 403, $this->modifier( 'iban', 'FR76', 0, 'locagest_resp_location' ) );
    }
}
