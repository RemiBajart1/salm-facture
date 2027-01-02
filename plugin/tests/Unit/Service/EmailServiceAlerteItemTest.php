<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Brain\Monkey\Functions;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Service\EmailService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Mockery;

class EmailServiceAlerteItemTest extends LocagestUnitTestCase {

    private const SEJOUR = [ 'date_debut' => '2027-01-08', 'date_fin' => '2027-01-10' ];

    private function service(): EmailService {
        return new EmailService( Mockery::mock( ConfigSiteRepository::class ) );
    }

    public function test_l_alerte_part_aux_administrateurs_et_tresoriers(): void {
        Functions\expect( 'get_users' )->once()
            ->with( [ 'role__in' => [ 'locagest_administrateur', 'locagest_tresorier' ], 'fields' => 'user_email' ] )
            ->andReturn( [ 'admin@test.fr', 'tresorier@test.fr' ] );
        Functions\expect( 'wp_mail' )->once()
            ->withArgs( fn( $to, $sujet, $corps ) =>
                $to === [ 'admin@test.fr', 'tresorier@test.fr' ]
                && str_contains( $sujet, 'Un item facturable a été ajouté' )
                && str_contains( $corps, 'du 08/01/2027 au 10/01/2027' )
                && str_contains( $corps, '&lt;b&gt;Drap' )
                && str_contains( $corps, '1 234,50 €' ) )
            ->andReturn( true );

        $this->service()->alerter_item_ajoute( self::SEJOUR, '<b>Drap', 1234.5 );
    }

    public function test_sans_destinataire_aucun_envoi(): void {
        Functions\when( 'get_users' )->justReturn( [] );
        Functions\expect( 'wp_mail' )->never();

        $this->service()->alerter_item_ajoute( self::SEJOUR, 'Drap', 5.0 );
    }
}
