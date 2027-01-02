<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\PaiementCbRepository;
use Locagest\Service\HelloAssoClient;
use Locagest\Service\LienPaiement;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class LienPaiementTest extends LocagestUnitTestCase {

    private function liens( PaiementCbRepository $repo, bool $configure ): LienPaiement {
        Functions\when( 'home_url' )->alias( fn( $chemin ) => "https://exemple.test$chemin" );
        Functions\when( 'add_query_arg' )->alias( fn( $nom, $valeur, $url ) => "$url?$nom=$valeur" );
        $client = Mockery::mock( HelloAssoClient::class );
        $client->shouldReceive( 'est_configure' )->andReturn( $configure );
        return new LienPaiement( $repo, $client );
    }

    public function test_les_documents_d_un_sejour_portent_toujours_le_meme_lien(): void {
        $repo = Mockery::mock( PaiementCbRepository::class );
        $repo->shouldReceive( 'demandes' )->andReturn( [
            [ 'objet' => 'SOLDE', 'montant_centimes' => 500, 'jeton' => 'partiel' ],
            [ 'objet' => 'SOLDE', 'montant_centimes' => 0, 'jeton' => 'document' ],
        ] );
        $repo->shouldNotReceive( 'creer_demande' );

        $lien = $this->liens( $repo, true )->document( 3, 'SOLDE' );

        $this->assertSame( 'https://exemple.test/?locagest_paiement=document', $lien['url'] );
        $this->assertStringStartsWith( 'data:image/svg+xml;base64,', $lien['qr'] );
        $html = LienPaiement::encadre( $lien );
        $this->assertStringContainsString( 'alt="QR code du lien de paiement par carte"', $html );
        $this->assertStringContainsString( 'href="https://exemple.test/?locagest_paiement=document"', $html );
    }

    public function test_sans_configuration_aucun_lien(): void {
        $this->assertNull( $this->liens( Mockery::mock( PaiementCbRepository::class ), false )->document( 3, 'SOLDE' ) );
        $this->assertSame( '', LienPaiement::encadre( null ) );
    }
}
