<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Utils\Exceptions\ImmuabiliteFactureException;

/**
 * Tests d'intégration du workflow complet de facturation.
 * Séjour → effectifs → supplément → génération facture → paiement → PAYEE.
 *
 * Exécuter dans le container Docker :
 * docker exec salm-facture-wordpress-1 bash -c \
 *   "cd /var/www/html/wp-content/plugins/locagest && vendor/bin/phpunit -c phpunit-integration.xml"
 */
class FactureWorkflowTest extends LocagestIntegrationTestCase {

    // ── workflow complet ──────────────────────────────────────────────────────────

    public function test_workflow_complet(): void {
        $plugin          = $this->make_plugin();
        $sejour_service  = $plugin->sejour_service();
        $calcul_service  = $plugin->calcul_service();
        $facture_service = $plugin->facture_service();
        $paiement_service = $plugin->paiement_service();
        $suppl_service   = $plugin->supplement_service();

        // 1. Créer le séjour (25 exterieurs < 40 min → forfait)
        $sejour = $sejour_service->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-13',
            'locataire'                  => [ 'nom' => 'Test Locataire', 'email' => 'test@locagest.fr' ],
            'categories'                 => [
                [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 30 ],
            ],
            'tarif_forfait_categorie_id' => 1,
            'min_personnes_total'        => 40,
        ] );

        $this->assertSame( 'NON_CONFIRME', $sejour['statut'] );
        $this->assertCount( 1, $sejour['categories'] );

        // 2. Saisir les effectifs réels (25 personnes < 40 min)
        $sejour = $sejour_service->update_personnes( (int) $sejour['id'], $this->saisie( $sejour, 25, 22 ) );

        // nb_reelles totalise les nuitées : 25 personnes × nb_nuits
        $this->assertSame( 25 * (int) $sejour['nb_nuits'], (int) $sejour['categories'][0]['nb_reelles'] );

        // 3. Ajouter un supplément catalogue (casse assiette × 3 = 15€)
        $item_id = self::$wpdb->insert( self::$wpdb->prefix . 'locagest_config_item', [
            'libelle'       => 'Casse assiette',
            'categorie'     => 'CASSE',
            'prix_unitaire' => 5.00,
            'unite'         => 'UNITE',
            'actif'         => 1,
            'ordre'         => 1,
        ] );
        $item_id = self::$wpdb->insert_id;
        $ligne = $suppl_service->ajouter( (int) $sejour['id'], [
            'type'           => 'SUPPLEMENT',
            'config_item_id' => $item_id,
            'quantite'       => 3,
        ] );
        $this->assertSame( 15.0, (float) $ligne['prix_total'] );

        // 4. Établir la facture, puis la régler (sans envoi email en test)
        $emise = $facture_service->generer( (int) $sejour['id'], envoyer_email: false );

        $this->assertSame( 'EMISE', $emise['statut'] );
        $this->assertStringStartsWith( 'FAC-', $emise['numero'] );

        $facture = $facture_service->regler( (int) $sejour['id'], [ 'mode' => 'ESPECES' ], envoyer_email: false );

        $this->assertSame( 'PAYEE', $facture['statut'] );
        $this->assertSame( $emise['numero'], $facture['numero'] );

        // Calcul attendu : forfait 40×18×2=1440 + énergie 160 + taxe 22×2×1.00=44 + suppl 15 = 1659€
        $this->assertSame( 1440.0, (float) $facture['montant_hebergement'] );
        $this->assertSame( 160.0,  (float) $facture['montant_energie'] );
        $this->assertSame( 44.0,   (float) $facture['montant_taxe'] );
        $this->assertSame( 15.0,   (float) $facture['montant_supplements'] );
        $this->assertSame( 1659.0, (float) $facture['montant_total'] );

        // 5. Vérifier l'immuabilité
        $this->expectException( ImmuabiliteFactureException::class );
        $facture_service->generer( (int) $sejour['id'], envoyer_email: false );
    }

    // ── corrections ──────────────────────────────────────────────────────────────

    public function test_une_facture_payee_se_corrige_par_un_avoir_puis_un_remboursement(): void {
        $plugin          = $this->make_plugin();
        $sejour_service  = $plugin->sejour_service();
        $facture_service = $plugin->facture_service();

        $sejour = $sejour_service->creer( [
            'date_debut'                 => '2025-08-01',
            'date_fin'                   => '2025-08-03',
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 50 ] ],
            'tarif_forfait_categorie_id' => 1,
        ] );
        $id = (int) $sejour['id'];
        $sejour_service->update_personnes( $id, $this->saisie( $sejour, 50, 40 ) );

        // Facture émise corrigée : annulée et remplacée.
        $premiere = $facture_service->generer( $id, envoyer_email: false );
        $facture_service->ouvrir_correction( $id, false );
        $this->assertSame( $premiere['numero'], $sejour_service->get_detail( $id )['facture_en_correction'] );
        $seconde = $facture_service->generer( $id, envoyer_email: false );
        $this->assertSame( (int) $premiere['id'], (int) $seconde['facture_origine_id'] );
        $this->assertNull( $sejour_service->get_detail( $id )['facture_en_correction'] );

        // Payée, puis 5 personnes de moins : avoir partiel dans sa propre série.
        $facture_service->regler( $id, [ 'mode' => 'VIREMENT' ], envoyer_email: false );
        $facture_service->ouvrir_correction( $id, true );
        $sejour_service->update_personnes( $id, $this->saisie( $sejour_service->get_detail( $id ), 45, 35 ) );
        $avoir = $facture_service->generer( $id, envoyer_email: false, tresorier: true, motif: 'MONTANT' );
        $this->assertStringStartsWith( 'AV-', $avoir['numero'] );
        $this->assertStringEndsWith( '-001', $avoir['numero'] );
        $this->assertLessThan( 0, (float) $avoir['montant_total'] );

        $facture_service->rembourser( $id, (int) $avoir['id'], [ 'mode' => 'VIREMENT', 'date_paiement' => current_time( 'Y-m-d' ) ] );

        $relue = $facture_service->get_by_sejour( $id );
        $this->assertSame( $seconde['numero'], $relue['numero'] );
        $this->assertSame( 0.0, $relue['solde'] );
        $this->assertSame( [ 'PAYEE', 'PAYEE' ], array_column( $relue['documents'], 'statut' ) );
        // Une facture payée ne change ni de montant ni de lignes.
        $this->assertSame( (float) $seconde['montant_total'], (float) $relue['montant_total'] );
        $this->assertNotEmpty( $relue['lignes'] );
    }

    public function test_une_annulation_en_echec_ne_change_rien(): void {
        $plugin          = $this->make_plugin();
        $sejour_service  = $plugin->sejour_service();
        $facture_service = $plugin->facture_service();

        $sejour = $sejour_service->creer( [
            'date_debut'                 => '2025-08-08',
            'date_fin'                   => '2025-08-10',
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 40 ] ],
            'tarif_forfait_categorie_id' => 1,
        ] );
        $id = (int) $sejour['id'];
        $sejour_service->update_personnes( $id, $this->saisie( $sejour, 40, 35 ) );
        $sejour_service->confirmer( $id );
        $emise = $facture_service->generer( $id, envoyer_email: false );
        $statut   = $sejour_service->get_detail( $id )['statut'];

        // La dernière écriture échoue : la facture est alors déjà remplacée et le séjour marqué annulé.
        $panne = fn( $sql ) => str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, '`pdf_path`' ) ? 'PANNE' : $sql;
        add_filter( 'query', $panne );
        $affichage = self::$wpdb->suppress_errors( true );
        try {
            $facture_service->annuler( $id, 'ACOMPTE', false, false );
            $this->fail( "L'annulation aurait dû échouer." );
        } catch ( \RuntimeException $e ) {
            $this->assertSame( 'Écriture en base en échec.', $e->getMessage() );
        } finally {
            remove_filter( 'query', $panne );
            self::$wpdb->suppress_errors( $affichage );
        }

        $this->assertSame( $statut, $sejour_service->get_detail( $id )['statut'] );
        $factures = self::$wpdb->get_results( 'SELECT numero, statut FROM ' . self::$wpdb->prefix . 'locagest_facture', ARRAY_A );
        $this->assertSame( [ [ 'numero' => $emise['numero'], 'statut' => 'EMISE' ] ], $factures );

        // Reprise : la numérotation n'a pas de trou.
        $facture = $facture_service->annuler( $id, 'ACOMPTE', false, false );
        $this->assertStringEndsWith( '-002', $facture['numero'] );
    }

    // ── numérotation séquentielle ─────────────────────────────────────────────────

    public function test_numeros_facture_sequentiels(): void {
        $plugin          = $this->make_plugin();
        $sejour_service  = $plugin->sejour_service();
        $facture_service = $plugin->facture_service();

        $numeros = [];
        for ( $i = 0; $i < 3; $i++ ) {
            $sejour = $sejour_service->creer( [
                'date_debut'                 => '2025-09-0' . ( $i + 1 ),
                'date_fin'                   => '2025-09-0' . ( $i + 2 ),
                'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 40 ] ],
                'tarif_forfait_categorie_id' => 1,
            ] );
            $sejour_service->update_personnes( (int) $sejour['id'], $this->saisie( $sejour, 40, 10 ) );
            $facture_service->generer( (int) $sejour['id'], envoyer_email: false );
            $facture   = $facture_service->regler( (int) $sejour['id'], [ 'mode' => 'ESPECES' ], envoyer_email: false );
            $numeros[] = $facture['numero'];
        }

        // Tous différents
        $this->assertSame( array_unique( $numeros ), $numeros );
        // Format FAC-YYYY-NNN
        foreach ( $numeros as $num ) {
            $this->assertMatchesRegularExpression( '/^FAC-\d{4}-\d{3}$/', $num );
        }
        // Séquentiels
        $seqs = array_map( fn( $n ) => (int) substr( $n, -3 ), $numeros );
        $this->assertSame( [ $seqs[0], $seqs[0] + 1, $seqs[0] + 2 ], $seqs );
    }

    // ── calcul réel (total >= min) ────────────────────────────────────────────────

    public function test_calcul_reel_quand_total_depasse_minimum(): void {
        $plugin          = $this->make_plugin();
        $sejour_service  = $plugin->sejour_service();
        $facture_service = $plugin->facture_service();

        $sejour = $sejour_service->creer( [
            'date_debut'                 => '2025-10-10',
            'date_fin'                   => '2025-10-12',
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 50 ] ],
            'tarif_forfait_categorie_id' => 1,
            'min_personnes_total'        => 40,
        ] );
        $sejour_service->update_personnes( (int) $sejour['id'], $this->saisie( $sejour, 50, 48 ) );

        $facture = $facture_service->generer( (int) $sejour['id'], envoyer_email: false );

        // Calcul réel : 50×18×2 = 1800€ hébergement
        $this->assertSame( 1800.0, (float) $facture['montant_hebergement'] );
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
