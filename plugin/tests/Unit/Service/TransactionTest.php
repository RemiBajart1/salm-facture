<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Transaction;

class TransactionTest extends LocagestUnitTestCase {

    private object $db;

    protected function setUp(): void {
        parent::setUp();
        $this->db = new class {
            public array $requetes = [];
            public function query( string $sql ): int { $this->requetes[] = $sql; return 0; }
        };
        $GLOBALS['wpdb'] = $this->db;
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    public function test_valide_les_ecritures_reussies(): void {
        $this->assertSame( 'ok', ( new Transaction() )->executer( fn() => 'ok' ) );
        $this->assertSame( [ 'START TRANSACTION', 'COMMIT' ], $this->db->requetes );
    }

    public function test_annule_tout_si_une_ecriture_echoue(): void {
        try {
            ( new Transaction() )->executer( fn() => Transaction::verifier( false ) );
            $this->fail( 'Exception attendue' );
        } catch ( \RuntimeException ) {
            $this->assertSame( [ 'START TRANSACTION', 'ROLLBACK' ], $this->db->requetes );
        }
    }
}
