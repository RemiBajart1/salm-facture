<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Service\ConfigItemService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Mockery;

class ConfigItemServiceTest extends LocagestUnitTestCase {

    private ConfigItemService $service;
    private ConfigItemRepository $item_repo;
    private LigneSejourRepository $ligne_repo;

    protected function setUp(): void {
        parent::setUp();
        $this->item_repo  = Mockery::mock( ConfigItemRepository::class );
        $this->ligne_repo = Mockery::mock( LigneSejourRepository::class );
        $this->service    = new ConfigItemService( $this->item_repo, $this->ligne_repo );
    }

    // ── create : validation ───────────────────────────────────────────────────────

    public function test_create_echoue_si_libelle_vide(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => '', 'categorie' => 'CASSE', 'prix_unitaire' => 10.0 ] );
    }

    public function test_create_echoue_si_categorie_invalide(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'INVALID', 'prix_unitaire' => 5.0 ] );
    }

    public function test_create_echoue_si_prix_negatif(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => -1.0 ] );
    }

    public function test_create_accepte_prix_zero(): void {
        $item = [ 'id' => 1, 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 0.0, 'unite' => 'UNITE', 'actif' => true ];
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( [] );
        $this->item_repo->shouldReceive( 'create' )->andReturn( 1 );
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( $item );

        $result = $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 0.0 ] );
        $this->assertSame( 1, $result['id'] );
    }

    public function test_create_echoue_si_unite_invalide(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0, 'unite' => 'HEURE' ] );
    }

    public function test_create_ordre_suit_le_max_actuel(): void {
        $actifs = [
            [ 'id' => 1, 'ordre' => 3 ],
            [ 'id' => 2, 'ordre' => 7 ],
        ];
        $this->item_repo->shouldReceive( 'find_all_actifs' )->andReturn( $actifs );
        $this->item_repo->shouldReceive( 'create' )
            ->withArgs( fn( $data ) => $data['ordre'] === 8 )
            ->once()
            ->andReturn( 3 );
        $item = [ 'id' => 3, 'libelle' => 'Casse assiette', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0, 'unite' => 'UNITE', 'actif' => true ];
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 3 )->andReturn( $item );

        $this->service->create( [ 'libelle' => 'Casse assiette', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0 ] );
    }

    // ── update : validation partielle ────────────────────────────────────────────

    public function test_update_echoue_si_item_introuvable(): void {
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 999 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->update( 999, [ 'prix_unitaire' => 10.0 ] );
    }

    public function test_update_partiel_ne_valide_que_les_champs_fournis(): void {
        $item = [ 'id' => 1, 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 5.0 ];
        $this->item_repo->shouldReceive( 'find_by_id' )->andReturn( $item );
        // Mise à jour prix uniquement, aucune exception attendue
        $this->item_repo->shouldReceive( 'update' )->once();

        $this->service->update( 1, [ 'prix_unitaire' => 12.0 ] );
    }

    // ── deactivate ────────────────────────────────────────────────────────────────

    public function test_deactivate_echoue_si_item_introuvable(): void {
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->deactivate( 1 );
    }

    public function test_deactivate_appelle_repo_deactivate(): void {
        $item = [ 'id' => 1, 'libelle' => 'Casse', 'actif' => true ];
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( $item );
        $this->item_repo->shouldReceive( 'deactivate' )->with( 1 )->once();

        $this->service->deactivate( 1 );
    }

    // ── promouvoir ────────────────────────────────────────────────────────────────

    public function test_promouvoir_echoue_si_ligne_introuvable(): void {
        $this->ligne_repo->shouldReceive( 'find_by_id' )->with( 10 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->promouvoir( 10, [ 'categorieItem' => 'CASSE', 'unite' => 'UNITE' ] );
    }

    public function test_promouvoir_echoue_si_ligne_pas_libre(): void {
        $ligne = [ 'id' => 10, 'type_ligne' => 'SUPPLEMENT', 'libelle' => 'Casse', 'prix_unitaire' => 5.0 ];
        $this->ligne_repo->shouldReceive( 'find_by_id' )->with( 10 )->andReturn( $ligne );

        $this->expectException( InvalidInputException::class );
        $this->expectExceptionMessageMatches( '/LIBRE/' );
        $this->service->promouvoir( 10, [ 'categorieItem' => 'CASSE' ] );
    }

    public function test_promouvoir_cree_item_et_met_a_jour_ligne(): void {
        $ligne = [ 'id' => 10, 'type_ligne' => 'LIBRE', 'libelle' => 'Casse verre', 'prix_unitaire' => 3.0 ];
        $this->ligne_repo->shouldReceive( 'find_by_id' )->with( 10 )->andReturn( $ligne );
        $this->item_repo->shouldReceive( 'create' )
            ->withArgs( fn( $d ) => $d['libelle'] === 'Verre cassé' && $d['categorie'] === 'CASSE' )
            ->andReturn( 5 );
        $this->ligne_repo->shouldReceive( 'promouvoir' )->with( 10, 5, [] )->once();
        $item_result = [ 'id' => 5, 'libelle' => 'Verre cassé', 'categorie' => 'CASSE', 'prix_unitaire' => 3.0 ];
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 5 )->andReturn( $item_result );

        $result = $this->service->promouvoir( 10, [
            'categorieItem' => 'CASSE',
            'unite'          => 'UNITE',
            'nomCatalogue'  => 'Verre cassé',
        ] );

        $this->assertSame( 5, $result['id'] );
    }

    public function test_promouvoir_utilise_libelle_ligne_si_nom_absent(): void {
        $ligne = [ 'id' => 10, 'type_ligne' => 'LIBRE', 'libelle' => 'Casse verre', 'prix_unitaire' => 3.0 ];
        $this->ligne_repo->shouldReceive( 'find_by_id' )->andReturn( $ligne );
        $this->item_repo->shouldReceive( 'create' )
            ->withArgs( fn( $d ) => $d['libelle'] === 'Casse verre' )
            ->andReturn( 6 );
        $this->ligne_repo->shouldReceive( 'promouvoir' )->andReturn( null );
        $this->item_repo->shouldReceive( 'find_by_id' )->with( 6 )->andReturn( [ 'id' => 6, 'libelle' => 'Casse verre' ] );

        $result = $this->service->promouvoir( 10, [ 'categorieItem' => 'CASSE' ] );
        $this->assertSame( 'Casse verre', $result['libelle'] );
    }

    public function test_create_echoue_si_prix_illisible(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->create( [ 'libelle' => 'Test', 'categorie' => 'CASSE', 'prix_unitaire' => 'abc' ] );
    }

    public function test_promouvoir_refuse_une_ligne_au_montant_negatif(): void {
        $this->ligne_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'type_ligne' => 'LIBRE', 'libelle' => 'Drap', 'prix_unitaire' => '-5.00' ] );
        $this->item_repo->shouldNotReceive( 'create' );

        $this->expectException( InvalidInputException::class );
        $this->service->promouvoir( 1, [ 'categorieItem' => 'CASSE' ] );
    }

    public function test_promouvoir_sans_categorie_n_ecrit_rien(): void {
        $this->ligne_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'type_ligne' => 'LIBRE', 'libelle' => 'Drap', 'prix_unitaire' => '5.00' ] );
        $this->item_repo->shouldNotReceive( 'create' );
        $this->ligne_repo->shouldNotReceive( 'promouvoir' );

        $this->expectException( InvalidInputException::class );
        $this->service->promouvoir( 1, [] );
    }

    private function promotion_avec_facture( ?array $facture ): ConfigItemService {
        $this->ligne_repo->shouldReceive( 'find_by_id' )->andReturn(
            [ 'id' => 10, 'sejour_id' => 3, 'type_ligne' => 'LIBRE', 'libelle' => 'Drap', 'quantite' => '1.000', 'prix_unitaire' => '5.00', 'prix_total' => '5.00' ]
        );
        $factures = Mockery::mock( FactureRepository::class );
        $factures->shouldReceive( 'verrouiller_sejour' )->with( 3 );
        $factures->shouldReceive( 'find_active_by_sejour' )->with( 3 )->andReturn( $facture );
        return new ConfigItemService( $this->item_repo, $this->ligne_repo, $factures );
    }

    public function test_promouvoir_applique_le_montant_valide_a_la_ligne_et_au_catalogue(): void {
        $service = $this->promotion_avec_facture( null );
        $this->item_repo->shouldReceive( 'create' )->withArgs( fn( $d ) => $d['prix_unitaire'] === 8.5 )->andReturn( 6 );
        $this->ligne_repo->shouldReceive( 'promouvoir' )->with( 10, 6, [ 'prix_unitaire' => 8.5, 'prix_total' => 8.5 ] )->once();
        $this->item_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 6 ] );

        $service->promouvoir( 10, [ 'categorieItem' => 'CASSE', 'montant' => 8.5 ] );
    }

    public function test_promouvoir_refuse_de_changer_le_montant_d_une_facture_emise(): void {
        $service = $this->promotion_avec_facture( [ 'statut' => 'EMISE', 'numero' => 'F-1' ] );
        $this->item_repo->shouldNotReceive( 'create' );
        $this->ligne_repo->shouldNotReceive( 'promouvoir' );

        $this->expectException( ImmuabiliteFactureException::class );
        $service->promouvoir( 10, [ 'categorieItem' => 'CASSE', 'montant' => 8.5 ] );
    }

    public function test_promouvoir_reste_possible_a_montant_identique_sur_une_facture_emise(): void {
        $service = $this->promotion_avec_facture( [ 'statut' => 'PAYEE', 'numero' => 'F-1' ] );
        $this->item_repo->shouldReceive( 'create' )->andReturn( 6 );
        $this->ligne_repo->shouldReceive( 'promouvoir' )->with( 10, 6, [] )->once();
        $this->item_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 6 ] );

        $service->promouvoir( 10, [ 'categorieItem' => 'CASSE', 'montant' => 5 ] );
    }

    public function test_pendant_la_correction_d_une_facture_payee_seul_le_tresorier_change_le_montant(): void {
        $service = $this->promotion_avec_facture( [ 'statut' => 'PAYEE', 'numero' => 'F-1', 'correction_ouverte_le' => '2027-01-02 10:00:00' ] );
        $this->item_repo->shouldReceive( 'create' )->once()->andReturn( 6 );
        $this->ligne_repo->shouldReceive( 'promouvoir' )->once();
        $this->item_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 6 ] );

        try {
            $service->promouvoir( 10, [ 'categorieItem' => 'CASSE', 'montant' => 8.5 ] );
            $this->fail( 'Le responsable location ne doit pas changer le montant.' );
        } catch ( ForbiddenException $e ) {
            $this->assertSame( 403, $e->getHttpStatus() );
        }
        $service->promouvoir( 10, [ 'categorieItem' => 'CASSE', 'montant' => 8.5 ], true );
    }

    public function test_une_saisie_validee_entre_temps_n_est_pas_promue_deux_fois(): void {
        $ligne = [ 'id' => 10, 'type_ligne' => 'LIBRE', 'libelle' => 'Drap', 'prix_unitaire' => '5.00' ];
        $this->ligne_repo->shouldReceive( 'find_by_id' )->andReturn( $ligne, [ 'type_ligne' => 'SUPPLEMENT' ] + $ligne );
        $this->item_repo->shouldNotReceive( 'create' );

        $this->expectException( ConflictException::class );
        $this->service->promouvoir( 10, [ 'categorieItem' => 'CASSE' ] );
    }

    public function test_promouvoir_refuse_un_montant_non_divisible_par_la_quantite(): void {
        $this->ligne_repo->shouldReceive( 'find_by_id' )->andReturn(
            [ 'id' => 10, 'sejour_id' => 3, 'type_ligne' => 'LIBRE', 'libelle' => 'Drap', 'quantite' => '3.000', 'prix_unitaire' => '2.00', 'prix_total' => '6.00' ]
        );
        $this->item_repo->shouldNotReceive( 'create' );

        $this->expectExceptionMessage( 'ne se divise pas' );
        $this->service->promouvoir( 10, [ 'categorieItem' => 'CASSE', 'montant' => 10 ] );
    }
}
