<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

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
use Locagest\Utils\Exceptions\InvalidInputException;
use Mockery;

class FactureServiceAnnulationTest extends LocagestUnitTestCase {

    private array $creee = [];
    private ?string $statut_final = null;

    protected function setUp(): void {
        parent::setUp();
        \Brain\Monkey\Functions\when( 'current_time' )->justReturn( '2026-07-15' );
    }

    private function service( array $sejour = [], array $paiements = [] ): FactureService {
        $facture_repo = Mockery::mock( FactureRepository::class );
        $facture_repo->shouldReceive( 'verrouiller_sejour' );
        $facture_repo->shouldReceive( 'find_active_by_sejour' )->andReturn( null );
        $facture_repo->shouldReceive( 'find_documents' )->andReturnUsing( fn() => $this->creee ? [ $this->creee ] : [] );
        $facture_repo->shouldReceive( 'find_by_id' )->andReturn( null );
        $facture_repo->shouldReceive( 'next_numero_dans_transaction' )->andReturn( 'FAC-2026-001' );
        $facture_repo->shouldReceive( 'create' )->andReturnUsing( function ( $data ) {
            $this->creee = $data + [ 'id' => 9 ];
            return 9;
        } );
        $facture_repo->shouldReceive( 'update' )->andReturnUsing( function ( $id, $data ) {
            $this->statut_final = $data['statut'] ?? $this->statut_final;
        } );
        $ligne_repo = Mockery::mock( LigneSejourRepository::class );
        $ligne_repo->shouldReceive( 'delete_calculated_lines', 'create' );
        $ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $paiement_repo = Mockery::mock( PaiementRepository::class );
        $paiement_repo->shouldReceive( 'find_by_sejour' )->andReturn( $paiements );
        $config = Mockery::mock( ConfigSiteRepository::class );
        $config->shouldReceive( 'get_all' )->andReturn( [] );
        $sejour_service = Mockery::mock( SejourService::class );
        $sejour_service->shouldReceive( 'get_detail' )->andReturn( $sejour + [
            'id' => 1, 'statut' => 'PLANIFIE', 'nb_nuits' => 2, 'min_personnes_total' => 40,
            'tarif_forfait_categorie_id' => 1, 'locataire_id' => 0,
            'categories' => [ [ 'tarif_personne_id' => 1, 'prix_nuit_snapshot' => 18 ] ],
        ] );
        $sejour_service->shouldReceive( 'marquer_annule' );
        $pdf = Mockery::mock( PdfService::class );
        $pdf->shouldReceive( 'generer' )->andReturn( '%PDF' );
        $files = Mockery::mock( FileService::class );
        $files->shouldReceive( 'save_pdf' )->andReturn( 'f.pdf' );

        $transaction = Mockery::mock( \Locagest\Utils\Transaction::class );
        $transaction->shouldReceive( 'executer' )->andReturnUsing( fn( $ecritures ) => $ecritures() );

        return new FactureService(
            $facture_repo, $ligne_repo, $paiement_repo, $config, Mockery::mock( LocataireRepository::class ),
            new FactureCalculService(), $pdf, $files, Mockery::mock( EmailService::class ), $sejour_service, $transaction,
            Mockery::mock( \Locagest\Service\GardeService::class )->shouldReceive( 'prenoms' )->andReturn( '' )->getMock(),
        );
    }

    public function test_acompte_seul(): void {
        $facture = $this->service()->annuler( 1, 'ACOMPTE', true, false );

        $this->assertEquals( 720, array_sum( [ $facture['montant_hebergement'], $facture['montant_energie'] ] ) );
        $this->assertEquals( 0, $facture['montant_taxe'] );
    }

    public function test_base_avec_energie(): void {
        $facture = $this->service()->annuler( 1, 'BASE', true, false );

        $this->assertEquals( 1440, $facture['montant_hebergement'] );
        $this->assertEquals( 160, $facture['montant_energie'] );
    }

    public function test_les_paiements_encaisses_sont_repris(): void {
        $facture = $this->service( [], [ [ 'montant' => '720.00' ] ] )->annuler( 1, 'ACOMPTE', false, false );

        $this->assertSame( 'PAYEE', $facture['statut'] );
        $this->assertSame( 'PAYEE', $this->statut_final );
    }

    public function test_sans_frais_ne_cree_aucune_facture(): void {
        $resultat = $this->service()->annuler( 1, 'SANS_FRAIS', false, false );

        $this->assertArrayNotHasKey( 'numero', $resultat );
        $this->assertSame( [], $this->creee );
    }

    public function test_refuse_une_reservation_jamais_confirmee(): void {
        $this->expectException( InvalidInputException::class );
        $this->service( [ 'statut' => 'NON_CONFIRME' ] )->annuler( 1, 'ACOMPTE', false, false );
    }

    public function test_l_acompte_recu_est_deduit_et_se_fige_avec_la_facture(): void {
        $service = $this->service( [], [ [ 'id' => 3, 'type' => 'ACOMPTE', 'montant' => '200.00' ] ] );
        $this->assertFalse( $service->est_facture( 1 ) );

        $facture = $service->annuler( 1, 'ACOMPTE', false, false );

        $this->assertSame( 'EMISE', $facture['statut'] );
        $this->assertSame( 3, $facture['paiement_anterieur_id'] );
        $this->expectException( \Locagest\Utils\Exceptions\ConflictException::class );
        $service->avant_facturation( 1, fn() => $this->fail( 'Écriture après facture.' ) );
    }

    public function test_acompte_superieur_aux_frais_un_avoir_de_la_difference(): void {
        // Facture d'acompte de 900 € pour des frais (acompte retenu) de 720 €
        $this->creee = [
            'id' => 5, 'numero' => 'FAC-2026-009', 'type' => 'ACOMPTE', 'statut' => 'PAYEE', 'montant_total' => 900,
            'date_emission' => '2026-07-01', 'locataire_nom_snapshot' => '', 'locataire_email_snapshot' => '',
            'locataire_adresse_snapshot' => '',
            'lignes_snapshot' => json_encode( [ [ 'type_ligne' => 'ACOMPTE', 'libelle' => 'Acompte', 'quantite' => 1, 'prix_unitaire' => 900, 'prix_total' => 900 ] ] ),
        ];

        $avoir = $this->service( [], [ [ 'id' => 1, 'type' => 'ACOMPTE', 'montant' => '900.00' ] ] )->annuler( 1, 'ACOMPTE', false, false );

        $this->assertSame( 'AVOIR', $avoir['type'] );
        $this->assertSame( -180.0, (float) $avoir['montant_total'] );
        $this->assertSame( 5, $avoir['facture_origine_id'] );
    }

    public function test_l_avoir_d_un_acompte_supprime_n_empeche_pas_l_annulation(): void {
        // Seul document du séjour : l'avoir d'une facture d'acompte saisie par erreur.
        $this->creee = [
            'id' => 6, 'numero' => 'AV-2026-001', 'type' => 'AVOIR', 'statut' => 'PAYEE', 'montant_total' => -300,
            'lignes_snapshot' => json_encode( [ [ 'type_ligne' => 'ACOMPTE', 'libelle' => 'Acompte', 'quantite' => -1, 'prix_unitaire' => 300, 'prix_total' => -300 ] ] ),
        ];

        $facture = $this->service()->annuler( 1, 'ACOMPTE', false, false );

        $this->assertSame( 'FACTURE', $facture['type'] );
    }
}
