<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\PaiementCbRepository;
use Locagest\Repository\PaiementRepository;
use Locagest\Service\BonReservationService;
use Locagest\Service\EmailService;
use Locagest\Service\LienPaiement;
use Locagest\Service\FactureService;
use Locagest\Service\HelloAssoClient;
use Locagest\Service\PaiementCbService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\LocagestException;
use Mockery;

class PaiementCbServiceTest extends LocagestUnitTestCase {

    private function checkout( int $id, string $cree ): array {
        return [ 'id' => $id, 'checkout_id' => $id, 'etat' => 'EN_ATTENTE', 'objet' => 'SOLDE', 'created_at' => $cree ];
    }

    private function service( array $checkouts, HelloAssoClient $client ): PaiementCbService {
        $repo = Mockery::mock( PaiementCbRepository::class );
        $repo->shouldReceive( 'checkouts' )->andReturn( $checkouts );
        $paiements = Mockery::mock( PaiementRepository::class );
        $paiements->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        return new PaiementCbService(
            $repo,
            $paiements,
            Mockery::mock( FactureService::class ),
            Mockery::mock( SejourService::class ),
            Mockery::mock( BonReservationService::class ),
            $client,
            Mockery::mock( LienPaiement::class ),
            Mockery::mock( EmailService::class ),
        );
    }

    public function test_un_checkout_en_erreur_n_empeche_pas_de_lire_les_suivants(): void {
        $client = Mockery::mock( HelloAssoClient::class );
        $client->shouldReceive( 'lire_checkout' )->once()->with( 1 )->andThrow( new LocagestException( 'HelloAsso', 502 ) );
        $client->shouldReceive( 'lire_checkout' )->once()->with( 2 )->andReturn( [] );

        $this->expectException( LocagestException::class );
        $this->service( [ $this->checkout( 1, gmdate( 'Y-m-d H:i:s' ) ), $this->checkout( 2, gmdate( 'Y-m-d H:i:s' ) ) ], $client )->verifier( 3 );
    }

    /** Une notification perdue doit pouvoir être rattrapée bien après. */
    public function test_seule_la_page_publique_ignore_les_anciens_checkouts(): void {
        $client = Mockery::mock( HelloAssoClient::class );
        $client->shouldReceive( 'lire_checkout' )->once()->andReturn( [] );
        $service = $this->service( [ $this->checkout( 1, '2020-01-01 00:00:00' ) ], $client );

        $this->assertSame( 0, $service->verifier( 3, recents: true ) );
        $this->assertSame( 0, $service->verifier( 3 ) );
    }
}
