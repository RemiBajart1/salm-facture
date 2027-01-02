<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;

/** L'adresse de facturation se saisit avant la facture, qui la fige. */
class CoordonneesTest extends LocagestIntegrationTestCase {

    private function sejour( array $locataire ): int {
        return (int) $this->make_plugin()->sejour_service()->creer( [
            'date_debut'                 => '2027-03-05',
            'date_fin'                   => '2027-03-07',
            'locataire'                  => $locataire,
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 40 ] ],
            'tarif_forfait_categorie_id' => 1,
        ] )['id'];
    }

    public function test_l_adresse_saisie_figure_sur_la_facture_puis_se_verrouille(): void {
        $plugin = $this->make_plugin();
        $id     = $this->sejour( [ 'nom' => 'Exemple', 'email' => 'coordonnees@example.test' ] );
        $sejours = $plugin->sejour_service();

        $this->assertSame( '', $sejours->update_coordonnees( $id, [ 'adresse' => '  ' ] )['locataire_adresse_snapshot'] );
        $this->assertSame( '2 rue Neuve', $sejours->update_coordonnees( $id, [ 'adresse' => ' 2 rue Neuve ' ] )['locataire_adresse_snapshot'] );

        $nuits = \Locagest\Service\FactureCalculService::nuits( $sejours->get_detail( $id ) );
        $cat   = $sejours->get_detail( $id )['categories'][0]['id'];
        $sejours->update_personnes( $id, [ 'nuits' => array_map( fn( $n ) => [
            'date' => $n['date'], 'nb_adultes' => 40, 'nb_enfants' => 0, 'categories' => [ [ 'id' => $cat, 'nb' => 40 ] ],
        ], $nuits ) ] );
        $facture = $plugin->facture_service()->generer( $id, envoyer_email: false );
        $this->assertSame( '2 rue Neuve', $facture['locataire_adresse_snapshot'] );

        $this->expectException( ImmuabiliteFactureException::class );
        $sejours->update_coordonnees( $id, [ 'adresse' => '3 rue Autre' ] );
    }

    public function test_une_adresse_qui_n_est_pas_un_texte_court_est_refusee(): void {
        $id      = $this->sejour( [ 'nom' => 'Exemple', 'email' => 'refus@example.test' ] );
        $sejours = $this->make_plugin()->sejour_service();

        foreach ( [ [], [ 'adresse' => [ 'rue' ] ], [ 'adresse' => str_repeat( 'a', 501 ) ] ] as $saisie ) {
            try {
                $sejours->update_coordonnees( $id, $saisie );
                $this->fail( 'Saisie acceptée.' );
            } catch ( InvalidInputException $e ) {
                $this->assertStringContainsString( 'adresse', $e->getMessage() );
            }
        }
    }

    public function test_sans_locataire_enregistre_la_saisie_est_refusee(): void {
        $id = $this->sejour( [] );

        $this->expectException( InvalidInputException::class );
        $this->make_plugin()->sejour_service()->update_coordonnees( $id, [ 'adresse' => '2 rue Neuve' ] );
    }
}
