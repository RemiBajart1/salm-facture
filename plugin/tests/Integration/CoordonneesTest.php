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

        $sejours->update_coordonnees( $id, [ 'adresse' => '2 rue Neuve', 'code_postal' => '67130', 'ville' => 'Grandfontaine' ] );

        $nuits = \Locagest\Service\FactureCalculService::nuits( $sejours->get_detail( $id ) );
        $cat   = $sejours->get_detail( $id )['categories'][0]['id'];
        $sejours->update_personnes( $id, [ 'nuits' => array_map( fn( $n ) => [
            'date' => $n['date'], 'nb_adultes' => 40, 'nb_enfants' => 0, 'categories' => [ [ 'id' => $cat, 'nb' => 40 ] ],
        ], $nuits ) ] );
        $facture = $plugin->facture_service()->generer( $id, envoyer_email: false );
        $this->assertSame( "2 rue Neuve\n67130 Grandfontaine", $facture['locataire_adresse_snapshot'] );

        $this->expectException( ImmuabiliteFactureException::class );
        $sejours->update_coordonnees( $id, [ 'adresse' => '3 rue Autre' ] );
    }

    public function test_reserver_pour_un_locataire_connu_ne_vide_pas_sa_fiche(): void {
        $fiche = [ 'nom' => 'Exemple', 'email' => 'connu@example.test' ];
        $this->sejour( $fiche + [ 'telephone' => '06 12 34 56 78', 'adresse' => '1 rue Ancienne', 'code_postal' => '67000', 'ville' => 'Strasbourg' ] );
        $id      = $this->sejour( $fiche + [ 'adresse' => '', 'ville' => 'Schiltigheim' ] );
        $sejours = $this->make_plugin()->sejour_service();

        $detail = $sejours->get_detail( $id );
        $this->assertSame(
            [ '06 12 34 56 78', '1 rue Ancienne', '67000', 'Schiltigheim' ],
            [ $detail['locataire_telephone_snapshot'], $detail['locataire_adresse_snapshot'], $detail['locataire_code_postal_snapshot'], $detail['locataire_ville_snapshot'] ]
        );

        // En modification, un champ envoyé vide l'efface ; un champ absent reste.
        $detail = $sejours->update_sejour( $id, [ 'locataire' => $fiche + [ 'telephone' => '' ] ] );
        $this->assertSame( '', $detail['locataire_telephone_snapshot'] );
        $this->assertSame( '1 rue Ancienne', $detail['locataire_adresse_snapshot'] );
    }

    public function test_une_adresse_corrigee_sur_la_facture_remplace_aussi_la_localite(): void {
        $plugin  = $this->make_plugin();
        $id      = $this->sejour( [ 'nom' => 'Exemple', 'email' => 'correction@example.test', 'adresse' => '1 rue Ancienne', 'code_postal' => '67000', 'ville' => 'Strasbourg' ] );
        $sejours = $plugin->sejour_service();
        $nuits   = \Locagest\Service\FactureCalculService::nuits( $sejours->get_detail( $id ) );
        $cat     = $sejours->get_detail( $id )['categories'][0]['id'];
        $sejours->update_personnes( $id, [ 'nuits' => array_map( fn( $n ) => [
            'date' => $n['date'], 'nb_adultes' => 40, 'nb_enfants' => 0, 'categories' => [ [ 'id' => $cat, 'nb' => 40 ] ],
        ], $nuits ) ] );
        $plugin->facture_service()->generer( $id, envoyer_email: false );
        $plugin->facture_service()->ouvrir_correction( $id, true );

        $facture = $plugin->facture_service()->generer( $id, false, true, null, [ 'adresse' => "3 rue Autre\n67130 Grandfontaine" ] );

        $this->assertSame( "3 rue Autre\n67130 Grandfontaine", $facture['locataire_adresse_snapshot'] );
        $this->assertSame( '', $sejours->get_detail( $id )['locataire_ville_snapshot'] );
    }

    public function test_code_postal_ville_et_telephone_sont_enregistres_et_imprimes(): void {
        $id      = $this->sejour( [ 'nom' => 'Exemple', 'email' => 'localite@example.test', 'code_postal' => '67000', 'ville' => 'Strasbourg' ] );
        $sejours = $this->make_plugin()->sejour_service();
        $this->assertSame( 'Strasbourg', $sejours->get_detail( $id )['locataire_ville_snapshot'] );

        $detail = $sejours->update_coordonnees( $id, [ 'adresse' => '2 rue Neuve', 'code_postal' => ' 67130 ', 'ville' => 'Grandfontaine', 'telephone' => '06 12 34 56 78' ] );
        $this->assertSame( '67130', $detail['locataire_code_postal_snapshot'] );
        $this->assertSame( '06 12 34 56 78', $detail['locataire_telephone_snapshot'] );

        // Un champ absent de la saisie n'est pas effacé.
        $detail = $sejours->update_coordonnees( $id, [ 'adresse' => '2 rue Neuve' ] );
        $this->assertSame( 'Grandfontaine', $detail['locataire_ville_snapshot'] );
        $this->assertSame(
            "2 rue Neuve\n67130 Grandfontaine",
            \Locagest\Utils\Coordonnees::adresse_complete( '2 rue Neuve', $detail['locataire_code_postal_snapshot'], $detail['locataire_ville_snapshot'] )
        );

        $this->expectException( InvalidInputException::class );
        $sejours->update_coordonnees( $id, [ 'adresse' => '', 'code_postal' => str_repeat( '1', 11 ) ] );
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
