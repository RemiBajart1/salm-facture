<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Repository\SejourCategorieRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Repository\TarifPersonneRepository;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Mockery;

class SejourServiceTest extends LocagestUnitTestCase {

    private SejourService $service;
    private SejourRepository $sejour_repo;
    private SejourCategorieRepository $categorie_repo;
    private TarifPersonneRepository $tarif_repo;
    private LocataireRepository $locataire_repo;
    private ConfigSiteRepository $config_repo;

    protected function setUp(): void {
        parent::setUp();
        $this->sejour_repo    = Mockery::mock( SejourRepository::class );
        $this->categorie_repo = Mockery::mock( SejourCategorieRepository::class );
        $this->tarif_repo     = Mockery::mock( TarifPersonneRepository::class );
        $this->locataire_repo = Mockery::mock( LocataireRepository::class );
        $this->config_repo    = Mockery::mock( ConfigSiteRepository::class );

        $this->service = new SejourService(
            $this->sejour_repo,
            $this->categorie_repo,
            $this->tarif_repo,
            $this->locataire_repo,
            $this->config_repo,
        );
    }

    // ── validate_dates ────────────────────────────────────────────────────────────

    public function test_creer_echoue_si_date_debut_manquante(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->creer( [ 'date_debut' => '', 'date_fin' => '2025-07-15', 'categories' => [] ] );
    }

    public function test_creer_echoue_si_date_fin_avant_debut(): void {
        $this->expectException( InvalidInputException::class );
        $this->service->creer( [
            'date_debut'                 => '2025-07-15',
            'date_fin'                   => '2025-07-14',
            'categories'                 => [],
            'tarif_forfait_categorie_id' => 1,
        ] );
    }

    public function test_creer_echoue_si_aucune_categorie(): void {
        $this->config_repo->shouldReceive( 'get' )->andReturn( 40 );

        $this->expectException( InvalidInputException::class );
        $this->service->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-13',
            'categories'                 => [],
            'tarif_forfait_categorie_id' => 1,
        ] );
    }

    // ── creer ─────────────────────────────────────────────────────────────────────

    public function test_creer_sejour_sans_locataire(): void {
        $this->config_repo->shouldReceive( 'get' )->with( 'min_personnes_defaut' )->andReturn( '40' );
        $this->sejour_repo->shouldReceive( 'create' )->once()->andReturn( 99 );
        $this->tarif_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( [
            'id' => 1, 'nom' => 'Extérieur', 'prix_nuit' => 18.0,
        ] );
        $this->categorie_repo->shouldReceive( 'create' )->once()->andReturn( 1 );

        $sejour_row = [ 'id' => 99, 'nb_nuits' => 2, 'statut' => 'PLANIFIE' ];
        $this->sejour_repo->shouldReceive( 'find_by_id' )->with( 99 )->andReturn( $sejour_row );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->with( 99 )->andReturn( [] );

        $result = $this->service->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-13',
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 30 ] ],
            'tarif_forfait_categorie_id' => 1,
        ] );

        $this->assertSame( 99, $result['id'] );
        $this->assertArrayHasKey( 'categories', $result );
    }

    public function test_creer_sejour_upsert_locataire_si_email(): void {
        $this->config_repo->shouldReceive( 'get' )->andReturn( '40' );
        $this->locataire_repo->shouldReceive( 'upsert_by_email' )
            ->once()
            ->with( 'Dupont', 'dupont@test.fr', '', '' )
            ->andReturn( 5 );
        $this->sejour_repo->shouldReceive( 'create' )->once()->andReturn( 1 );
        $this->tarif_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'nom' => 'Ext', 'prix_nuit' => 18.0 ] );
        $this->categorie_repo->shouldReceive( 'create' )->andReturn( 1 );
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'nb_nuits' => 1 ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-12',
            'locataire'                  => [ 'nom' => 'Dupont', 'email' => 'dupont@test.fr' ],
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 20 ] ],
            'tarif_forfait_categorie_id' => 1,
        ] );
    }

    public function test_creer_echoue_si_tarif_introuvable(): void {
        $this->config_repo->shouldReceive( 'get' )->andReturn( '40' );
        $this->sejour_repo->shouldReceive( 'create' )->andReturn( 1 );
        $this->tarif_repo->shouldReceive( 'find_by_id' )->with( 999 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-13',
            'categories'                 => [ [ 'tarif_personne_id' => 999, 'nb_previsionnel' => 10 ] ],
            'tarif_forfait_categorie_id' => 999,
        ] );
    }

    public function test_creer_echoue_si_categorie_forfait_absente_du_sejour(): void {
        $this->expectException( InvalidInputException::class );
        $this->expectExceptionMessageMatches( '/tarif_forfait_categorie_id=2/' );

        $this->service->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-13',
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 10 ] ],
            'tarif_forfait_categorie_id' => 2,
        ] );
    }

    public function test_update_sejour_refuse_une_reference_orpheline_sans_rien_ecrire(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [ [ 'tarif_personne_id' => 1 ] ] );
        $this->sejour_repo->shouldNotReceive( 'update' );
        $this->categorie_repo->shouldNotReceive( 'delete_by_sejour' );

        $this->expectException( InvalidInputException::class );
        $this->service->update_sejour( 1, [ 'tarif_forfait_categorie_id' => 2 ] );
    }

    public function test_masquer_non_confirme_ne_garde_que_les_dates(): void {
        $sejour = [ 'id' => 1, 'statut' => 'NON_CONFIRME', 'date_debut' => '2025-07-11', 'locataire_nom_snapshot' => 'Dupont', 'categories' => [ [] ] ];

        $masque = $this->service->masquer_non_confirme( $sejour );

        $this->assertSame( '2025-07-11', $masque['date_debut'] );
        $this->assertArrayNotHasKey( 'locataire_nom_snapshot', $masque );
        $this->assertSame( [], $masque['categories'] );
    }

    public function test_confirmer_passe_le_sejour_en_planifie(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'NON_CONFIRME' ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->sejour_repo->shouldReceive( 'update' )->once()->with( 1, [ 'statut' => 'PLANIFIE' ] );

        $this->service->confirmer( 1 );
    }

    public function test_update_horaires_ne_peut_pas_deconfirmer(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->sejour_repo->shouldNotReceive( 'update' );

        $this->expectException( InvalidInputException::class );
        $this->service->update_horaires( 1, [ 'statut' => 'NON_CONFIRME' ] );
    }

    public function test_une_reservation_non_confirmee_peut_etre_annulee(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'NON_CONFIRME' ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->sejour_repo->shouldReceive( 'update' )->once()->with( 1, [ 'statut' => 'ANNULE', 'annule_non_confirme' => 1 ] );

        $this->service->update_horaires( 1, [ 'statut' => 'ANNULE' ] );
    }

    public function test_un_horaire_efface_est_enregistre_a_null(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->sejour_repo->shouldReceive( 'update' )->once()->with( 1, [ 'heure_arrivee_prevue' => null ] );

        $this->service->update_sejour( 1, [ 'heure_arrivee_prevue' => '' ] );
    }

    public function test_annulee_sans_confirmation_reste_masquee(): void {
        $sejour = [ 'id' => 1, 'statut' => 'ANNULE', 'annule_non_confirme' => '1', 'locataire_nom_snapshot' => 'Dupont' ];

        $this->assertArrayNotHasKey( 'locataire_nom_snapshot', $this->service->masquer_non_confirme( $sejour ) );
    }

    public function test_une_demande_annulee_ne_revient_pas_sans_confirmation(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'ANNULE', 'annule_non_confirme' => '1' ] );
        $this->sejour_repo->shouldNotReceive( 'update' );

        $this->expectException( \Locagest\Utils\Exceptions\InvalidInputException::class );
        $this->service->update_horaires( 1, [ 'statut' => 'PLANIFIE' ] );
    }

    private function service_avec_facture( string $statut ): \Locagest\Service\SejourService {
        $facture_repo = Mockery::mock( \Locagest\Repository\FactureRepository::class );
        $facture_repo->shouldReceive( 'find_active_by_sejour' )->andReturn( [ 'numero' => 'FAC-2025-001', 'statut' => $statut ] );

        return new \Locagest\Service\SejourService(
            $this->sejour_repo, $this->categorie_repo, $this->tarif_repo, $this->locataire_repo, $this->config_repo,
            null, null, $facture_repo,
        );
    }

    public function test_un_sejour_facture_ne_peut_pas_etre_modifie_sans_reouverture(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->sejour_repo->shouldNotReceive( 'update' );

        $this->expectException( \Locagest\Utils\Exceptions\ImmuabiliteFactureException::class );
        $this->service_avec_facture( 'PAYEE' )->update_sejour( 1, [ 'notes' => 'x' ] );
    }

    public function test_un_sejour_passe_est_modifiable_apres_invalidation(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );
        $this->sejour_repo->shouldReceive( 'update' )->once()->with( 1, [ 'notes' => 'corrigé' ] );

        $this->service_avec_facture( 'BROUILLON' )->update_sejour( 1, [ 'notes' => 'corrigé' ] );
    }

    public function test_un_statut_inconnu_est_refuse(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->sejour_repo->shouldNotReceive( 'update' );

        $this->expectException( \Locagest\Utils\Exceptions\InvalidInputException::class );
        $this->service->update_horaires( 1, [ 'statut' => 'FOO' ] );
    }

    // ── calc_nb_nuits ─────────────────────────────────────────────────────────────

    public function test_creer_calcule_nb_nuits_correctement(): void {
        $this->config_repo->shouldReceive( 'get' )->andReturn( '40' );
        $this->sejour_repo->shouldReceive( 'create' )
            ->once()
            ->withArgs( fn( $data ) => $data['nb_nuits'] === 3 )
            ->andReturn( 1 );
        $this->tarif_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'nom' => 'Ext', 'prix_nuit' => 18.0 ] );
        $this->categorie_repo->shouldReceive( 'create' )->andReturn( 1 );
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1 ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->creer( [
            'date_debut'                 => '2025-07-11',
            'date_fin'                   => '2025-07-14',  // 3 nuits
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 20 ] ],
            'tarif_forfait_categorie_id' => 1,
        ] );
    }

    // ── find_or_fail ──────────────────────────────────────────────────────────────

    public function test_find_or_fail_leve_not_found(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->with( 42 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->expectExceptionMessageMatches( '/42/' );
        $this->service->find_or_fail( 42 );
    }

    public function test_find_or_fail_retourne_sejour(): void {
        $sejour = [ 'id' => 7, 'statut' => 'PLANIFIE' ];
        $this->sejour_repo->shouldReceive( 'find_by_id' )->with( 7 )->andReturn( $sejour );

        $result = $this->service->find_or_fail( 7 );
        $this->assertSame( 7, $result['id'] );
    }

    // ── update_personnes ─────────────────────────────────────────────────────────

    private function sejour_a_saisir(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [
            'id' => 1, 'statut' => 'PLANIFIE', 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-04', 'nb_nuits' => 2,
        ] )->byDefault();
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [
            [ 'id' => 10, 'tarif_personne_id' => 1, 'nom_snapshot' => 'Extérieur' ],
            [ 'id' => 11, 'tarif_personne_id' => 4, 'nom_snapshot' => 'Présence journée sans nuitée (par jour)' ],
        ] );
    }

    private function nuit( string $date, int $nb, int $adultes, int $enfants = 0, int $categorie = 10 ): array {
        return [ 'date' => $date, 'nb_adultes' => $adultes, 'nb_enfants' => $enfants, 'categories' => [ [ 'id' => $categorie, 'nb' => $nb ] ] ];
    }

    public function test_update_personnes_enregistre_le_detail_et_les_totaux(): void {
        $this->sejour_a_saisir();
        $this->sejour_repo->shouldReceive( 'update' )->withArgs( function ( $id, $d ) {
            $detail = json_decode( $d['effectifs_jours'], true );
            return $d['nb_adultes'] === 77 && $d['nb_enfants'] === 5 && $detail['nuits'][0]['date'] === '2027-01-02';
        } )->once();
        $this->categorie_repo->shouldReceive( 'update_nb_reelles' )->with( 10, 82 )->once();
        $this->categorie_repo->shouldReceive( 'update_nb_reelles' )->with( 11, 3 )->once();

        $this->service->update_personnes( 1, [
            'nuits'    => [ $this->nuit( '2027-01-03', 47, 42, 5 ), $this->nuit( '2027-01-02', 35, 35 ) ],
            'journees' => [ [ 'date' => '2027-01-04', 'categories' => [ [ 'id' => 11, 'nb' => 3 ] ] ] ],
        ] );
    }

    /** @dataProvider saisies_refusees */
    public function test_update_personnes_refuse_une_saisie_invalide( array $data, string $message ): void {
        $this->sejour_a_saisir();
        $this->sejour_repo->shouldNotReceive( 'update' );
        $this->categorie_repo->shouldNotReceive( 'update_nb_reelles' );

        $this->expectException( InvalidInputException::class );
        $this->expectExceptionMessage( $message );
        $this->service->update_personnes( 1, $data );
    }

    public static function saisies_refusees(): array {
        $nuit = fn( string $date, int $nb, int $adultes, int $categorie = 10 ) => [
            'date' => $date, 'nb_adultes' => $adultes, 'nb_enfants' => 0, 'categories' => [ [ 'id' => $categorie, 'nb' => $nb ] ],
        ];
        $deux = [ $nuit( '2027-01-02', 5, 5 ), $nuit( '2027-01-03', 5, 5 ) ];
        return [
            'nuit manquante'          => [ [ 'nuits' => [ $deux[0] ] ], 'chaque nuit' ],
            'adultes et enfants'      => [ [ 'nuits' => [ $nuit( '2027-01-02', 5, 4 ), $deux[1] ] ], 'adultes + enfants' ],
            'catégorie étrangère'     => [ [ 'nuits' => [ $nuit( '2027-01-02', 5, 5, 99 ), $deux[1] ] ], 'non autorisée' ],
            'journée en nuitée'       => [ [ 'nuits' => [ $nuit( '2027-01-02', 5, 5, 11 ), $deux[1] ] ], 'non autorisée' ],
            'effectif négatif'        => [ [ 'nuits' => [ $nuit( '2027-01-02', -1, 0 ), $deux[1] ] ], 'positifs' ],
            'journée hors séjour'     => [ [ 'nuits' => $deux, 'journees' => [ [ 'date' => '2027-02-01', 'categories' => [] ] ] ], 'Journée invalide' ],
        ];
    }

    public function test_update_personnes_leve_not_found_si_sejour_absent(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->with( 99 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->update_personnes( 99, [] );
    }

    public function test_retirer_une_categorie_invalide_les_nuits_concernees(): void {
        $detail = json_encode( [ 'journees' => [], 'nuits' => [ [
            'date' => '2027-01-02', 'nb_adultes' => 47, 'nb_enfants' => 0,
            'categories' => [ [ 'id' => 10, 'nb' => 30 ], [ 'id' => 12, 'nb' => 17 ] ],
        ] ] ] );
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [
            'id' => 1, 'statut' => 'PLANIFIE', 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-03', 'nb_nuits' => 1,
            'effectifs_jours' => $detail,
        ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn(
            [ [ 'id' => 10, 'tarif_personne_id' => 1 ], [ 'id' => 12, 'tarif_personne_id' => 2 ] ],
            [ [ 'id' => 20, 'tarif_personne_id' => 1 ] ]
        );
        $this->categorie_repo->shouldReceive( 'delete_by_sejour' );
        $this->categorie_repo->shouldReceive( 'create' );
        $this->tarif_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'nom' => 'Extérieur', 'prix_nuit' => 18.0 ] );
        $this->sejour_repo->shouldReceive( 'update' )->once()->with( 1, Mockery::on(
            fn( $d ) => $d['nb_adultes'] === 0 && json_decode( $d['effectifs_jours'], true )['nuits'] === []
        ) );
        $this->categorie_repo->shouldReceive( 'update_nb_reelles' )->with( 20, 0 )->once();

        $this->service->update_sejour( 1, [ 'categories' => [ [ 'tarif_personne_id' => 1 ] ] ] );
    }

    public function test_une_journee_ne_devient_pas_un_sejour_avec_nuits(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE', 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-02', 'nb_nuits' => 0 ] );
        $this->locataire_repo->shouldNotReceive( 'upsert_by_email' );
        $this->sejour_repo->shouldNotReceive( 'update' );

        $this->expectExceptionMessage( 'annulez et créez' );
        $this->service->update_sejour( 1, [ 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-03', 'locataire' => [ 'nom' => 'X', 'email' => 'x@test.fr' ] ] );
    }

    public function test_une_journee_seule_fige_son_propre_prix(): void {
        $this->tarif_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 4, 'nom' => 'Présence journée sans nuitée (par jour)', 'prix_nuit' => '8.00' ] );
        $this->config_repo->shouldReceive( 'get' )->with( 'min_personnes_journee' )->andReturn( '40' );
        $this->config_repo->shouldReceive( 'get' )->with( 'prix_journee_seule' )->andReturn( '10' );
        $this->sejour_repo->shouldReceive( 'create' )->once()->with( Mockery::on( fn( $d ) => $d['min_personnes_total'] === 40 ) )->andReturn( 1 );
        $this->categorie_repo->shouldReceive( 'create' )->once()->with( Mockery::on( fn( $c ) => $c['prix_nuit_snapshot'] === 10.0 ) );
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1 ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->creer( [ 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-02', 'categories' => [ [ 'tarif_personne_id' => 4 ] ] ] );
    }

    /** Dates raccourcies : la nuit disparue est retirée de la saisie et des totaux. */
    public function test_changer_les_dates_retire_les_nuits_disparues(): void {
        $detail = json_encode( [ 'journees' => [], 'nuits' => [ $this->nuit( '2027-01-02', 35, 35 ), $this->nuit( '2027-01-03', 47, 47 ) ] ] );
        $avant  = [ 'id' => 1, 'statut' => 'PLANIFIE', 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-04', 'nb_nuits' => 2 ];
        $this->sejour_a_saisir();
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn(
            $avant,
            [ 'date_fin' => '2027-01-03', 'nb_nuits' => 1, 'effectifs_jours' => $detail ] + $avant
        );
        $this->sejour_repo->shouldReceive( 'update' )->with( 1, Mockery::on( fn( $d ) => isset( $d['date_debut'] ) ) )->once();
        $this->sejour_repo->shouldReceive( 'update' )->with( 1, Mockery::on( fn( $d ) => ( $d['nb_adultes'] ?? null ) === 35 ) )->once();
        $this->categorie_repo->shouldReceive( 'update_nb_reelles' )->with( 10, 35 )->once();
        $this->categorie_repo->shouldReceive( 'update_nb_reelles' )->with( 11, 0 )->once();

        $this->service->update_sejour( 1, [ 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-03' ] );
    }

    // ── update_horaires ───────────────────────────────────────────────────────────

    public function test_update_horaires_met_a_jour_les_champs_fournis(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->sejour_repo->shouldReceive( 'update' )
            ->withArgs( fn( $id, $d ) => $id === 1 && $d === [ 'heure_arrivee_reelle' => '16:00', 'statut' => 'PLANIFIE' ] )
            ->once();
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->update_horaires( 1, [ 'heure_arrivee_reelle' => '16:00', 'statut' => 'PLANIFIE' ] );
    }

    /** « En cours » et « Terminé » se déduisent des dates : ils ne s'enregistrent plus. */
    public function test_update_horaires_refuse_un_statut_calcule(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->sejour_repo->shouldNotReceive( 'update' );

        $this->expectException( \Locagest\Utils\Exceptions\InvalidInputException::class );
        $this->service->update_horaires( 1, [ 'statut' => 'EN_COURS' ] );
    }

    public function test_update_horaires_ne_modifie_rien_si_aucun_champ(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->andReturn( [ 'id' => 1 ] );
        $this->sejour_repo->shouldNotReceive( 'update' );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->andReturn( [] );

        $this->service->update_horaires( 1, [] );
    }

    public function test_update_horaires_leve_not_found_si_sejour_absent(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->with( 99 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->update_horaires( 99, [ 'heure_arrivee_reelle' => '16:00' ] );
    }

    // ── get_detail ────────────────────────────────────────────────────────────────

    public function test_get_detail_inclut_les_categories(): void {
        $categories = [ [ 'id' => 1, 'nom_snapshot' => 'Extérieur', 'nb_reelles' => 25 ] ];
        $this->sejour_repo->shouldReceive( 'find_by_id' )->with( 1 )->andReturn( [ 'id' => 1, 'statut' => 'PLANIFIE' ] );
        $this->categorie_repo->shouldReceive( 'find_by_sejour' )->with( 1 )->andReturn( $categories );

        $result = $this->service->get_detail( 1 );

        $this->assertArrayHasKey( 'categories', $result );
        $this->assertCount( 1, $result['categories'] );
        $this->assertSame( 'Extérieur', $result['categories'][0]['nom_snapshot'] );
    }

    public function test_get_detail_leve_not_found_si_sejour_absent(): void {
        $this->sejour_repo->shouldReceive( 'find_by_id' )->with( 42 )->andReturn( null );

        $this->expectException( NotFoundException::class );
        $this->service->get_detail( 42 );
    }

    // ── enrich_list_with_categories ───────────────────────────────────────────────

    public function test_enrich_list_retourne_liste_vide_inchangee(): void {
        $paginated = [ 'items' => [], 'total' => 0, 'page' => 0, 'size' => 20 ];

        $result = $this->service->enrich_list_with_categories( $paginated );

        $this->assertSame( [], $result['items'] );
        $this->assertSame( 0, $result['total'] );
    }

    public function test_enrich_list_attache_les_categories_par_sejour(): void {
        $items = [
            [ 'id' => 1, 'statut' => 'PLANIFIE' ],
            [ 'id' => 2, 'statut' => 'PLANIFIE' ],
        ];
        $cats_by_sejour = [
            1 => [ [ 'id' => 10, 'nom_snapshot' => 'Extérieur' ] ],
            2 => [ [ 'id' => 20, 'nom_snapshot' => 'Membres' ], [ 'id' => 21, 'nom_snapshot' => 'Jeunes' ] ],
        ];
        $this->categorie_repo->shouldReceive( 'find_by_sejour_ids' )->with( [ 1, 2 ] )->andReturn( $cats_by_sejour );

        $result = $this->service->enrich_list_with_categories( [ 'items' => $items, 'total' => 2, 'page' => 0, 'size' => 20 ] );

        $this->assertCount( 1, $result['items'][0]['categories'] );
        $this->assertCount( 2, $result['items'][1]['categories'] );
    }

    public function test_enrich_list_attache_tableau_vide_si_sejour_sans_categorie(): void {
        $items = [ [ 'id' => 5, 'statut' => 'PLANIFIE' ] ];
        $this->categorie_repo->shouldReceive( 'find_by_sejour_ids' )->with( [ 5 ] )->andReturn( [] );

        $result = $this->service->enrich_list_with_categories( [ 'items' => $items, 'total' => 1, 'page' => 0, 'size' => 20 ] );

        $this->assertSame( [], $result['items'][0]['categories'] );
    }

    public function test_creer_refuse_un_effectif_prevu_negatif(): void {
        $this->sejour_repo->shouldNotReceive( 'create' );

        $this->expectExceptionMessage( 'nombres positifs' );
        $this->service->creer( [
            'date_debut' => '2025-07-11', 'date_fin' => '2025-07-13', 'tarif_forfait_categorie_id' => 1,
            'categories' => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => -2 ] ],
        ] );
    }

    public function test_creer_refuse_une_quantite_de_supplement_negative(): void {
        $this->sejour_repo->shouldNotReceive( 'create' );

        $this->expectExceptionMessage( 'nombres positifs' );
        $this->service->creer( [
            'date_debut' => '2025-07-11', 'date_fin' => '2025-07-13', 'tarif_forfait_categorie_id' => 1,
            'categories' => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 2 ] ],
            'supplements' => [ [ 'config_item_id' => 3, 'quantite' => -3 ] ],
        ] );
    }
}
