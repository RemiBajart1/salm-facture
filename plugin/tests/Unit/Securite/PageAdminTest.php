<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Brain\Monkey\Functions;
use Locagest\Plugin;
use Locagest\Tests\Unit\LocagestUnitTestCase;

class PageAdminTest extends LocagestUnitTestCase {

    private function plugin(): Plugin {
        return ( new \ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
    }

    private function connecter( array $roles ): void {
        Functions\when( 'wp_get_current_user' )->justReturn( new \WP_User( 1, $roles ) );
        Functions\when( 'esc_html' )->returnArg();
    }

    public function test_un_compte_avec_un_role_locagest_obtient_l_application(): void {
        $this->connecter( [ 'locagest_gardien' ] );

        $this->expectOutputString( '<div id="locagest-root"></div>' );
        $this->plugin()->render_admin_page();
    }

    public function test_un_compte_sans_role_locagest_voit_un_message_d_erreur(): void {
        $this->connecter( [ 'administrator' ] );

        ob_start();
        $this->plugin()->render_admin_page();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString( "n'a pas les droits nécessaires", $html );
        $this->assertStringNotContainsString( 'id="locagest-root"', $html );
    }

    public function test_l_application_n_est_pas_chargee_sans_role_locagest(): void {
        $this->connecter( [ 'subscriber' ] );
        Functions\expect( 'wp_enqueue_script' )->never();
        Functions\expect( 'wp_localize_script' )->never();

        $this->plugin()->enqueue_frontend( 'toplevel_page_locagest' );
    }

    public function test_le_calendrier_public_ne_porte_ni_jeton_ni_donnee_personnelle(): void {
        Functions\when( 'rest_url' )->justReturn( 'https://exemple.test/wp-json/locagest/v1' );
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'plugin_dir_path' )->justReturn( '/absent/' );
        Functions\when( 'plugin_dir_url' )->justReturn( 'https://exemple.test/' );
        Functions\expect( 'wp_get_current_user' )->never();
        Functions\expect( 'wp_localize_script' )->never();

        $this->assertSame(
            '<div class="locagest-public" data-api="https://exemple.test/wp-json/locagest/v1"></div>',
            $this->plugin()->render_shortcode_disponibilites()
        );
    }

    public function test_les_styles_des_fragments_importes_sont_charges(): void {
        $manifest = [
            'index.html' => [ 'css' => [ 'app.css' ], 'imports' => [ '_commun.js' ] ],
            '_commun.js' => [ 'css' => [ 'commun.css' ], 'imports' => [ '_commun.js' ] ],
        ];
        $styles = new \ReflectionMethod( Plugin::class, 'styles' );

        $this->assertSame( [ 'commun.css', 'app.css' ], $styles->invokeArgs( null, [ $manifest, 'index.html' ] ) );
    }

    private function barre(): object {
        Functions\when( 'admin_url' )->returnArg();
        Functions\when( 'sanitize_key' )->returnArg();
        return new \WP_Admin_Bar();
    }

    public function test_la_barre_d_administration_mene_a_locagest(): void {
        $this->connecter( [ 'locagest_gardien' ] );
        $barre = $this->barre();

        $this->plugin()->ajouter_lien_barre_admin( $barre );

        $this->assertSame( 'admin.php?page=locagest', $barre->noeuds[0]['href'] );
    }

    public function test_la_barre_du_site_mene_aussi_a_locagest(): void {
        $this->connecter( [ 'locagest_tresorier' ] );
        $barre = $this->barre();
        Functions\when( 'is_admin' )->justReturn( false );

        $this->plugin()->ajouter_lien_barre_admin( $barre );

        $this->assertSame( 'admin.php?page=locagest', $barre->noeuds[0]['href'] );
    }

    public function test_pas_de_lien_dans_la_barre_sans_role_locagest(): void {
        $this->connecter( [ 'subscriber' ] );
        $barre = $this->barre();

        $this->plugin()->ajouter_lien_barre_admin( $barre );

        $this->assertSame( [], $barre->noeuds );
    }

    public function test_le_menu_deroulant_ne_propose_que_les_pages_des_roles_du_compte(): void {
        $this->connecter( [ 'locagest_tresorier', 'locagest_gardien' ] );
        $barre = $this->barre();

        $this->plugin()->ajouter_lien_barre_admin( $barre );

        $liens = array_column( $barre->noeuds, 'href' );
        $this->assertContains( 'admin.php?page=locagest#/tableau-de-bord', $liens );
        $this->assertContains( 'admin.php?page=locagest#/gardien', $liens );
        $this->assertStringNotContainsString( '/nouveau-sejour', implode( ' ', $liens ) );
        $this->assertStringNotContainsString( 'onglet=checklist', implode( ' ', $liens ) );
    }

    public function test_le_gardien_seul_n_a_pas_de_menu_deroulant(): void {
        $this->connecter( [ 'locagest_gardien' ] );
        $barre = $this->barre();

        $this->plugin()->ajouter_lien_barre_admin( $barre );

        $this->assertCount( 1, $barre->noeuds );
    }

    private function preparer_shortcode( bool $connecte, array $roles ): void {
        $this->connecter( $roles );
        Functions\when( 'is_user_logged_in' )->justReturn( $connecte );
        Functions\when( 'get_permalink' )->justReturn( 'https://exemple.test/gardiens' );
        Functions\when( 'wp_login_url' )->justReturn( 'https://exemple.test/wp-login.php' );
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'is_singular' )->justReturn( true );
    }

    public function test_le_shortcode_propose_la_connexion_a_un_visiteur(): void {
        $this->preparer_shortcode( false, [] );
        Functions\expect( 'wp_localize_script' )->never();

        $html = $this->plugin()->render_shortcode_gardien();

        $this->assertStringContainsString( 'wp-login.php', $html );
        $this->assertStringNotContainsString( 'id="locagest-root"', $html );
    }

    public function test_le_shortcode_est_refuse_sans_le_role_gardien(): void {
        $this->preparer_shortcode( true, [ 'locagest_tresorier' ] );
        Functions\expect( 'wp_localize_script' )->never();

        $this->assertStringContainsString( 'réservée aux gardiens', $this->plugin()->render_shortcode_gardien() );
    }

    public function test_le_shortcode_charge_la_seule_vue_gardien(): void {
        $this->preparer_shortcode( true, [ 'locagest_tresorier', 'locagest_gardien' ] );
        $config = null;
        Functions\when( 'plugin_dir_path' )->justReturn( '/inexistant/' );
        Functions\when( 'plugin_dir_url' )->justReturn( 'https://exemple.test/plugin/' );
        Functions\when( 'rest_url' )->returnArg();
        Functions\when( 'home_url' )->justReturn( 'https://exemple.test' );
        Functions\when( 'wp_localize_script' )->alias( static function ( string $h, string $n, array $c ) use ( &$config ): void {
            $config = $c;
        } );

        $this->assertSame( '<div id="locagest-root"></div>', $this->plugin()->render_shortcode_gardien() );
        $this->assertSame( [ 'locagest_gardien' ], $config['roles'] );
        $this->assertTrue( $config['embarque'] );
    }

    public function test_la_balise_est_en_module_avec_un_theme_sans_html5(): void {
        $tag = '<script id="x-js-extra" type="text/javascript">var a;</script>'
            . '<script type="text/javascript" src="app.js" id="x-js"></script>';

        $this->assertSame(
            '<script id="x-js-extra" type="text/javascript">var a;</script>'
            . '<script type="module" src="app.js" id="x-js"></script>',
            Plugin::en_module( $tag ),
        );
    }

    public function test_la_page_du_shortcode_n_est_pas_mise_en_cache(): void {
        Functions\when( 'get_post' )->justReturn( (object) [ 'post_content' => '[locagest_gardien]' ] );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'has_shortcode' )->alias( static fn( string $contenu, string $code ): bool => str_contains( $contenu, "[$code]" ) );
        Functions\expect( 'nocache_headers' )->once();

        $this->plugin()->interdire_cache_page_gardien();

        $this->addToAssertionCount( 1 );
    }
}
