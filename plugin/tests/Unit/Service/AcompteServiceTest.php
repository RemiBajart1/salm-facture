<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\PaiementRepository;
use Locagest\Service\AcompteService;
use Locagest\Service\BonReservationService;
use Locagest\Service\FactureService;
use Locagest\Service\FileService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Mockery;

class AcompteServiceTest extends LocagestUnitTestCase {

    private PaiementRepository $repo;
    private FactureService $factures;
    private FileService $files;
    private AcompteService $service;
    private array $paiements = [];

    protected function setUp(): void {
        parent::setUp();
        \Brain\Monkey\Functions\when( 'current_time' )->justReturn( '2026-07-15' );
        $this->repo = Mockery::mock( PaiementRepository::class );
        $this->repo->shouldReceive( 'find_by_sejour' )->andReturnUsing( fn() => $this->paiements );
        $this->factures = Mockery::mock( FactureService::class );
        $this->factures->shouldReceive( 'est_facture' )->andReturn( false )->byDefault();
        $this->factures->shouldReceive( 'acompte_en_vigueur' )->andReturn( null )->byDefault();
        $this->factures->shouldReceive( 'etablir_acompte' )->andReturn( [ [ 'numero' => 'FAC-2026-001' ], '%PDF' ] )->byDefault();
        $this->factures->shouldReceive( 'annuler_acompte' )->andReturn( [ null, '' ] )->byDefault();
        $this->factures->shouldReceive( 'envoyer_document' )->andReturn( [ 'email_envoye' => true ] );
        $this->factures->shouldReceive( 'avant_facturation' )->andReturnUsing( function ( $id, $ecritures ) {
            $ecrits = [];
            return $ecritures( $ecrits );
        } )->byDefault();
        $bons = Mockery::mock( BonReservationService::class );
        $bons->shouldReceive( 'lister' )->andReturn( [ 'acompte' => 720.0 ] );
        $this->files = Mockery::mock( FileService::class );
        $this->service = new AcompteService( $this->repo, $this->factures, $bons, $this->files );
    }

    private function saisie( array $data = [] ): array {
        return $data + [ 'montant' => '720,50', 'mode' => 'CHEQUE', 'date_paiement' => '2026-07-01', 'reference' => ' 123 ' ];
    }

    private function acompte( string $mode = 'CHEQUE', string $photos = '' ): array {
        return [ 'id' => 4, 'type' => 'ACOMPTE', 'mode' => $mode, 'montant' => '500.00', 'photo_cheque_path' => $photos ];
    }

    public function test_enregistre_un_paiement_de_type_acompte(): void {
        $this->repo->shouldReceive( 'create' )->once()->withArgs( fn( $d ) =>
            $d['type'] === 'ACOMPTE' && $d['montant'] === 720.5 && $d['reference'] === '123' )->andReturn( 5 );

        $this->assertSame( 720.0, $this->service->enregistrer( 1, $this->saisie(), [], false )['montant_propose'] );
    }

    public function test_une_correction_remplace_la_saisie_et_garde_la_photo(): void {
        $this->paiements = [ $this->acompte( 'CHEQUE', '["a.jpg"]' ) ];
        $this->repo->shouldReceive( 'delete' )->once()->with( 4 );
        $this->repo->shouldReceive( 'create' )->once()->andReturn( 5 );
        $this->repo->shouldReceive( 'update' )->once()->with( 5, [ 'photo_cheque_path' => '["a.jpg"]' ] );
        $this->files->shouldNotReceive( 'supprimer' );

        $this->service->enregistrer( 1, $this->saisie(), [], true );
    }

    public function test_le_resp_location_ne_corrige_pas_une_facture_d_acompte(): void {
        $this->paiements = [ $this->acompte() ];
        $this->repo->shouldNotReceive( 'create' );
        $this->factures->shouldNotReceive( 'etablir_acompte' );

        $this->expectException( ForbiddenException::class );
        $this->service->enregistrer( 1, $this->saisie(), [], false );
    }

    public function test_le_resp_location_ne_confirme_pas_un_virement(): void {
        $this->expectException( ForbiddenException::class );
        $this->service->enregistrer( 1, $this->saisie( [ 'mode' => 'VIREMENT' ] ), [], false );
    }

    public function test_le_resp_location_ne_supprime_pas_un_acompte(): void {
        $this->paiements = [ $this->acompte() ];
        $this->repo->shouldNotReceive( 'delete' );

        $this->expectException( ForbiddenException::class );
        $this->service->supprimer( 1, false );
    }

    public function test_la_suppression_efface_la_photo(): void {
        $this->paiements = [ $this->acompte( 'CHEQUE', '["a.jpg"]' ) ];
        $this->repo->shouldReceive( 'delete' )->once()->with( 4 );
        $this->factures->shouldReceive( 'annuler_acompte' )->once()->andReturn( [ null, '' ] );
        $this->files->shouldReceive( 'supprimer' )->once()->with( 'a.jpg' );

        $this->service->supprimer( 1, true );
    }

    public function test_plus_de_saisie_une_fois_la_facture_etablie(): void {
        $this->factures->shouldReceive( 'avant_facturation' )->andThrow( new ConflictException( 'facture' ) );
        $this->repo->shouldNotReceive( 'create' );

        $this->expectException( ConflictException::class );
        $this->service->enregistrer( 1, $this->saisie(), [], true );
    }

    /** @dataProvider saisies_refusees */
    public function test_saisie_refusee( array $saisie ): void {
        $this->expectException( InvalidInputException::class );
        $this->service->enregistrer( 1, $this->saisie( $saisie ), [], true );
    }

    public static function saisies_refusees(): array {
        return [
            'montant nul'     => [ [ 'montant' => '0' ] ],
            'montant illisible' => [ [ 'montant' => 'abc' ] ],
            'espèces'         => [ [ 'mode' => 'ESPECES' ] ],
            'date absente'    => [ [ 'date_paiement' => '' ] ],
            'date impossible' => [ [ 'date_paiement' => '2026-02-30' ] ],
            'date future'     => [ [ 'date_paiement' => '2026-07-16' ] ],
        ];
    }
}
