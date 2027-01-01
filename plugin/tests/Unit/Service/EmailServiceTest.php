<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Repository\ConfigSiteRepository;
use Locagest\Service\EmailService;
use Locagest\Tests\Unit\LocagestUnitTestCase;

class EmailServiceTest extends LocagestUnitTestCase {

    public function test_le_message_est_un_document_francais_titre_et_echappe(): void {
        $service = new EmailService( $this->createStub( ConfigSiteRepository::class ) );
        $message = ( new \ReflectionMethod( $service, 'build_message' ) )->invoke( $service, [
            'nom_association_snapshot' => 'UCJG Salm',
            'locataire_nom_snapshot'   => '<script>',
            'montant_total'            => '12.50',
            'iban_snapshot'            => 'FR76',
        ], 'F<1>' );

        $this->assertStringContainsString( '<html lang="fr">', $message );
        $this->assertStringContainsString( '<title>Facture F&lt;1&gt;</title>', $message );
        $this->assertStringContainsString( 'Bonjour &lt;script&gt;', $message );
    }
}
