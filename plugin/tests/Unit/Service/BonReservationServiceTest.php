<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\BonReservationRepository;
use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Service\BonPdfService;
use Locagest\Service\BonReservationService;
use Locagest\Service\FactureCalculService;
use Locagest\Service\FileService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Mockery;

class BonReservationServiceTest extends LocagestUnitTestCase {

    private BonReservationService $service;
    private BonReservationRepository $bon_repo;
    private SejourService $sejour_service;
    private ConfigSiteRepository $config_repo;
    private ConfigItemRepository $item_repo;
    private LigneSejourRepository $ligne_repo;
    private BonPdfService $pdf_service;
    private FileService $file_service;

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'current_time' )->justReturn( '2025-07-01 10:00:00' );
        $this->bon_repo       = Mockery::mock( BonReservationRepository::class );
        $this->sejour_service = Mockery::mock( SejourService::class );
        $this->config_repo    = Mockery::mock( ConfigSiteRepository::class );
        $this->item_repo      = Mockery::mock( ConfigItemRepository::class );
        $this->ligne_repo     = Mockery::mock( LigneSejourRepository::class );
        $this->pdf_service    = Mockery::mock( BonPdfService::class );
        $this->file_service   = Mockery::mock( FileService::class );
        $this->service        = new BonReservationService(
            $this->bon_repo, $this->sejour_service, $this->config_repo, $this->item_repo,
            $this->ligne_repo, new FactureCalculService(), $this->pdf_service, $this->file_service,
        );
    }

    private function sejour( array $extra = [] ): void {
        $this->sejour_service->shouldReceive( 'get_detail' )->andReturn( $extra + [
            'id' => 1, 'statut' => 'NON_CONFIRME', 'date_debut' => '2027-01-02', 'nb_nuits' => 2,
            'min_personnes_total' => 40, 'tarif_forfait_categorie_id' => 1,
            'categories' => [ [ 'id' => 10, 'tarif_personne_id' => 1, 'prix_nuit_snapshot' => '18.00', 'nb_previsionnel' => 25 ] ],
        ] );
    }

    public function test_un_echec_du_pdf_ne_change_pas_l_acompte(): void {
        $this->sejour();
        $this->config_repo->shouldReceive( 'get_all' )->andReturn( [] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( [] );
        $this->bon_repo->shouldReceive( 'next_numero' )->andReturn( 'BR-2025-001' );
        $this->pdf_service->shouldReceive( 'generer' )->andThrow( new \RuntimeException( 'PDF' ) );
        $this->sejour_service->shouldReceive( 'check_facture_not_locked' );
        $this->sejour_service->shouldNotReceive( 'definir_acompte' );

        $this->expectException( \RuntimeException::class );
        $this->service->generer( 1, 300.0, 7 );
    }

    public function test_acompte_propose_vaut_la_moitie_du_forfait(): void {
        $this->sejour();
        $this->bon_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $result = $this->service->lister( 1 );

        $this->assertSame( 720.0, $result['acompte_defaut'] );
        $this->assertSame( 720.0, $result['acompte'] );
    }

    public function test_acompte_suit_le_minimum_de_la_configuration(): void {
        $this->sejour( [ 'min_personnes_total' => null ] );
        $this->config_repo->shouldReceive( 'get' )->with( 'min_personnes_defaut' )->andReturn( '30' );
        $this->bon_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        // 30 × 18 € × 2 nuits = 1080 €, dont la moitié
        $this->assertSame( 540.0, $this->service->lister( 1 )['acompte_defaut'] );
    }

    public function test_seul_le_dernier_bon_est_valide(): void {
        $this->sejour( [ 'montant_acompte' => '500.00' ] );
        $bon = [ 'numero' => 'BR-2025-002', 'date_generation' => '2025-07-01 10:00:00', 'montant_acompte' => '500.00', 'pdf_path' => 'x.pdf' ];
        $this->bon_repo->shouldReceive( 'find_by_sejour' )->andReturn( [ $bon, [ 'numero' => 'BR-2025-001' ] + $bon ] );
        $this->file_service->shouldReceive( 'url_temporaire' )->andReturn( 'url' );

        $result = $this->service->lister( 1 );

        $this->assertSame( 500.0, $result['acompte'] );
        $this->assertSame( [ true, false ], array_column( $result['bons'], 'valide' ) );
    }

    public function test_generer_enregistre_l_acompte_choisi_et_le_bon(): void {
        $this->sejour();
        $this->config_repo->shouldReceive( 'get_all' )->andReturn( [ 'energie_nb_nuits' => '2', 'energie_prix_nuit' => '80', 'taxe_adulte_nuit' => '0.88' ] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( [
            [ 'id' => '9', 'libelle' => 'Carte de membre', 'prix_unitaire' => '15.00', 'obligatoire' => '1' ],
        ] );
        $this->sejour_service->shouldReceive( 'check_facture_not_locked' );
        $this->sejour_service->shouldReceive( 'definir_acompte' )->once()->with( 1, 300.0 );
        $this->bon_repo->shouldReceive( 'next_numero' )->andReturn( 'BR-2025-001' );
        // 40 × 18 € × 2 nuits + énergie 160 € + taxe 25 × 2 × 0,88 € + carte 15 €
        $this->pdf_service->shouldReceive( 'generer' )->once()
            ->withArgs( fn( $c ) => $c['total_estime'] === 1659.0 && $c['nb_personnes'] === 25 && $c['acompte'] === 300.0 )
            ->andReturn( '%PDF' );
        $this->file_service->shouldReceive( 'save_bon' )->andReturn( 'locagest/bons/b.pdf' );
        $this->bon_repo->shouldReceive( 'create' )->once()->withArgs( fn( $d ) => $d['montant_acompte'] === 300.0 );
        $this->bon_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->generer( 1, 300.0, 7 );
    }

    public function test_deja_membre_n_ajoute_pas_la_carte_une_seconde_fois(): void {
        $this->sejour();
        $this->config_repo->shouldReceive( 'get_all' )->andReturn( [] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [
            [ 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => '9', 'libelle' => 'Carte – Déjà membre', 'prix_total' => '0.00' ],
        ] );
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( [
            [ 'id' => '9', 'libelle' => 'Carte', 'prix_unitaire' => '15.00', 'obligatoire' => '1' ],
        ] );
        $this->bon_repo->shouldReceive( 'next_numero' )->andReturn( 'BR-2025-001' );
        $this->pdf_service->shouldReceive( 'generer' )->once()
            ->withArgs( fn( $c ) => $c['total_estime'] === 1440.0 )
            ->andReturn( '%PDF' );
        $this->file_service->shouldReceive( 'save_bon' )->andReturn( 'locagest/bons/b.pdf' );
        $this->bon_repo->shouldReceive( 'create' )->once();
        $this->bon_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->generer( 1, null, 7 );
    }

    public function test_la_presence_journee_ne_paie_pas_la_taxe(): void {
        $this->sejour( [ 'categories' => [
            [ 'id' => 10, 'tarif_personne_id' => 1, 'nom_snapshot' => 'Extérieur', 'prix_nuit_snapshot' => '18.00', 'nb_previsionnel' => 20 ],
            [ 'id' => 11, 'tarif_personne_id' => 4, 'nom_snapshot' => 'Présence journée sans nuitée (par jour)', 'prix_nuit_snapshot' => '8.00', 'nb_previsionnel' => 5 ],
        ] ] );
        $this->config_repo->shouldReceive( 'get_all' )->andReturn( [ 'taxe_adulte_nuit' => '0.88' ] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( [] );
        $this->bon_repo->shouldReceive( 'next_numero' )->andReturn( 'BR-2025-001' );
        $this->pdf_service->shouldReceive( 'generer' )->once()
            ->withArgs( fn( $c ) => $c['nb_personnes'] === 20 )
            ->andReturn( '%PDF' );
        $this->file_service->shouldReceive( 'save_bon' )->andReturn( 'locagest/bons/b.pdf' );
        $this->bon_repo->shouldReceive( 'create' )->once();
        $this->bon_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->generer( 1, null, 7 );
    }

    public function test_le_bon_d_une_journee_n_a_ni_energie_ni_taxe(): void {
        $this->sejour( [
            'date_fin' => '2027-01-02', 'nb_nuits' => 0, 'min_personnes_total' => 15,
            'categories' => [ [ 'id' => 11, 'tarif_personne_id' => 4, 'nom_snapshot' => 'Présence journée sans nuitée (par jour)', 'prix_nuit_snapshot' => '8.00', 'nb_previsionnel' => 10 ] ],
        ] );
        $this->config_repo->shouldReceive( 'get_all' )->andReturn( [ 'taxe_adulte_nuit' => '0.88', 'energie_prix_nuit' => '80', 'energie_nb_nuits' => '2' ] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( [] );
        $this->bon_repo->shouldReceive( 'next_numero' )->andReturn( 'BR-2027-001' );
        $this->pdf_service->shouldReceive( 'generer' )->once()->with( Mockery::on(
            fn( $c ) => count( $c['lignes'] ) === 1 && $c['total_estime'] === 120.0 && $c['acompte'] === 60.0
        ) )->andThrow( new \RuntimeException( 'stop' ) );

        $this->expectException( \RuntimeException::class );
        $this->service->generer( 1, null, 7 );
    }

    public function test_generer_refuse_un_acompte_negatif(): void {
        $this->sejour();
        $this->bon_repo->shouldNotReceive( 'create' );

        $this->expectException( InvalidInputException::class );
        $this->service->generer( 1, -1.0, 7 );
    }

    public function test_generer_refuse_un_sejour_annule(): void {
        $this->sejour( [ 'statut' => 'ANNULE' ] );

        $this->expectException( ConflictException::class );
        $this->service->generer( 1, null, 7 );
    }
}
