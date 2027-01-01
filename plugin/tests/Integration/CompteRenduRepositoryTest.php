<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Repository\CompteRenduRepository;

/** Le contrôle de version repose sur la base : il se vérifie contre elle. */
class CompteRenduRepositoryTest extends LocagestIntegrationTestCase {

    public function test_seule_la_version_a_jour_peut_ecrire(): void {
        self::$wpdb->query( 'TRUNCATE TABLE ' . self::$wpdb->prefix . 'locagest_compte_rendu' );
        $repo = new CompteRenduRepository();

        $this->assertSame( 1, $repo->save( 1, 'A', 7, null ) );
        $this->assertNull( $repo->save( 1, 'B', 8, null ), 'création concurrente' );
        $this->assertSame( 2, $repo->save( 1, 'C', 7, 1 ) );
        $this->assertNull( $repo->save( 1, 'D', 8, 1 ), 'version périmée' );
        $this->assertSame( 'C', $repo->find( 1 )['commentaire'] );
    }
}
