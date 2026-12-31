<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Service\FactureCalculService;
use Locagest\Tests\Unit\LocagestUnitTestCase;

/**
 * Tests de FactureCalculService — pure PHP, aucun mock nécessaire.
 * Valide les règles métier §4.1 (hébergement), §4.2 (énergie), §4.3 (taxe de séjour).
 */
class FactureCalculServiceTest extends LocagestUnitTestCase {

    private FactureCalculService $service;

    protected function setUp(): void {
        parent::setUp();
        $this->service = new FactureCalculService();
    }

    // ── §4.1 Hébergement ─────────────────────────────────────────────────────────

    private function cat( int $id, float $prix, string $nom = 'Extérieur' ): array {
        return [ 'id' => $id, 'tarif_personne_id' => $id, 'nom_snapshot' => $nom, 'prix_nuit_snapshot' => $prix ];
    }

    /** @param array ...$nuits effectifs par id de catégorie, une entrée par nuit */
    private function nuits( array ...$nuits ): array {
        return array_map( fn( $i, $e ) => [ 'date' => sprintf( '2027-01-%02d', $i + 2 ), 'effectifs' => $e ], array_keys( $nuits ), $nuits );
    }

    /** Exemple de la spec : 35 puis 47 personnes → forfait 40 la nuit 1, 47 réelles la nuit 2. */
    public function test_hebergement_minimum_applique_nuit_par_nuit(): void {
        $lignes = $this->service->calculer_hebergement( [ $this->cat( 1, 18.0 ) ], $this->nuits( [ 1 => 35 ], [ 1 => 47 ] ), 40, 1 );

        $this->assertSame( [ 720.0, 846.0 ], array_column( $lignes, 'prix_total' ) );
        $this->assertSame( [ true, false ], array_column( $lignes, 'forfait_applique' ) );
        $this->assertSame( 'Nuit du 02/01/2027 – forfait 40 personnes (35 présentes)', $lignes[0]['libelle'] );
        $this->assertSame( 'Nuit du 03/01/2027 – 47 personnes', $lignes[1]['libelle'] );
    }

    public function test_hebergement_exactement_au_min_pas_de_forfait(): void {
        $lignes = $this->service->calculer_hebergement( [ $this->cat( 1, 18.0 ) ], $this->nuits( [ 1 => 40 ] ), 40, 1 );

        $this->assertFalse( $lignes[0]['forfait_applique'] );
        $this->assertSame( 720.0, $lignes[0]['prix_total'] );
    }

    public function test_hebergement_multi_categories_reel(): void {
        $categories = [ $this->cat( 1, 18.0 ), $this->cat( 2, 15.0, 'Membres' ) ];

        $lignes = $this->service->calculer_hebergement( $categories, $this->nuits( [ 1 => 30, 2 => 20 ] ), 40, 1 );

        $this->assertSame( 840.0, $lignes[0]['prix_total'] );
    }

    /** Le prix du forfait vient de la catégorie de référence. */
    public function test_hebergement_forfait_prix_de_reference(): void {
        $categories = [ $this->cat( 1, 18.0 ), $this->cat( 2, 15.0, 'Membres' ) ];

        $lignes = $this->service->calculer_hebergement( $categories, $this->nuits( [ 1 => 5, 2 => 5 ] ), 40, 2 );

        $this->assertSame( 600.0, $lignes[0]['prix_total'] );
    }

    /** §4.1 bis : la présence journée ne compte pas dans le minimum. */
    public function test_hebergement_ignore_la_presence_journee(): void {
        $categories = [ $this->cat( 1, 18.0 ), $this->cat( 4, 8.0, 'Présence journée sans nuitée (par jour)' ) ];

        $lignes = $this->service->calculer_hebergement( $categories, $this->nuits( [ 1 => 35, 4 => 10 ] ), 40, 1 );

        $this->assertSame( 720.0, $lignes[0]['prix_total'] );
        $this->assertStringContainsString( '(35 présentes)', $lignes[0]['libelle'] );
    }

    /** Une ligne par jour, jamais multipliée par le nombre de nuits. */
    public function test_presence_journee_une_ligne_par_jour(): void {
        $categories = [ $this->cat( 1, 18.0 ), $this->cat( 4, 8.0, 'Présence journée sans nuitée (par jour)' ) ];
        $journees   = [
            [ 'date' => '2027-01-02', 'categories' => [ [ 'id' => 4, 'nb' => 5 ] ] ],
            [ 'date' => '2027-01-03', 'categories' => [ [ 'id' => 4, 'nb' => 0 ] ] ],
        ];

        $lignes = $this->service->calculer_presence_journee( $categories, $journees );

        $this->assertCount( 1, $lignes );
        $this->assertSame( 40.0, $lignes[0]['prix_total'] );
        $this->assertSame( 'Présence journée du 02/01/2027 – 5 personne(s)', $lignes[0]['libelle'] );
    }

    /** Une nuit non saisie vaut zéro personne. */
    public function test_nuits_du_sejour_completees(): void {
        $sejour = [ 'date_debut' => '2027-01-02', 'nb_nuits' => 2, 'effectifs' => [
            'nuits' => [ [ 'date' => '2027-01-03', 'categories' => [ [ 'id' => 1, 'nb' => 12 ] ] ] ],
        ] ];

        $this->assertSame( [
            [ 'date' => '2027-01-02', 'effectifs' => [] ],
            [ 'date' => '2027-01-03', 'effectifs' => [ 1 => 12 ] ],
        ], FactureCalculService::nuits( $sejour ) );
    }

    // ── §4.2 Énergie ─────────────────────────────────────────────────────────────

    /** Séjour 2 nuits, seuil 2 → min(2,2)×80 = 160€ */
    public function test_energie_nb_nuits_egal_seuil(): void {
        $result = $this->service->calculer_energie( nb_nuits: 2, energie_nb_nuits: 2, energie_prix_nuit: 80.0 );

        $this->assertSame( 160.0, $result['prix_total'] );
        $this->assertSame( 2.0,   $result['quantite'] );
        $this->assertSame( 80.0,  $result['prix_unitaire'] );
    }

    /** Séjour 1 nuit, seuil 2 → min(1,2)×80 = 80€ */
    public function test_energie_nb_nuits_sous_seuil(): void {
        $result = $this->service->calculer_energie( nb_nuits: 1, energie_nb_nuits: 2, energie_prix_nuit: 80.0 );

        $this->assertSame( 80.0, $result['prix_total'] );
        $this->assertSame( 1.0,  $result['quantite'] );
    }

    /** Séjour 5 nuits, seuil 2 → plafonné à min(5,2)×80 = 160€ */
    public function test_energie_plafonnee_au_seuil(): void {
        $result = $this->service->calculer_energie( nb_nuits: 5, energie_nb_nuits: 2, energie_prix_nuit: 80.0 );

        $this->assertSame( 160.0, $result['prix_total'] );
        $this->assertSame( 2.0,   $result['quantite'] );
    }

    /** Prix fractionnaire : arrondi à 2 décimales */
    public function test_energie_arrondi(): void {
        $result = $this->service->calculer_energie( nb_nuits: 3, energie_nb_nuits: 3, energie_prix_nuit: 33.33 );

        $this->assertSame( 99.99, $result['prix_total'] );
    }

    // ── §4.3 Taxe de séjour ───────────────────────────────────────────────────────

    /** Exemple de la spec : 35 + 47 = 82 nuitées adultes à 0,88 € */
    public function test_taxe_sur_les_nuitees_reelles(): void {
        $result = $this->service->calculer_taxe( 82, 0.88 );

        $this->assertSame( 72.16, $result['prix_total'] );
        $this->assertSame( 82.0, $result['quantite'] );
        $this->assertStringContainsString( '82', $result['libelle'] );
    }

    public function test_taxe_zero_adultes(): void {
        $this->assertSame( 0.0, $this->service->calculer_taxe( 0, 0.88 )['prix_total'] );
    }

    public function test_taxe_enfants_exoneres(): void {
        $this->assertSame( 0.0, $this->service->calculer_taxe_enfants( 12, 0.0 )['prix_total'] );
    }
}
