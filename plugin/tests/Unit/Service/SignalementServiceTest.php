<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Service\SignalementService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\LocagestException;

class SignalementServiceTest extends LocagestUnitTestCase {

    private const SAISIE = [
        'etapes'       => "J'ai ouvert le séjour",
        'constate'     => "Le total reste à zéro @claude ```\n<img src=x>",
        'attendu'      => 'Un total calculé',
        'page'         => '/gardien',
        'confirmation' => true,
    ];

    private array $envoi = [];
    private int $statut  = 201;
    private int $envois  = 0;
    private array $quota = [];

    protected function setUp(): void {
        parent::setUp();
        if ( ! defined( 'HOUR_IN_SECONDS' ) ) define( 'HOUR_IN_SECONDS', 3600 );
        Functions\when( 'wp_check_invalid_utf8' )->returnArg();
        Functions\when( 'get_transient' )->alias( fn() => $this->envois );
        Functions\when( 'set_transient' )->alias( function ( $cle, $valeur ) {
            $this->quota[] = $valeur;
            return true;
        } );
        Functions\when( 'home_url' )->justReturn( 'https://test.ucjgsalm.org' );
        Functions\when( 'wp_parse_url' )->alias( fn( $url, $partie ) => parse_url( $url, $partie ) );
        Functions\when( 'wp_date' )->justReturn( '02/01/2027 14:30' );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'wp_remote_post' )->alias( function ( $url, $args ) {
            $this->envoi = [ 'url' => $url ] + $args;
            return [];
        } );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn() => $this->statut );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"number":42}' );
    }

    private function creer( array $saisie = self::SAISIE ): array {
        return ( new SignalementService( 'jeton', 'asso/depot' ) )->creer( $saisie, 12, [ 'locagest_gardien' ], 'Safari' );
    }

    public function test_cree_une_issue_sans_mention_ni_markdown_interprete(): void {
        $this->assertSame( [ 'numero' => 42 ], $this->creer() );
        $this->assertSame( [ 1 ], $this->quota );
        $this->assertSame( 'https://api.github.com/repos/asso/depot/issues', $this->envoi['url'] );

        $issue = json_decode( $this->envoi['body'], true );
        $this->assertSame( [ 'bug' ], $issue['labels'] );
        $this->assertStringNotContainsString( '@', $issue['title'] . $issue['body'] );
        $this->assertStringContainsString( "(at)claude '''\n<img src=x>\n```", $issue['body'] );
        $this->assertStringContainsString( 'Utilisateur n° 12', $issue['body'] );
        $this->assertStringContainsString( 'test.ucjgsalm.org', $issue['body'] );
    }

    /** @dataProvider donneesPersonnelles */
    public function test_refuse_les_donnees_personnelles_sans_rien_envoyer( string $texte ): void {
        try {
            $this->creer( [ 'etapes' => $texte ] + self::SAISIE );
            $this->fail( 'Refus attendu' );
        } catch ( InvalidInputException $e ) {
            $this->assertSame( [], $this->envoi );
        }
    }

    public static function donneesPersonnelles(): array {
        return [
            'e-mail'               => [ 'écrire à jean.dupont@exemple.fr' ],
            'téléphone'            => [ 'appelé au 06 12 34 56 78' ],
            'téléphone international' => [ 'appelé au +33 6 12 34 56 78' ],
            'IBAN'                 => [ 'FR76 3000 6000 0112 3456 7890 189' ],
        ];
    }

    public function test_la_page_ne_bloque_jamais_l_envoi(): void {
        $this->creer( [ 'page' => '/' . str_repeat( 'a', 500 ) ] + self::SAISIE );
        $corps = json_decode( $this->envoi['body'], true )['body'];
        $this->assertStringContainsString( '/' . str_repeat( 'a', 199 ), $corps );
        $this->assertStringNotContainsString( str_repeat( 'a', 200 ), $corps );

        $this->creer( [ 'page' => '/gardien?q=jean@exemple.fr' ] + self::SAISIE );
        $this->assertStringContainsString( 'non transmise', $this->envoi['body'] );
        $this->assertStringNotContainsString( 'exemple.fr', $this->envoi['body'] );
    }

    public function test_detecte_une_adresse_encodee_ou_coupee_dans_la_page(): void {
        foreach ( [ '/gardien?q=jean%40exemple.fr', '/' . str_repeat( 'a', 185 ) . '?q=jean@exemple.fr' ] as $page ) {
            $this->creer( [ 'page' => $page ] + self::SAISIE );
            $this->assertStringContainsString( 'non transmise', $this->envoi['body'] );
        }
    }

    public function test_exige_la_confirmation(): void {
        $this->expectException( InvalidInputException::class );
        $this->creer( [ 'confirmation' => false ] + self::SAISIE );
    }

    public function test_limite_le_nombre_de_signalements(): void {
        $this->envois = 5;
        $this->expectExceptionObject( new LocagestException( 'Trop de signalements en peu de temps. Réessayez dans une heure.' ) );
        $this->creer();
    }

    public function test_signale_le_refus_de_github(): void {
        $this->statut = 401;
        try {
            $this->creer();
            $this->fail( 'Refus attendu' );
        } catch ( LocagestException $e ) {
            $this->assertSame( [ 1, 0 ], $this->quota );
        }
    }

    public function test_desactive_sans_configuration(): void {
        $service = new SignalementService( '', '' );
        $this->assertFalse( $service->est_configure() );
        $this->expectException( LocagestException::class );
        $service->creer( self::SAISIE, 12, [], '' );
    }
}
