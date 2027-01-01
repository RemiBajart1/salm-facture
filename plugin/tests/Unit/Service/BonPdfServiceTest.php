<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Service\BonPdfService;
use Locagest\Tests\Unit\LocagestUnitTestCase;

class BonPdfServiceTest extends LocagestUnitTestCase {

    /** Le bon est envoyé au client : les notes internes n'y figurent jamais. */
    public function test_les_notes_internes_ne_figurent_pas_sur_le_bon(): void {
        $html = ( new BonPdfService() )->render_html( [
            'numero' => 'BR-2027-001', 'date_generation' => '2027-01-02 10:00:00', 'config' => [],
            'lignes' => [], 'total_estime' => 0, 'acompte' => 0, 'nb_personnes' => 0,
            'sejour' => [
                'date_debut' => '2027-03-05', 'date_fin' => '2027-03-07', 'nb_nuits' => 2, 'categories' => [],
                'options_presaisies' => 'Linge fourni', 'notes' => 'Clé chez le voisin',
            ],
        ] );

        $this->assertStringContainsString( 'Linge fourni', $html );
        $this->assertStringNotContainsString( 'Clé chez le voisin', $html );
    }
}
