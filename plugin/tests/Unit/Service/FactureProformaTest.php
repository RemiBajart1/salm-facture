<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Repository\PaiementRepository;
use Locagest\Service\EmailService;
use Locagest\Service\FactureCalculService;
use Locagest\Service\FactureService;
use Locagest\Service\FileService;
use Locagest\Service\PdfService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Transaction;
use Mockery;

/** Proforma : réglée, elle devient une facture définitive ; avant, elle reste annulable. */
class FactureProformaTest extends LocagestUnitTestCase {

    private FactureService     $service;
    private FactureRepository  $facture_repo;
    private PaiementRepository $paiement_repo;
    private FileService        $file_service;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2027-03-07' );

        $this->facture_repo  = Mockery::mock( FactureRepository::class );
        $this->facture_repo->shouldReceive( 'verrouiller_sejour' );
        $this->paiement_repo = Mockery::mock( PaiementRepository::class );
        $this->file_service  = Mockery::mock( FileService::class );
        $ligne_repo          = Mockery::mock( LigneSejourRepository::class );
        $ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $config_repo         = Mockery::mock( ConfigSiteRepository::class );
        $config_repo->shouldReceive( 'get_all' )->andReturn( [] );
        $locataire_repo      = Mockery::mock( LocataireRepository::class );
        $locataire_repo->shouldReceive( 'find_by_id' )->andReturn( [] );
        $sejour_service      = Mockery::mock( SejourService::class );
        $sejour_service->shouldReceive( 'get_detail' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE', 'locataire_id' => 5, 'nb_nuits' => 0 ] );
        $pdf                 = Mockery::mock( PdfService::class );
        $pdf->shouldReceive( 'generer' )->andReturn( '%PDF' );
        $transaction         = Mockery::mock( Transaction::class );
        $transaction->shouldReceive( 'executer' )->andReturnUsing( fn( $ecritures ) => $ecritures() );

        $this->service = new FactureService(
            $this->facture_repo, $ligne_repo, $this->paiement_repo, $config_repo, $locataire_repo,
            Mockery::mock( FactureCalculService::class ), $pdf, $this->file_service,
            Mockery::mock( EmailService::class ), $sejour_service, $transaction,
        );
    }

    private function facture_en_cours( string $statut ): void {
        $facture = [ 'id' => 10, 'sejour_id' => 1, 'numero' => 'PF-2027-1-1', 'statut' => $statut, 'montant_total' => '720.00', 'locataire_email_snapshot' => '', 'pdf_path' => 'locagest/factures/pf.pdf' ];
        $this->facture_repo->shouldReceive( 'find_by_sejour' )->andReturn( $facture );
        $this->facture_repo->shouldReceive( 'find_active_by_sejour' )->andReturn( $facture );
        $this->facture_repo->shouldReceive( 'next_numero_dans_transaction' )->andReturn( 'FAC-2027-001' );
    }

    public function test_un_cheque_sans_photo_est_refuse(): void {
        $this->facture_en_cours( 'PROFORMA' );
        $this->paiement_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->paiement_repo->shouldNotReceive( 'create' );

        $this->expectException( InvalidInputException::class );
        $this->service->regler( 1, [ 'mode' => 'CHEQUE' ] );
    }

    public function test_le_reglement_encaisse_le_solde_et_emet_la_facture_payee(): void {
        $this->facture_en_cours( 'PROFORMA' );
        $this->paiement_repo->shouldReceive( 'find_by_sejour' )->andReturn( [ [ 'montant' => '200.00' ] ] );
        $this->paiement_repo->shouldReceive( 'create' )->once()
            ->with( Mockery::on( fn( $p ) => $p['montant'] === 520.0 && $p['mode'] === 'CHEQUE' ) )->andReturn( 7 );
        $this->file_service->shouldReceive( 'save_cheque' )->once()->andReturn( 'locagest/cheques/c.jpg' );
        $this->paiement_repo->shouldReceive( 'update' )->once();
        $this->facture_repo->shouldReceive( 'create' )->once()
            ->with( Mockery::on( fn( $f ) => $f['numero'] === 'FAC-2027-001' && $f['statut'] === 'PAYEE'
                && $f['montant_total'] === '720.00' && ! isset( $f['id'] ) ) )
            ->andReturn( 11 );
        $this->file_service->shouldReceive( 'save_pdf' )->andReturn( 'locagest/factures/f.pdf' );
        $this->facture_repo->shouldReceive( 'update' )->once()->with( 11, [ 'pdf_path' => 'locagest/factures/f.pdf' ] );
        $this->facture_repo->shouldReceive( 'supprimer_proforma' )->once()->with( 10 );
        $this->file_service->shouldReceive( 'supprimer' )->once()->with( 'locagest/factures/pf.pdf' );

        $facture = $this->service->regler( 1, [ 'mode' => 'CHEQUE' ], [ [ 'content' => 'x', 'mime' => 'image/jpeg' ] ] );

        $this->assertSame( 'PAYEE', $facture['statut'] );
        $this->assertSame( 'FAC-2027-001', $facture['numero'] );
    }

    public function test_un_reglement_en_echec_ne_laisse_aucun_fichier(): void {
        $this->facture_en_cours( 'PROFORMA' );
        $this->paiement_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->paiement_repo->shouldReceive( 'create' )->andReturn( 7 );
        $this->paiement_repo->shouldReceive( 'update' );
        $this->file_service->shouldReceive( 'save_cheque' )->andReturn( 'locagest/cheques/c.jpg' );
        $this->facture_repo->shouldReceive( 'create' )->andReturn( 11 );
        $this->file_service->shouldReceive( 'save_pdf' )->andReturn( 'locagest/factures/f.pdf' );
        $this->facture_repo->shouldReceive( 'update' )->andThrow( new \RuntimeException( 'Écriture en base en échec.' ) );
        $this->file_service->shouldReceive( 'supprimer' )->once()->with( 'locagest/cheques/c.jpg' );
        $this->file_service->shouldReceive( 'supprimer' )->once()->with( 'locagest/factures/f.pdf' );
        $this->file_service->shouldNotReceive( 'supprimer' )->with( 'locagest/factures/pf.pdf' );

        $this->expectException( \RuntimeException::class );
        $this->service->regler( 1, [ 'mode' => 'CHEQUE' ], [ [ 'content' => 'x', 'mime' => 'image/jpeg' ] ] );
    }

    public function test_la_lecture_de_la_facture_ne_donne_pas_le_chemin_des_photos(): void {
        $this->facture_en_cours( 'PAYEE' );
        $this->paiement_repo->shouldReceive( 'find_by_sejour' )->andReturn( [ [ 'id' => '3', 'photo_cheque_path' => '["x"]' ] ] );
        $this->file_service->shouldReceive( 'url_temporaire' )->andReturn( '/pdf' );

        $this->assertSame( [ [ 'id' => '3' ] ], $this->service->get_by_sejour( 1 )['paiements'] );
    }

    public function test_sans_proforma_rien_n_est_regle(): void {
        $this->facture_en_cours( 'PAYEE' );
        $this->paiement_repo->shouldNotReceive( 'create' );

        $this->expectException( ConflictException::class );
        $this->service->regler( 1, [ 'mode' => 'ESPECES' ] );
    }

    public function test_une_proforma_en_cours_bloque_une_nouvelle_generation(): void {
        $this->facture_en_cours( 'PROFORMA' );

        $this->expectException( ImmuabiliteFactureException::class );
        $this->service->generer( 1 );
    }

    public function test_le_gardien_annule_une_proforma(): void {
        $this->facture_en_cours( 'PROFORMA' );
        $this->facture_repo->shouldReceive( 'update' )->once()->with( 10, [ 'statut' => 'INVALIDE' ] );

        $this->assertSame( 'PF-2027-1-1', $this->service->invalider( 1, true )['ancien_numero'] );
    }

    public function test_le_gardien_n_annule_pas_une_facture_definitive(): void {
        $this->facture_en_cours( 'PAYEE' );
        $this->facture_repo->shouldNotReceive( 'update' );

        $this->expectException( ImmuabiliteFactureException::class );
        $this->service->invalider( 1, true );
    }

    public function test_une_annulation_refusee_conserve_la_proforma(): void {
        $this->facture_en_cours( 'PROFORMA' );
        $this->facture_repo->shouldNotReceive( 'update' );

        $this->expectException( InvalidInputException::class );
        // Le séjour simulé n'a aucune nuit : la base forfaitaire est refusée.
        $this->service->annuler( 1, 'BASE', false, false );
    }
}
