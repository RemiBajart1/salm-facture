<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Repository\PaiementRepository;
use Locagest\Service\EmailService;
use Locagest\Service\FactureCalculService;
use Locagest\Service\FactureService;
use Locagest\Service\FileService;
use Locagest\Service\PdfService;
use Locagest\Service\SejourService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class FactureServiceLignesTest extends LocagestUnitTestCase {

    private const EN_BASE = [
        [ 'type_ligne' => 'HEBERGEMENT', 'prix_total' => 999 ],
        [ 'type_ligne' => 'LIBRE', 'prix_total' => 10 ],
    ];

    private const FACTUREES = [
        [ 'type_ligne' => 'HEBERGEMENT', 'libelle' => 'Nuit', 'quantite' => 40, 'prix_unitaire' => 18, 'prix_total' => 720 ],
    ];

    private function lignes( ?array $facture ): array {
        $facture_repo = Mockery::mock( FactureRepository::class );
        $facture_repo->shouldReceive( 'find_active_by_sejour' )->andReturn( $facture );
        $facture_repo->shouldReceive( 'find_documents' )->andReturn( [ [ 'lignes_snapshot' => json_encode( self::FACTUREES ) ] ] );
        $ligne_repo = Mockery::mock( LigneSejourRepository::class );
        $ligne_repo->shouldReceive( 'find_by_sejour' )->andReturn( self::EN_BASE );
        $config = Mockery::mock( ConfigSiteRepository::class );
        $config->shouldReceive( 'get_all' )->andReturn( [] );
        $sejour = Mockery::mock( SejourService::class );
        $sejour->shouldReceive( 'get_detail' )->andReturn( [
            'id' => 1, 'date_debut' => '2027-01-02', 'nb_nuits' => 2, 'min_personnes_total' => 40, 'tarif_forfait_categorie_id' => 1, 'nb_adultes' => 0,
            'categories' => [ [ 'id' => 10, 'tarif_personne_id' => 1, 'nom_snapshot' => 'Extérieur', 'prix_nuit_snapshot' => 18, 'nb_previsionnel' => 10, 'nb_reelles' => 10 ] ],
        ] );

        return ( new FactureService(
            $facture_repo, $ligne_repo, Mockery::mock( PaiementRepository::class ), $config,
            Mockery::mock( LocataireRepository::class ), new FactureCalculService(), Mockery::mock( PdfService::class ),
            Mockery::mock( FileService::class ), Mockery::mock( EmailService::class ), $sejour, Mockery::mock( \Locagest\Utils\Transaction::class ),
            Mockery::mock( \Locagest\Service\GardeService::class )->shouldReceive( 'prenoms' )->andReturn( '' )->getMock(),
        ) )->lignes( 1 );
    }

    public function test_facture_emise_renvoie_les_lignes_enregistrees(): void {
        // Les lignes figées sur la facture, pas celles que la saisie a pu laisser en base.
        $this->assertEquals( [ 720 ], array_column( $this->lignes( [ 'statut' => 'EMISE', 'numero' => 'FAC-1' ] ), 'prix_total' ) );
    }

    public function test_sans_facture_recalcule_et_garde_les_supplements(): void {
        $lignes = $this->lignes( null );
        $totaux = array_column( $lignes, 'prix_total', 'type_ligne' );
        $nuits  = array_filter( $lignes, fn( $l ) => $l['type_ligne'] === 'HEBERGEMENT' );

        $this->assertEquals( [ 720, 720 ], array_column( $nuits, 'prix_total' ) );
        $this->assertEquals( 10, $totaux['LIBRE'] );
    }

    public function test_une_saisie_libre_validee_n_est_pas_un_ecart(): void {
        $avant = [ [ 'type_ligne' => 'LIBRE', 'libelle' => 'Drap', 'quantite' => 1, 'prix_unitaire' => '5.00', 'prix_total' => '5.00' ] ];
        $apres = [ [ 'type_ligne' => 'SUPPLEMENT' ] + $avant[0] ];

        $ecart = new \ReflectionMethod( \Locagest\Service\FactureService::class, 'ecart' );
        $ecart->setAccessible( true );

        $this->assertSame( [], $ecart->invoke( null, $avant, $apres ) );
    }
}
