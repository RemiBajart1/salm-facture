<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Repository\PaiementRepository;
use Locagest\Utils\Exceptions\ConflictException;

/** Lien → checkout → confirmation par HelloAsso (simulé) → facture. */
class PaiementCbWorkflowTest extends LocagestIntegrationTestCase {

    private array $creations = [];
    private bool  $paye      = false;
    private int   $centimes  = 0;

    protected function setUp(): void {
        parent::setUp();
        foreach ( [ 'ORGANISATION' => 'ucjg-test', 'CLIENT_ID' => 'id', 'CLIENT_SECRET' => 'secret' ] as $nom => $valeur ) {
            if ( ! defined( "LOCAGEST_HELLOASSO_$nom" ) ) define( "LOCAGEST_HELLOASSO_$nom", $valeur );
        }
        delete_option( 'locagest_helloasso_jetons' );
        add_filter( 'pre_http_request', [ $this, 'helloasso' ], 10, 3 );
    }

    protected function tearDown(): void {
        remove_filter( 'pre_http_request', [ $this, 'helloasso' ] );
        parent::tearDown();
    }

    public function helloasso( $pre, array $args, string $url ): array {
        if ( str_ends_with( $url, '/oauth2/token' ) ) {
            $corps = [ 'access_token' => 'jeton', 'refresh_token' => 'suivant', 'expires_in' => 1799 ];
        } elseif ( $args['method'] === 'POST' ) {
            $this->creations[] = json_decode( $args['body'], true );
            $this->centimes    = end( $this->creations )['totalAmount'];
            $corps             = [ 'id' => count( $this->creations ), 'redirectUrl' => 'https://www.helloasso.com/payer/' . count( $this->creations ) ];
        } else {
            $corps = $this->paye
                ? [ 'order' => [ 'payments' => [ [ 'id' => 900 + count( $this->creations ), 'amount' => $this->centimes, 'state' => 'Authorized' ] ] ] ]
                : [ 'id' => 1 ];
        }
        return [ 'response' => [ 'code' => 200 ], 'body' => wp_json_encode( $corps ) ];
    }

    public function test_solde_paye_par_carte(): void {
        $plugin = $this->make_plugin();
        $cb     = $plugin->build_paiement_cb_service();
        $id     = $this->sejour_saisi( $plugin );
        $facture = $plugin->facture_service()->generer( $id, envoyer_email: false );
        $total   = (float) $facture['montant_total'];

        $demande = $cb->demander( $id, 'SOLDE', $total, 1 );
        $this->assertSame( $demande['jeton'], $cb->demander( $id, 'SOLDE', $total, 1 )['jeton'], 'Même lien pour le même montant' );

        $url = $cb->payer( $demande['jeton'], 'https://exemple.test/page' );
        $this->assertSame( $url, $cb->payer( $demande['jeton'], 'https://exemple.test/page' ), 'Checkout réutilisé' );
        $this->assertCount( 1, $this->creations );
        $this->assertSame( [ 'jeton' => $demande['jeton'] ], $this->creations[0]['metadata'] );
        $this->assertSame( $facture['numero'] . ' - Solde - séjour du 11/07/2025 au 13/07/2025', $this->creations[0]['itemName'] );

        $this->paye = true;
        $cb->notifier( $demande['jeton'] );
        $cb->notifier( $demande['jeton'] );

        $paiements = ( new PaiementRepository() )->find_by_sejour( $id );
        $this->assertCount( 1, $paiements, 'Deux notifications, un seul paiement' );
        $this->assertSame( 'CB', $paiements[0]['mode'] );
        $this->assertSame( 'PAYEE', $plugin->facture_service()->get_by_sejour( $id )['statut'] );
        $this->assertSame( 'REGLE', $cb->consulter( $demande['jeton'] )['etat'] );
        $this->assertNull( $cb->payer( $demande['jeton'], 'https://exemple.test/page' ) );

        $this->expectException( ConflictException::class );
        $cb->demander( $id, 'SOLDE', 1, 1 );
    }

    public function test_acompte_paye_en_deux_fois(): void {
        $plugin   = $this->make_plugin();
        $cb       = $plugin->build_paiement_cb_service();
        $factures = $plugin->facture_service();
        $id       = $this->sejour_saisi( $plugin );
        // Forfait 40 × 18 € × 2 nuits, acompte de 50 %.
        $premiere = $cb->demander( $id, 'ACOMPTE', 200, 1 );
        $cb->payer( $premiere['jeton'], 'https://exemple.test/page' );
        $this->assertSame( 'Acompte - séjour du 11/07/2025 au 13/07/2025', $this->creations[0]['itemName'] );
        $this->paye = true;
        $this->assertSame( 1, $cb->verifier( $id ) );
        $this->assertNull( $factures->acompte_en_vigueur( $id ), 'Somme demandée pas encore atteinte' );
        $this->assertSame( 'REGLE', $cb->consulter( $premiere['jeton'] )['etat'] );

        $this->paye = false;
        $seconde    = $cb->demander( $id, 'ACOMPTE', 520, 1 );
        $cb->payer( $seconde['jeton'], 'https://exemple.test/page' );
        $this->paye = true;
        $cb->verifier( $id );

        $this->assertSame( 720.0, (float) $factures->acompte_en_vigueur( $id )['montant_total'] );
        $this->assertSame( 'PAYEE', $factures->acompte_en_vigueur( $id )['statut'] );
    }

    public function test_la_facture_porte_un_lien_qui_paie_le_reste_du(): void {
        $plugin = $this->make_plugin();
        $cb     = $plugin->build_paiement_cb_service();
        $id     = $this->sejour_saisi( $plugin );
        $total  = (float) $plugin->facture_service()->generer( $id, envoyer_email: false )['montant_total'];

        $jeton = ( new \Locagest\Repository\PaiementCbRepository() )->demandes( $id )[0]['jeton'];
        $this->assertEquals( $total, $cb->consulter( $jeton )['montant'] );

        $partiel = $cb->demander( $id, 'SOLDE', 100, 1 );
        $cb->payer( $partiel['jeton'], 'https://exemple.test/page' );
        $this->paye = true;
        $cb->verifier( $id );

        $this->assertEquals( $total - 100, $cb->consulter( $jeton )['montant'], 'Le lien du document suit le reste dû' );
    }

    public function test_annuler_apres_un_acompte_partiel_par_carte_etablit_un_avoir(): void {
        $plugin = $this->make_plugin();
        $cb     = $plugin->build_paiement_cb_service();
        $id     = $this->sejour_saisi( $plugin );
        $demande = $cb->demander( $id, 'ACOMPTE', 200, 1 );
        $cb->payer( $demande['jeton'], 'https://exemple.test/page' );
        $this->paye = true;
        $cb->verifier( $id );

        $plugin->facture_service()->annuler( $id, 'SANS_FRAIS', false, false );

        $historique = $plugin->facture_service()->historique( $id );
        $this->assertSame( [ 'ACOMPTE', 'AVOIR' ], array_column( $historique, 'type' ) );
        $this->assertSame( -200.0, (float) $historique[1]['montant_total'] );
    }

    public function test_un_paiement_partiel_en_especes_laisse_la_facture_a_regler(): void {
        $plugin   = $this->make_plugin();
        $factures = $plugin->facture_service();
        $id       = $this->sejour_saisi( $plugin );
        $total    = (float) $factures->generer( $id, envoyer_email: false )['montant_total'];

        try {
            $factures->regler( $id, [ 'mode' => 'ESPECES', 'montant' => (string) ( $total + 1 ) ], envoyer_email: false );
            $this->fail( 'Un montant supérieur au solde doit être refusé' );
        } catch ( \Locagest\Utils\Exceptions\InvalidInputException $e ) {
            $this->assertStringContainsString( 'Indiquez un montant', $e->getMessage() );
        }

        $partielle = $factures->regler( $id, [ 'mode' => 'ESPECES', 'montant' => '100' ], envoyer_email: false );
        $this->assertSame( 'EMISE', $partielle['statut'] );
        $this->assertEquals( $total - 100, $factures->reste_du( $id ) );

        $this->assertSame( 'PAYEE', $factures->regler( $id, [ 'mode' => 'ESPECES' ], envoyer_email: false )['statut'] );
    }

    public function test_un_paiement_sur_un_sejour_annule_est_signale_au_tresorier(): void {
        $plugin = $this->make_plugin();
        $cb     = $plugin->build_paiement_cb_service();
        $id     = $this->sejour_saisi( $plugin );
        $demande = $cb->demander( $id, 'ACOMPTE', 200, 1 );
        $cb->payer( $demande['jeton'], 'https://exemple.test/page' );
        $plugin->facture_service()->annuler( $id, 'SANS_FRAIS', false, false );

        $tresorier = wp_insert_user( [ 'user_login' => 'tresorier_cb', 'user_pass' => wp_generate_password(), 'user_email' => 'tresorier-cb@exemple.test', 'role' => 'locagest_tresorier' ] );
        $envois    = [];
        $capture   = function ( $pre, array $mail ) use ( &$envois ) {
            $envois[] = $mail;
            return true;
        };
        add_filter( 'pre_wp_mail', $capture, 10, 2 );

        $this->paye = true;
        $cb->verifier( $id );

        remove_filter( 'pre_wp_mail', $capture );
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $tresorier );

        $this->assertCount( 1, $envois );
        $this->assertContains( 'tresorier-cb@exemple.test', (array) $envois[0]['to'] );
        $this->assertStringContainsString( 'annulé', $envois[0]['message'] );
    }

    public function test_un_avoir_se_rembourse_par_carte_avec_la_reference(): void {
        $plugin   = $this->make_plugin();
        $cb       = $plugin->build_paiement_cb_service();
        $factures = $plugin->facture_service();
        $id       = $this->sejour_saisi( $plugin );
        $demande  = $cb->demander( $id, 'ACOMPTE', 200, 1 );
        $cb->payer( $demande['jeton'], 'https://exemple.test/page' );
        $this->paye = true;
        $cb->verifier( $id );
        $factures->annuler( $id, 'SANS_FRAIS', false, false );
        $avoir = (int) $factures->historique( $id )[1]['id'];

        try {
            $factures->rembourser( $id, $avoir, [ 'mode' => 'CB', 'date_paiement' => current_time( 'Y-m-d' ) ] );
            $this->fail( 'La référence HelloAsso est obligatoire' );
        } catch ( \Locagest\Utils\Exceptions\InvalidInputException $e ) {
            $this->assertStringContainsString( 'référence', $e->getMessage() );
        }

        $factures->rembourser( $id, $avoir, [ 'mode' => 'CB', 'reference' => 'HA-REMB-1', 'date_paiement' => current_time( 'Y-m-d' ) ] );

        $this->assertSame( 'PAYEE', $factures->historique( $id )[1]['statut'] );
    }

    public function test_le_remboursement_par_carte_ne_depasse_pas_ce_qui_a_ete_paye_par_carte(): void {
        $plugin   = $this->make_plugin();
        $cb       = $plugin->build_paiement_cb_service();
        $factures = $plugin->facture_service();
        $id       = $this->sejour_saisi( $plugin );
        $total    = (float) $factures->generer( $id, envoyer_email: false )['montant_total'];
        $factures->regler( $id, [ 'mode' => 'ESPECES', 'montant' => (string) ( $total - 100 ) ], envoyer_email: false );
        $demande = $cb->demander( $id, 'SOLDE', 100, 1 );
        $cb->payer( $demande['jeton'], 'https://exemple.test/page' );
        $this->paye = true;
        $cb->verifier( $id );
        $factures->annuler( $id, 'SANS_FRAIS', false, false );
        $avoirs = array_values( array_filter( $factures->historique( $id ), fn( $d ) => $d['type'] === 'AVOIR' ) );

        $this->expectException( ConflictException::class );
        $this->expectExceptionMessage( 'payé par carte' );
        $factures->rembourser( $id, (int) $avoirs[0]['id'], [ 'mode' => 'CB', 'reference' => 'HA-REMB-2', 'date_paiement' => current_time( 'Y-m-d' ) ] );
    }

    private function sejour_saisi( \Locagest\Plugin $plugin ): int {
        $sejours = $plugin->sejour_service();
        $sejour  = $sejours->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-13',
            'locataire'                  => [ 'nom' => 'Test', 'email' => 'test@locagest.fr' ],
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 40 ] ],
            'tarif_forfait_categorie_id' => 1,
            'min_personnes_total'        => 40,
        ] );
        $id = (int) $sejour['id'];
        $sejours->confirmer( $id );
        $sejours->update_personnes( $id, [ 'nuits' => array_map( fn( $n ) => [
            'date'       => $n['date'],
            'nb_adultes' => 22,
            'nb_enfants' => 3,
            'categories' => [ [ 'id' => $sejour['categories'][0]['id'], 'nb' => 25 ] ],
        ], \Locagest\Service\FactureCalculService::nuits( $sejour ) ) ] );
        return $id;
    }
}
