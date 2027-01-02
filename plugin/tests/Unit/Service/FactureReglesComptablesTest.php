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
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Transaction;
use Mockery;

/** Règles comptables : une facture ne change jamais, elle se remplace ou se corrige par un document. */
class FactureReglesComptablesTest extends LocagestUnitTestCase {

    private array $factures = [];
    private array $paiements = [];
    private array $supplements = [];
    private array $config = [];
    /** Paiements portés par le dernier PDF produit. */
    private array $paiements_pdf = [];
    private array $numeros = [ 'FAC' => 0, 'AV' => 0 ];
    private FactureService $service;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2027-03-07' );

        $repo = Mockery::mock( FactureRepository::class );
        $repo->shouldReceive( 'verrouiller_sejour' );
        $repo->shouldReceive( 'find_active_by_sejour' )->andReturnUsing( function () {
            $actives = array_filter( $this->factures, fn( $f ) => $f['type'] === 'FACTURE' && $f['statut'] !== 'INVALIDE' );
            return $actives ? end( $actives ) : null;
        } );
        $repo->shouldReceive( 'find_documents' )->andReturnUsing(
            fn() => array_values( array_filter( $this->factures, fn( $f ) => in_array( $f['statut'], [ 'EMISE', 'PAYEE' ], true ) ) )
        );
        $repo->shouldReceive( 'find_by_id' )->andReturnUsing( fn( $id ) => $this->factures[ $id ] ?? null );
        $repo->shouldReceive( 'next_numero_dans_transaction' )->andReturnUsing(
            fn( $serie = 'FAC' ) => sprintf( '%s-2027-%03d', $serie, ++$this->numeros[ $serie ] )
        );
        $repo->shouldReceive( 'create' )->andReturnUsing( function ( array $f ) {
            $id = count( $this->factures ) + 1;
            $this->factures[ $id ] = [ 'id' => $id, 'correction_ouverte_le' => null ] + $f;
            return $id;
        } );
        $repo->shouldReceive( 'update' )->andReturnUsing( function ( $id, array $data ) {
            $this->factures[ $id ] = $data + $this->factures[ $id ];
        } );

        $paiements = Mockery::mock( PaiementRepository::class );
        $paiements->shouldReceive( 'find_by_sejour' )->andReturnUsing( fn() => $this->paiements );
        $paiements->shouldReceive( 'create' )->andReturnUsing( function ( array $p ) {
            $this->paiements[] = [ 'id' => count( $this->paiements ) + 1 ] + $p;
            return count( $this->paiements );
        } );
        $lignes = Mockery::mock( LigneSejourRepository::class );
        $lignes->shouldReceive( 'delete_calculated_lines', 'create' );
        $lignes->shouldReceive( 'find_by_sejour' )->andReturnUsing( fn() => $this->supplements );
        $config = Mockery::mock( ConfigSiteRepository::class );
        $config->shouldReceive( 'get_all' )->andReturnUsing( fn() => $this->config );
        $sejours = Mockery::mock( SejourService::class );
        $sejours->shouldReceive( 'get_detail' )->andReturn( [
            'id' => 1, 'statut' => 'PLANIFIE', 'locataire_id' => 0, 'date_debut' => '2027-03-05', 'date_fin' => '2027-03-07',
            'nb_nuits' => 2, 'nb_adultes' => 0, 'min_personnes_total' => 40, 'tarif_forfait_categorie_id' => 1,
            'categories' => [ [ 'id' => 10, 'tarif_personne_id' => 1, 'nom_snapshot' => 'Extérieur', 'prix_nuit_snapshot' => 18, 'nb_previsionnel' => 40, 'nb_reelles' => 80 ] ],
            'effectifs' => [ 'nuits' => [ [ 'date' => '2027-03-05', 'categories' => [] ], [ 'date' => '2027-03-06', 'categories' => [] ] ], 'journees' => [] ],
        ] );
        $sejours->shouldReceive( 'marquer_annule' );
        $pdf = Mockery::mock( PdfService::class );
        $pdf->shouldReceive( 'generer' )->andReturnUsing( function ( $document, $periode, $lignes, array $regles ) {
            $this->paiements_pdf = array_column( $regles, 'montant' );
            return '%PDF';
        } );
        $fichiers = Mockery::mock( FileService::class );
        $fichiers->shouldReceive( 'save_pdf' )->andReturnUsing( fn( $contenu, $nom ) => "$nom.pdf" );
        $transaction = Mockery::mock( Transaction::class );
        $transaction->shouldReceive( 'executer' )->andReturnUsing( fn( $ecritures ) => $ecritures() );

        $this->service = new FactureService(
            $repo, $lignes, $paiements, $config, Mockery::mock( LocataireRepository::class ),
            new FactureCalculService(), $pdf, $fichiers, Mockery::mock( EmailService::class ), $sejours, $transaction,
            Mockery::mock( \Locagest\Service\GardeService::class )->shouldReceive( 'prenoms' )->andReturn( 'Marie et Paul' )->getMock(),
        );
    }

    private function casse( float $montant ): void {
        $this->supplements = [ [ 'type_ligne' => 'SUPPLEMENT', 'libelle' => 'Casse', 'quantite' => 1, 'prix_unitaire' => $montant, 'prix_total' => $montant ] ];
    }

    private function facturer_et_encaisser(): array {
        $facture = $this->service->generer( 1, false );
        $this->service->regler( 1, [ 'mode' => 'ESPECES' ], [], false );
        return $facture;
    }

    public function test_une_facture_se_cree_emise_avec_un_numero_definitif(): void {
        $facture = $this->service->generer( 1, false );

        $this->assertSame( 'FAC-2027-001', $facture['numero'] );
        $this->assertSame( 'EMISE', $facture['statut'] );
    }

    public function test_sans_correction_ouverte_la_facture_ne_se_refait_pas(): void {
        $this->service->generer( 1, false );

        $this->expectException( ImmuabiliteFactureException::class );
        $this->service->generer( 1, false );
    }

    public function test_corriger_une_facture_emise_l_annule_et_la_remplace(): void {
        $premiere = $this->service->generer( 1, false );
        $this->service->ouvrir_correction( 1, false );
        $this->assertSame( 'EMISE', $this->factures[1]['statut'], 'Elle reste valable tant que rien ne la remplace.' );

        $this->casse( 25.0 );
        $seconde = $this->service->generer( 1, false );

        $this->assertSame( 'INVALIDE', $this->factures[1]['statut'] );
        $this->assertSame( $premiere['id'], $seconde['facture_origine_id'] );
        $this->assertSame( (float) $premiere['montant_total'] + 25.0, (float) $seconde['montant_total'] );
    }

    public function test_un_abandon_de_correction_ne_change_rien(): void {
        $this->service->generer( 1, false );
        $this->service->ouvrir_correction( 1, false );
        $this->service->abandonner_correction( 1, false );

        $this->assertCount( 1, $this->factures );
        $this->assertNull( $this->factures[1]['correction_ouverte_le'] );
    }

    public function test_une_correction_en_cours_suspend_l_encaissement(): void {
        $this->service->generer( 1, false );
        $this->service->ouvrir_correction( 1, false );

        $this->expectException( ConflictException::class );
        $this->service->regler( 1, [ 'mode' => 'ESPECES' ], [], false );
    }

    public function test_le_reglement_rend_la_facture_payee_sans_changer_son_numero(): void {
        $facture = $this->service->generer( 1, false );
        $payee   = $this->service->regler( 1, [ 'mode' => 'ESPECES' ], [], false );

        $this->assertSame( $facture['numero'], $payee['numero'] );
        $this->assertSame( 'PAYEE', $payee['statut'] );
        $this->assertSame( 'FAC-2027-001-acquittee.pdf', $payee['pdf_path'] );
        $this->assertSame( 'FAC-2027-001.pdf', $this->factures[1]['pdf_origine_path'] );
    }

    public function test_seul_le_tresorier_corrige_une_facture_payee(): void {
        $this->facturer_et_encaisser();

        $this->expectException( ForbiddenException::class );
        $this->service->ouvrir_correction( 1, false );
    }

    public function test_trop_percu_un_avoir_partiel_puis_son_remboursement(): void {
        $this->casse( 25.0 );
        $this->facturer_et_encaisser();
        $this->service->ouvrir_correction( 1, true );
        $this->supplements = [];

        $avoir = $this->service->generer( 1, false, true, 'MONTANT' );

        $this->assertSame( 'AV-2027-001', $avoir['numero'] );
        $this->assertSame( -25.0, (float) $avoir['montant_total'] );
        $this->assertSame( 'EMISE', $avoir['statut'] );
        $this->assertSame( 'PAYEE', $this->factures[1]['statut'] );

        $this->service->rembourser( 1, $avoir['id'], [ 'mode' => 'VIREMENT', 'date_paiement' => '2027-03-06', 'reference' => 'R1' ] );

        $this->assertSame( -25.0, $this->paiements[1]['montant'] );
        $this->assertSame( 'PAYEE', $this->factures[ $avoir['id'] ]['statut'] );
    }

    public function test_les_gardiens_sont_cites_sur_la_facture_pas_sur_l_avoir(): void {
        $this->facturer_et_encaisser();
        $this->service->ouvrir_correction( 1, true );
        $this->service->generer( 1, false, true, 'ADMINISTRATIF' );

        $cites = array_column( $this->factures, 'accueil_snapshot', 'type' );
        $this->assertSame( 'Marie et Paul', $cites['FACTURE'] );
        $this->assertSame( '', $cites['AVOIR'] );
    }

    public function test_sous_facturation_une_facture_complementaire(): void {
        $this->facturer_et_encaisser();
        $this->service->ouvrir_correction( 1, true );
        $this->casse( 40.0 );

        $complement = $this->service->generer( 1, false, true, 'MONTANT' );

        $this->assertSame( 'COMPLEMENT', $complement['type'] );
        $this->assertSame( 'FAC-2027-002', $complement['numero'] );
        $this->assertSame( 40.0, (float) $complement['montant_total'] );
        $this->assertSame( 'EMISE', $complement['statut'] );
        $this->assertSame( 'PAYEE', $this->service->regler( 1, [ 'mode' => 'ESPECES' ], [], false )['statut'] );
        $this->assertSame( 40.0, $this->paiements[1]['montant'] );
    }

    public function test_erreur_administrative_un_avoir_total_et_une_nouvelle_facture_deja_payee(): void {
        $facture = $this->facturer_et_encaisser();
        $this->service->ouvrir_correction( 1, true );

        $nouvelle = $this->service->generer( 1, false, true, 'ADMINISTRATIF' );

        $this->assertSame( -(float) $facture['montant_total'], (float) $this->factures[2]['montant_total'] );
        $this->assertSame( 'AVOIR', $this->factures[2]['type'] );
        $this->assertSame( 'PAYEE', $this->factures[2]['statut'], 'Aucun argent à rendre.' );
        $this->assertSame( 'PAYEE', $nouvelle['statut'] );
        $this->assertSame( (float) $facture['montant_total'], (float) $nouvelle['montant_total'] );
        $this->assertCount( 1, $this->paiements );
    }

    public function test_un_avoir_de_montant_nul_est_refuse(): void {
        $this->facturer_et_encaisser();
        $this->service->ouvrir_correction( 1, true );

        $this->expectException( InvalidInputException::class );
        $this->service->generer( 1, false, true, 'MONTANT' );
    }

    public function test_annuler_sans_frais_une_facture_emise_emet_un_avoir_total(): void {
        $facture = $this->service->generer( 1, false );

        $avoir = $this->service->annuler( 1, 'SANS_FRAIS', false, false );

        $this->assertSame( 'AVOIR', $avoir['type'] );
        $this->assertSame( -(float) $facture['montant_total'], (float) $avoir['montant_total'] );
        $this->assertSame( 'PAYEE', $avoir['statut'] );
    }

    public function test_apres_un_avoir_total_la_nouvelle_facture_d_annulation_donne_un_solde_juste(): void {
        $this->service->generer( 1, false );
        $this->service->annuler( 1, 'SANS_FRAIS', false, false );
        $this->assertSame( [ 'PAYEE', 'PAYEE' ], array_column( $this->factures, 'statut' ), 'Rien ne reste à régler.' );

        $this->assertSame( [ 'message' => 'Réservation annulée.' ], $this->service->annuler( 1, 'SANS_FRAIS', false, false ) );
        $this->assertCount( 2, $this->factures, 'Pas d\'avoir à 0 €.' );

        $acompte = $this->service->annuler( 1, 'ACOMPTE', false, false );

        $this->assertSame( 'EMISE', $acompte['statut'] );
        $this->assertNull( $acompte['facture_origine_id'] );
        $du = array_filter( $this->factures, fn( $f ) => $f['statut'] !== 'INVALIDE' );
        $this->assertSame( (float) $acompte['montant_total'], round( array_sum( array_column( $du, 'montant_total' ) ), 2 ) );
    }

    private function corriger_la_casse( ?float $montant ): array {
        $this->service->ouvrir_correction( 1, true );
        $this->supplements = [];
        if ( $montant ) $this->casse( $montant );
        return $this->service->generer( 1, false, true, 'MONTANT' );
    }

    public function test_un_avoir_compense_un_complement_impaye(): void {
        $this->facturer_et_encaisser();
        $this->corriger_la_casse( 40.0 );
        $this->corriger_la_casse( null );

        $this->assertSame( [ 'PAYEE', 'PAYEE', 'PAYEE' ], array_column( $this->factures, 'statut' ) );
    }

    public function test_un_complement_compense_un_avoir_non_rembourse(): void {
        $this->casse( 40.0 );
        $this->facturer_et_encaisser();
        $this->corriger_la_casse( null );
        $this->corriger_la_casse( 40.0 );

        $this->assertSame( [ 'PAYEE', 'PAYEE', 'PAYEE' ], array_column( $this->factures, 'statut' ) );
    }

    public function test_une_erreur_administrative_ne_change_aucun_montant(): void {
        $facture = $this->facturer_et_encaisser();
        $this->service->ouvrir_correction( 1, true );
        // Une saisie modifiée entre-temps ne passe pas par ce motif.
        $this->casse( 99.0 );

        $nouvelle = $this->service->generer( 1, false, true, 'ADMINISTRATIF' );

        $this->assertSame( (float) $facture['montant_total'], (float) $nouvelle['montant_total'] );
        $this->assertSame( 'PAYEE', $nouvelle['statut'] );
    }

    public function test_rembourser_un_avoir_solde_les_autres_si_plus_rien_n_est_du(): void {
        $this->casse( 50.0 );
        $this->facturer_et_encaisser();
        $this->corriger_la_casse( 10.0 );
        $this->corriger_la_casse( null );
        $this->corriger_la_casse( 45.0 );
        $avoirs = array_keys( array_filter( $this->factures, fn( $f ) => $f['type'] === 'AVOIR' && $f['statut'] === 'EMISE' ) );
        $this->assertCount( 2, $avoirs );

        $this->service->rembourser( 1, $avoirs[0], [ 'mode' => 'CHEQUE', 'date_paiement' => '2027-03-07' ] );

        $this->assertNotContains( 'EMISE', array_column( array_intersect_key( $this->factures, array_flip( $avoirs ) ), 'statut' ) );
    }

    public function test_un_complement_acquitte_ne_liste_que_son_reglement(): void {
        $this->facturer_et_encaisser();
        $this->corriger_la_casse( 40.0 );

        $this->service->regler( 1, [ 'mode' => 'ESPECES' ], [], false );

        $this->assertSame( [ 40.0 ], $this->paiements_pdf );
    }

    public function test_un_complement_diminue_par_un_avoir_ne_liste_que_le_solde_regle(): void {
        $this->facturer_et_encaisser();
        $this->corriger_la_casse( 40.0 );
        $this->corriger_la_casse( 10.0 );

        $this->service->regler( 1, [ 'mode' => 'ESPECES' ], [], false );

        $this->assertSame( [ 10.0 ], $this->paiements_pdf );
    }

    public function test_un_paiement_saisi_a_part_regle_la_facture_dans_la_meme_ecriture(): void {
        $facture = $this->service->generer( 1, false );

        $this->service->enregistrer_paiement( 1, fn() => $this->paiements[] = [ 'montant' => $facture['montant_total'], 'mode' => 'VIREMENT' ] );

        $this->assertSame( 'PAYEE', $this->factures[1]['statut'] );
    }

    public function test_une_correction_garde_les_tarifs_de_la_facture(): void {
        $this->service->generer( 1, false );
        $this->config = [ 'energie_prix_nuit' => '500' ];
        $this->service->ouvrir_correction( 1, false );

        $this->assertSame( 160.0, (float) $this->service->generer( 1, false )['montant_energie'] );
    }

    public function test_annuler_un_sejour_paye_emet_l_avoir_sans_le_tresorier(): void {
        $this->facturer_et_encaisser();

        $avoir = $this->service->annuler( 1, 'SANS_FRAIS', false, false );

        $this->assertSame( 'AVOIR', $avoir['type'] );
        $this->assertSame( 'EMISE', $avoir['statut'], 'Reste à rembourser par le trésorier.' );
    }
}
