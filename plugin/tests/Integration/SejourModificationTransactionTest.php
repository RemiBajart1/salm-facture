<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Service\SejourService;
use Locagest\Utils\Exceptions\NotFoundException;

/** Une création ou une modification de séjour en échec ne laisse aucune écriture partielle. */
class SejourModificationTransactionTest extends LocagestIntegrationTestCase {

    private SejourService $service;
    private int $sejour_id;
    private int $item_id;

    protected function setUp(): void {
        parent::setUp();
        self::$wpdb->insert( self::$wpdb->prefix . 'locagest_config_item', [
            'libelle' => 'Location de verres', 'categorie' => 'LOCATION', 'prix_unitaire' => 0.5,
            'unite' => 'UNITE', 'actif' => 1, 'obligatoire' => 0,
        ] );
        $this->item_id   = (int) self::$wpdb->insert_id;
        $this->service   = $this->make_plugin()->sejour_service();
        $this->sejour_id = (int) $this->service->creer( [
            'date_debut'  => '2027-03-05',
            'date_fin'    => '2027-03-07',
            'notes'       => 'avant',
            'categories'  => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 30 ] ],
            'supplements' => [ [ 'config_item_id' => $this->item_id, 'quantite' => 12 ] ],
        ] )['id'];
    }

    private function compter( string $table ): int {
        return (int) self::$wpdb->get_var( self::$wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::$wpdb->prefix . "locagest_$table WHERE sejour_id = %d",
            $this->sejour_id
        ) );
    }

    private function assert_sejour_intact(): void {
        $this->assertSame( 'avant', $this->service->get_detail( $this->sejour_id )['notes'] );
        $this->assertSame( 1, $this->compter( 'sejour_categorie' ) );
        $this->assertSame( 1, $this->compter( 'ligne_sejour' ) );
    }

    public function test_un_tarif_introuvable_annule_toute_la_modification(): void {
        try {
            $this->service->update_sejour( $this->sejour_id, [
                'notes'      => 'après',
                'categories' => [ [ 'tarif_personne_id' => 1 ], [ 'tarif_personne_id' => 999 ] ],
            ] );
            $this->fail( 'Exception attendue' );
        } catch ( NotFoundException ) {
            $this->assert_sejour_intact();
        }
    }

    /** Exécute l'action alors que toute insertion de ligne de séjour échoue. */
    private function avec_lignes_en_panne( callable $action ): void {
        $saboter = fn( string $sql ) => str_starts_with( $sql, 'INSERT INTO `' . self::$wpdb->prefix . 'locagest_ligne_sejour`' )
            ? 'INSERT INTO table_inexistante VALUES (1)'
            : $sql;
        add_filter( 'query', $saboter );
        $affichage = self::$wpdb->suppress_errors( true );

        try {
            $action();
        } finally {
            remove_filter( 'query', $saboter );
            self::$wpdb->suppress_errors( $affichage );
        }
    }

    public function test_un_echec_en_recreant_les_supplements_les_conserve(): void {
        // La suppression passe, la recréation échoue.
        $this->avec_lignes_en_panne( function (): void {
            try {
                $this->service->update_sejour( $this->sejour_id, [
                    'notes'       => 'après',
                    'supplements' => [ [ 'config_item_id' => $this->item_id, 'quantite' => 20 ] ],
                ] );
                $this->fail( 'Exception attendue' );
            } catch ( \RuntimeException ) {
                $this->assert_sejour_intact();
            }
        } );
    }

    public function test_un_echec_a_la_creation_ne_laisse_rien(): void {
        $tables  = [ 'locataire', 'sejour', 'sejour_categorie', 'ligne_sejour' ];
        $compter = fn() => array_map(
            fn( $table ) => (int) self::$wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::$wpdb->prefix . "locagest_$table" ),
            $tables
        );
        $avant = $compter();

        $this->avec_lignes_en_panne( function () use ( $compter, $avant ): void {
            try {
                $this->service->creer( [
                    'locataire'   => [ 'nom' => 'Nouveau', 'email' => 'nouveau@test.fr' ],
                    'date_debut'  => '2027-04-02',
                    'date_fin'    => '2027-04-04',
                    'categories'  => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 30 ] ],
                    'supplements' => [ [ 'config_item_id' => $this->item_id, 'quantite' => 5 ] ],
                ] );
                $this->fail( 'Exception attendue' );
            } catch ( \RuntimeException ) {
                $this->assertSame( $avant, $compter() );
            }
        } );
    }
}
