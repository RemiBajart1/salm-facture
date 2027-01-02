<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Db;

use Brain\Monkey\Functions;
use Locagest\Db\Migration224;
use Locagest\Tests\Unit\LocagestUnitTestCase;

class Migration224Test extends LocagestUnitTestCase {

    /** Base simulée : échec de l'ALTER ou de l'ajout d'item au choix. */
    private function base( bool $alter = true, bool $ajout = true ): object {
        return $GLOBALS['wpdb'] = new class( $alter, $ajout ) {
            public string $prefix = 'wp_';
            public array $requetes = [];
            public string $last_error = '';
            public bool $lecture_en_echec = false;
            public function __construct( private bool $alter, private bool $ajout ) {}
            public function get_row( string $sql ): mixed {
                if ( str_starts_with( $sql, 'SHOW' ) ) return (object) [ 'Type' => "enum('POUBELLES')" ];
                if ( $this->lecture_en_echec ) {
                    $this->last_error = 'Lock wait timeout exceeded';
                    return null;
                }
                return [ 'id' => 1, 'checklist_id' => 1, 'ordre' => 1 ];
            }
            public function prepare( string $sql ): string { return $sql; }
            public function query( string $sql ): int|bool {
                $this->requetes[] = strtok( $sql, ' ' );
                return str_starts_with( $sql, 'ALTER' ) ? $this->alter : 1;
            }
            public function update(): int { return 1; }
            public function insert(): int|bool { return $this->ajout ? 1 : false; }
        };
    }

    protected function setUp(): void {
        parent::setUp();
        defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    public function test_une_conversion_reussie_est_validee_et_temoignee(): void {
        $base = $this->base();
        Functions\when( 'get_option' )->justReturn( false );
        Functions\expect( 'update_option' )->once();

        $this->assertTrue( Migration224::run() );
        $this->assertContains( 'COMMIT', $base->requetes );
    }

    public function test_un_ajout_en_echec_annule_tout(): void {
        $base = $this->base( ajout: false );
        Functions\when( 'get_option' )->justReturn( false );
        Functions\expect( 'update_option' )->never();

        $this->assertFalse( Migration224::run() );
        $this->assertContains( 'ROLLBACK', $base->requetes );
    }

    public function test_un_type_non_cree_n_entraine_aucune_conversion(): void {
        $base = $this->base( alter: false );
        Functions\when( 'get_option' )->justReturn( false );

        $this->assertFalse( Migration224::run() );
        $this->assertNotContains( 'START', $base->requetes );
    }

    public function test_une_lecture_en_echec_est_rejouee(): void {
        $base = $this->base();
        $base->lecture_en_echec = true;
        Functions\when( 'get_option' )->justReturn( false );
        Functions\expect( 'update_option' )->never();

        $this->assertFalse( Migration224::run() );
        $this->assertContains( 'ROLLBACK', $base->requetes );
    }
}
