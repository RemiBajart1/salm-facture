<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Repository\SejourCategorieRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Repository\TarifPersonneRepository;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\ConflictException;
use Mockery;

/** Suppléments saisis à la réservation et modification avant confirmation. */
class SejourServiceSupplementsTest extends LocagestUnitTestCase {

    private SejourService $service;
    private SejourRepository $sejour_repo;
    private SejourCategorieRepository $categorie_repo;
    private TarifPersonneRepository $tarif_repo;
    private ConfigItemRepository $item_repo;
    private LigneSejourRepository $ligne_repo;

    /** @var array<int, array> */
    private array $creees = [];

    protected function setUp(): void {
        parent::setUp();
        $this->sejour_repo    = Mockery::mock( SejourRepository::class );
        $this->categorie_repo = Mockery::mock( SejourCategorieRepository::class );
        $this->tarif_repo     = Mockery::mock( TarifPersonneRepository::class );
        $this->item_repo      = Mockery::mock( ConfigItemRepository::class );
        $this->ligne_repo     = Mockery::mock( LigneSejourRepository::class );

        $this->item_repo->shouldReceive( 'find_by_id' )->andReturnUsing( fn( $id ) => [
            5 => $this->item( 5, 'Location de verres', 0.5, 'UNITE' ),
            6 => $this->item( 6, 'Ménage', 80.0, 'SEJOUR' ),
            7 => $this->item( 7, 'Carte de membre', 15.0, 'SEJOUR', obligatoire: 1 ),
            8 => $this->item( 8, 'Ancien article', 3.0, 'UNITE', actif: 0 ),
        ][ $id ] ?? null );
        $this->ligne_repo->shouldReceive( 'create' )->andReturnUsing( function ( array $ligne ): int {
            $this->creees[] = $ligne;
            return count( $this->creees );
        } );

        $this->service = new SejourService(
            $this->sejour_repo,
            $this->categorie_repo,
            $this->tarif_repo,
            Mockery::mock( LocataireRepository::class ),
            Mockery::mock( ConfigSiteRepository::class, [ 'get' => null ] ),
            $this->item_repo,
            $this->ligne_repo,
        );
    }

    private function item( int $id, string $libelle, float $prix, string $unite, int $obligatoire = 0, int $actif = 1 ): array {
        return [ 'id' => $id, 'libelle' => $libelle, 'prix_unitaire' => $prix, 'unite' => $unite, 'obligatoire' => $obligatoire, 'actif' => $actif, 'categorie' => 'LOCATION' ];
    }

    private function sejour( string $statut ): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => $statut, 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-03', 'nb_nuits' => 1 ] );
    }

    public function test_les_supplements_sont_crees_avec_leur_quantite(): void {
        $this->tarif_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'nom' => 'Extérieur', 'prix_nuit' => 18.0 ] );
        $this->sejour_repo->shouldReceive( 'create' )->andReturn( 1 );
        $this->categorie_repo->shouldReceive( 'create' );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->sejour( 'NON_CONFIRME' );

        $this->service->creer( [
            'date_debut'          => '2027-01-02',
            'date_fin'            => '2027-01-03',
            'min_personnes_total' => 40,
            'categories'          => [ [ 'tarif_personne_id' => 1 ] ],
            'supplements'         => [
                [ 'config_item_id' => 5, 'quantite' => 3 ],
                [ 'config_item_id' => 6, 'quantite' => 4 ],
                // Cité deux fois : une seule ligne, avec la dernière quantité
                [ 'config_item_id' => 5, 'quantite' => 12 ],
            ],
        ] );

        $this->assertSame( [ 12, 1 ], array_column( $this->creees, 'quantite' ) );
        $this->assertSame( [ 6.0, 80.0 ], array_column( $this->creees, 'prix_total' ) );
    }

    /** Aucun appel à l'API ne doit produire deux lignes pour un même article. */
    public function test_un_article_cite_dans_les_deux_listes_ne_donne_qu_une_ligne(): void {
        $this->sejour( 'NON_CONFIRME' );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->update_sejour( 1, [
            'supplements'          => [ [ 'config_item_id' => 7, 'quantite' => 2 ], [ 'config_item_id' => '5', 'quantite' => 1 ], [ 'config_item_id' => 5, 'quantite' => 3 ] ],
            'deja_membre_item_ids' => [ 7, '7', 5 ],
        ] );

        $this->assertSame( [ 7, 5 ], array_column( $this->creees, 'config_item_id' ) );
        $this->assertSame( [ 0, 3 ], array_column( $this->creees, 'quantite' ) );
    }

    public function test_la_modification_remplace_les_supplements_sans_changer_le_prix_retenu(): void {
        $this->sejour( 'NON_CONFIRME' );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [
            [ 'id' => 30, 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => 5, 'prix_unitaire' => '0.40' ],
            [ 'id' => 31, 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => 8, 'prix_unitaire' => '3.00' ],
            [ 'id' => 32, 'type_ligne' => 'LIBRE', 'config_item_id' => null, 'prix_unitaire' => '9.00' ],
        ] );
        // Ni l'article désactivé ni la saisie libre ne sont touchés.
        $this->ligne_repo->shouldReceive( 'delete' )->once()->with( 30 );

        $this->service->update_sejour( 1, [
            'supplements'          => [ [ 'config_item_id' => 5, 'quantite' => 10 ] ],
            'deja_membre_item_ids' => [ 7 ],
        ] );

        $this->assertSame( [ 0, 10 ], array_column( $this->creees, 'quantite' ) );
        $this->assertSame( [ 0.0, 4.0 ], array_column( $this->creees, 'prix_total' ) );
    }

    public function test_une_liste_absente_ne_supprime_pas_ses_lignes(): void {
        $this->sejour( 'NON_CONFIRME' );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( [
            [ 'id' => 30, 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => 5, 'prix_unitaire' => '0.50' ],
            [ 'id' => 33, 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => 7, 'prix_unitaire' => '15.00' ],
        ] );
        $this->ligne_repo->shouldReceive( 'delete' )->once()->with( 30 );

        $this->service->update_sejour( 1, [ 'supplements' => [] ] );

        $this->assertSame( [], $this->creees );
    }

    public function test_les_supplements_prevus_sont_figes_apres_confirmation(): void {
        $this->sejour( 'PLANIFIE' );
        $this->sejour_repo->shouldNotReceive( 'update' );
        $this->ligne_repo->shouldNotReceive( 'delete' );

        $this->expectException( ConflictException::class );
        $this->service->update_sejour( 1, [ 'notes' => 'x', 'supplements' => [] ] );
    }

    public function test_une_categorie_conservee_garde_son_nom_et_son_prix(): void {
        $this->sejour( 'NON_CONFIRME' );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn(
            [ [ 'id' => 10, 'tarif_personne_id' => 1, 'nom_snapshot' => 'Extérieur', 'prix_nuit_snapshot' => '16.00' ] ]
        );
        $this->tarif_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( [ 'id' => 1, 'nom' => 'Renommé', 'prix_nuit' => 18.0 ] );
        $this->tarif_repo->shouldReceive( 'find_by_id' )->with( 2 )->andReturn( [ 'id' => 2, 'nom' => 'Membre', 'prix_nuit' => 12.0 ] );
        $this->categorie_repo->shouldReceive( 'delete_by_sejour' );
        $categories = [];
        $this->categorie_repo->shouldReceive( 'create' )->andReturnUsing( function ( array $c ) use ( &$categories ): int {
            $categories[] = [ $c['nom_snapshot'], (float) $c['prix_nuit_snapshot'] ];
            return 1;
        } );

        $this->service->update_sejour( 1, [ 'categories' => [ [ 'tarif_personne_id' => 1 ], [ 'tarif_personne_id' => 2 ] ] ] );

        $this->assertSame( [ [ 'Extérieur', 16.0 ], [ 'Membre', 12.0 ] ], $categories );
    }
}
