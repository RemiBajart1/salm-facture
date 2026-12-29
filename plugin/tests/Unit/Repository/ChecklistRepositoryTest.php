<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Repository;

use Locagest\Repository\ChecklistRepository;
use Locagest\Tests\Unit\LocagestUnitTestCase;

class ChecklistRepositoryTest extends LocagestUnitTestCase {

    public function test_une_suppression_en_echec_est_annulee(): void {
        global $wpdb;
        $avant = $wpdb;
        $wpdb  = new class {
            public string $prefix = 'wp_';
            public array $requetes = [];
            public function query( $sql ) { $this->requetes[] = $sql; return 1; }
            public function delete( $table, $where ) { return str_ends_with( $table, 'item' ) ? false : 1; }
        };

        try {
            ( new ChecklistRepository() )->delete_item( 5 );
            $this->fail( 'Une exception était attendue.' );
        } catch ( \RuntimeException $e ) {
            $this->assertSame( [ 'START TRANSACTION', 'ROLLBACK' ], $wpdb->requetes );
        } finally {
            $wpdb = $avant;
        }
    }
}
