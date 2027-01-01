<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Repository\LocataireRepository;
use Locagest\Repository\SejourRepository;

/** Recherche et numéros de la liste « Séjours et factures ». */
class SejourRechercheTest extends LocagestIntegrationTestCase {

    private SejourRepository $repo;
    private int $ramblers;
    private int $chorale;

    protected function setUp(): void {
        parent::setUp();
        self::$wpdb->query( 'TRUNCATE TABLE ' . self::$wpdb->prefix . 'locagest_bon_reservation' );
        $this->repo     = new SejourRepository();
        $this->ramblers = $this->sejour( 'Jean Dupont', 'jean@ramblers.test', '2027-03-05', '2027-03-07', 'Anniversaire' );
        $this->chorale  = $this->sejour( 'Marie Martin', 'marie@chorale.test', '2027-04-02', '2027-04-04', 'Répétition' );

        foreach ( [ 'BR-2027-001', 'BR-2027-002' ] as $numero ) {
            self::$wpdb->insert( self::$wpdb->prefix . 'locagest_bon_reservation', [
                'sejour_id'       => $this->ramblers,
                'numero'          => $numero,
                'date_generation' => '2027-01-02 10:00:00',
                'montant_acompte' => 100,
                'pdf_path'        => "bons/$numero.pdf",
                'user_id'         => 1,
            ] );
        }
    }

    private function sejour( string $nom, string $email, string $debut, string $fin, string $objet ): int {
        return $this->repo->create( [
            'locataire_id'        => ( new LocataireRepository() )->upsert_by_email( $nom, $email ),
            'date_debut'          => $debut,
            'date_fin'            => $fin,
            'nb_nuits'            => 2,
            'statut'              => 'NON_CONFIRME',
            'min_personnes_total' => 40,
            'objet_sejour'        => $objet,
        ] );
    }

    private function trouves( ?string $recherche, ?string $date = null ): array {
        $resultat = $this->repo->find_paginated( null, 0, 20, false, 'ASC', $recherche, $date );
        $this->assertSame( count( $resultat['items'] ), $resultat['total'] );
        return array_map( 'intval', array_column( $resultat['items'], 'id' ) );
    }

    public function test_recherche_par_locataire_objet_numero_et_date(): void {
        $this->assertSame( [ $this->ramblers ], $this->trouves( 'dupont' ) );
        $this->assertSame( [ $this->chorale ], $this->trouves( 'marie@chorale' ) );
        $this->assertSame( [ $this->chorale ], $this->trouves( 'Répét' ) );
        // Un bon remplacé permet encore de retrouver le séjour
        $this->assertSame( [ $this->ramblers ], $this->trouves( 'BR-2027-001' ) );
        $this->assertSame( [ $this->ramblers ], $this->trouves( null, '2027-03-06' ) );
        $this->assertSame( [], $this->trouves( 'dupont', '2027-04-03' ) );
        $this->assertSame( [], $this->trouves( '%inconnu_' ) );
    }

    public function test_chevauchements_tolerent_la_rotation(): void {
        $ids = fn( string $debut, string $fin, int $exclure = 0 ) => array_map(
            'intval', array_column( $this->repo->find_chevauchements( $debut, $fin, $exclure ), 'id' )
        );

        $this->assertSame( [ $this->ramblers ], $ids( '2027-03-06', '2027-03-08' ) );
        $this->assertSame( [], $ids( '2027-03-07', '2027-03-09' ) );
        $this->assertSame( [], $ids( '2027-03-06', '2027-03-08', $this->ramblers ) );

        $journee = $this->sejour( 'Paul', 'paul@test.fr', '2027-05-01', '2027-05-01', 'Journée' );
        $this->assertSame( [ $journee ], $ids( '2027-05-01', '2027-05-01' ) );
    }

    public function test_statistiques_sans_facture(): void {
        $lignes = $this->repo->find_pour_statistiques( '2027-04-01' );
        $this->assertSame( [ $this->chorale ], array_map( 'intval', array_column( $lignes, 'id' ) ) );
        $this->assertNull( $lignes[0]['montant_facture'] );
    }

    public function test_la_liste_porte_le_numero_du_dernier_bon(): void {
        $this->assertSame( 'BR-2027-002', $this->repo->find_by_id( $this->ramblers )['bon_numero'] );
        $this->assertNull( $this->repo->find_by_id( $this->chorale )['bon_numero'] );
    }
}
