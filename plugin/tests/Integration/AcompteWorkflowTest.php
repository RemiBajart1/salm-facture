<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Repository\BonReservationRepository;
use Locagest\Repository\PaiementRepository;
use Locagest\Service\AcompteService;
use Locagest\Utils\Exceptions\ConflictException;

/** Facture d'acompte → correction → facture finale : l'acompte n'est compté qu'une fois. */
class AcompteWorkflowTest extends LocagestIntegrationTestCase {

    public function test_acompte_corrige_puis_deduit_de_la_facture(): void {
        $plugin   = $this->make_plugin();
        $sejours  = $plugin->sejour_service();
        $factures = $plugin->facture_service();
        $acomptes = $this->acompte_service();
        $sejour   = $this->sejour_saisi();
        $id       = (int) $sejour['id'];

        $acomptes->enregistrer( $id, $this->saisie_acompte( 300 ), [], false, false );
        $this->assertFalse( $factures->est_facture( $id ) );
        $sejours->check_facture_not_locked( $id );
        $acomptes->enregistrer( $id, $this->saisie_acompte( 500 ), [], true, false );

        $finale = $factures->generer( $id, envoyer_email: false );

        // Forfait 40 × 18 € × 2 nuits + énergie 160 € + taxe 22 × 2 × 1 €, moins l'acompte
        $this->assertSame( 1144.0, (float) $finale['montant_total'] );
        $this->assertSame( 'EMISE', $finale['statut'] );
        $this->assertSame( 1144.0, $factures->get_by_sejour( $id )['solde'] );

        $historique = $factures->historique( $id );
        $this->assertSame( [ 'ACOMPTE', 'ACOMPTE', 'FACTURE' ], array_column( $historique, 'type' ) );
        $this->assertSame( $historique[1]['numero'], $historique[0]['remplacee_par'] );

        $reglee = $factures->regler( $id, [ 'mode' => 'ESPECES' ], envoyer_email: false );
        $this->assertSame( 'PAYEE', $reglee['statut'] );
        $this->assertSame( 0.0, $factures->get_by_sejour( $id )['solde'] );

        $this->expectException( ConflictException::class );
        $acomptes->supprimer( $id, true );
    }

    public function test_annulation_sans_frais_rend_l_acompte(): void {
        $factures = $this->make_plugin()->facture_service();
        $sejour   = $this->sejour_saisi();
        $id       = (int) $sejour['id'];
        $this->acompte_service()->enregistrer( $id, $this->saisie_acompte( 300 ), [], false, false );

        $factures->annuler( $id, 'SANS_FRAIS', false, false );

        $historique = $factures->historique( $id );
        $this->assertSame( [ 'ACOMPTE', 'AVOIR' ], array_column( $historique, 'type' ) );
        $this->assertSame( 'EMISE', $historique[1]['statut'] );
        $this->assertSame( -300.0, (float) $historique[1]['montant_total'] );
    }

    public function test_annuler_une_demande_rend_l_acompte_par_un_avoir(): void {
        $plugin = $this->make_plugin();
        $sejour = $plugin->sejour_service()->creer( [
            'date_debut' => '2025-07-11', 'date_fin' => '2025-07-13',
            'categories' => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 40 ] ], 'tarif_forfait_categorie_id' => 1,
        ] );
        $id = (int) $sejour['id'];
        $this->acompte_service()->enregistrer( $id, $this->saisie_acompte( 300 ), [], false, false );

        $avoir = $plugin->facture_service()->annuler( $id, 'SANS_FRAIS', false, false );

        $this->assertSame( -300.0, (float) $avoir['montant_total'] );
        $detail = $plugin->sejour_service()->get_detail( $id );
        $this->assertSame( 'ANNULE', $detail['statut'] );
        $this->assertTrue( ! empty( $detail['annule_non_confirme'] ) );
    }

    public function test_acompte_superieur_aux_frais_avoir_rembourse_par_le_tresorier(): void {
        $factures = $this->make_plugin()->facture_service();
        $id       = (int) $this->sejour_saisi()['id'];
        // Frais d'annulation : acompte retenu, 50 % de 40 × 18 € × 2 nuits = 720 €
        $this->acompte_service()->enregistrer( $id, $this->saisie_acompte( 900 ), [], false, false );

        $avoir = $factures->annuler( $id, 'ACOMPTE', false, false );
        $this->assertSame( -180.0, (float) $avoir['montant_total'] );

        $factures->rembourser( $id, (int) $avoir['id'], [ 'mode' => 'VIREMENT', 'date_paiement' => '2025-07-01', 'reference' => 'FR76' ] );

        $dernier = $factures->historique( $id )[1];
        $this->assertSame( 'PAYEE', $dernier['statut'] );
        $this->assertTrue( $dernier['annulation'] );
        $this->assertSame( [ 'date' => '2025-07-01', 'mode' => 'VIREMENT' ], $dernier['remboursement'] );

        $this->expectException( ConflictException::class );
        $factures->annuler( $id, 'ACOMPTE', false, false );
    }

    public function test_annuler_apres_suppression_d_un_acompte_errone(): void {
        $factures = $this->make_plugin()->facture_service();
        $id       = (int) $this->sejour_saisi()['id'];
        $this->acompte_service()->enregistrer( $id, $this->saisie_acompte( 300 ), [], false, false );
        $this->acompte_service()->supprimer( $id, true );

        $facture = $factures->annuler( $id, 'ACOMPTE', false, false );

        $this->assertSame( 'FACTURE', $facture['type'] );
        $this->assertSame( 720.0, (float) $facture['montant_total'] );
        $this->assertSame( [ false, false, false ], array_column( $factures->historique( $id ), 'annulation' ) );
    }

    private function acompte_service(): AcompteService {
        $plugin = $this->make_plugin();
        $bons   = new \Locagest\Service\BonReservationService(
            new BonReservationRepository(),
            $plugin->sejour_service(),
            new \Locagest\Repository\ConfigSiteRepository(),
            new \Locagest\Repository\ConfigItemRepository(),
            new \Locagest\Repository\LigneSejourRepository(),
            $plugin->calcul_service(),
            new \Locagest\Service\BonPdfService(),
            new \Locagest\Service\FileService()
        );
        return new AcompteService( new PaiementRepository(), $plugin->facture_service(), $bons, new \Locagest\Service\FileService() );
    }

    private function sejour_saisi(): array {
        $sejours = $this->make_plugin()->sejour_service();
        $sejour  = $sejours->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-13',
            'locataire'                  => [ 'nom' => 'Test', 'email' => 'test@locagest.fr' ],
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 40 ] ],
            'tarif_forfait_categorie_id' => 1,
            'min_personnes_total'        => 40,
        ] );
        $sejours->confirmer( (int) $sejour['id'] );
        return $sejours->update_personnes( (int) $sejour['id'], $this->saisie( $sejour, 25, 22 ) );
    }

    private function saisie_acompte( float $montant ): array {
        return [ 'montant' => $montant, 'mode' => 'CHEQUE', 'date_paiement' => '2025-06-01' ];
    }


    /** Mêmes effectifs chaque nuit, sur la première catégorie ; le reste des personnes est des enfants. */
    private function saisie( array $sejour, int $nb, int $adultes ): array {
        $nuits = \Locagest\Service\FactureCalculService::nuits( $sejour );
        return [ 'nuits' => array_map( fn( $n ) => [
            'date'       => $n['date'],
            'nb_adultes' => $adultes,
            'nb_enfants' => $nb - $adultes,
            'categories' => [ [ 'id' => $sejour['categories'][0]['id'], 'nb' => $nb ] ],
        ], $nuits ) ];
    }
}
