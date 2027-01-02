<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Service\Presence;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;

class PresenceTest extends LocagestUnitTestCase {

    private const SEJOUR = [ 'date_debut' => '2027-03-05', 'date_fin' => '2027-03-07', 'heure_arrivee_prevue' => '18:00:00', 'heure_depart_prevu' => '16:00:00' ];

    /** @dataProvider creneaux */
    public function test_arrivee_depart_et_affectation( string $arrivee, string $depart, bool $a_l_arrivee, bool $au_depart, bool $touche ): void {
        $creneau = [ 'arrivee' => $arrivee, 'depart' => $depart ];

        $this->assertSame( $a_l_arrivee, Presence::couvre( $creneau, self::SEJOUR, 'arrivee' ) );
        $this->assertSame( $au_depart, Presence::couvre( $creneau, self::SEJOUR, 'depart' ) );
        $this->assertSame( $touche, Presence::touche( $creneau, self::SEJOUR ) );
    }

    public static function creneaux(): array {
        return [
            'tout le week-end'  => [ '2027-03-05 18:00:00', '2027-03-07 16:00:00', true, true, true ],
            'arrive trop tard'  => [ '2027-03-05 20:00:00', '2027-03-07 18:00:00', false, true, true ],
            'part trop tôt'     => [ '2027-03-05 12:00:00', '2027-03-07 12:00:00', true, false, true ],
            'milieu du séjour'  => [ '2027-03-06 09:00:00', '2027-03-06 18:00:00', false, false, false ],
        ];
    }

    public function test_sans_heure_du_groupe_seul_le_jour_compte(): void {
        $sejour = [ 'heure_arrivee_prevue' => null ] + self::SEJOUR;

        $this->assertTrue( Presence::couvre( [ 'arrivee' => '2027-03-05 23:00:00', 'depart' => '2027-03-06 10:00:00' ], $sejour, 'arrivee' ) );
    }

    public function test_une_garde_sans_horaires_couvre_tout_et_un_relais_aussi(): void {
        $this->assertSame( [ 'arrivee' => false, 'depart' => false ], Presence::manques( self::SEJOUR, [ [ 'arrivee' => null, 'depart' => null ] ] ) );
        $this->assertSame( [ 'arrivee' => false, 'depart' => false ], Presence::manques( self::SEJOUR, [
            [ 'arrivee' => '2027-03-05 17:00:00', 'depart' => '2027-03-06 10:00:00' ],
            [ 'arrivee' => '2027-03-07 09:00:00', 'depart' => '2027-03-07 17:00:00' ],
        ] ) );
    }

    /** @dataProvider saisies_invalides */
    public function test_un_creneau_invalide_est_refuse( mixed $arrivee, mixed $depart ): void {
        $this->expectException( InvalidInputException::class );
        Presence::creneau( $arrivee, $depart );
    }

    public static function saisies_invalides(): array {
        return [
            'sans heure'          => [ '2027-03-05', '2027-03-07 10:00' ],
            'date impossible'     => [ '2027-02-30 10:00', '2027-03-07 10:00' ],
            'départ avant arrivée'=> [ '2027-03-07 10:00', '2027-03-05 10:00' ],
            'absent'              => [ null, null ],
        ];
    }
}
