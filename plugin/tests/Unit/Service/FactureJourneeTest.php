<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Service;

use Locagest\Service\FactureCalculService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Journée sans nuitée (facturation.md §4.1 bis). */
class FactureJourneeTest extends TestCase {

    private const CATEGORIES = [ [ 'id' => 11, 'tarif_personne_id' => 4, 'nom_snapshot' => 'Présence journée sans nuitée (par jour)', 'prix_nuit_snapshot' => '8.00', 'nb_previsionnel' => 30 ] ];

    public static function effectifs(): array {
        return [
            'sous le minimum'  => [ 10, 15, 120.0 ],
            'au-dessus'        => [ 22, 15, 176.0 ],
            'minimum modifié'  => [ 10, 25, 200.0 ],
        ];
    }

    #[DataProvider('effectifs')]
    public function test_facture_au_moins_le_minimum( int $presents, int $minimum, float $attendu ): void {
        $ligne = ( new FactureCalculService() )->calculer_journee(
            self::CATEGORIES, [ [ 'categories' => [ [ 'id' => 11, 'nb' => $presents ] ] ] ], $minimum
        );
        $this->assertSame( $attendu, $ligne['prix_total'] );
    }

    public function test_acompte_de_moitie_sur_les_prevus_avec_le_minimum(): void {
        $sejour = [ 'nb_nuits' => 0, 'min_personnes_total' => 15, 'categories' => self::CATEGORIES ];
        $this->assertSame( 120.0, FactureCalculService::montant_acompte( $sejour ) );

        $sejour['categories'][0]['nb_previsionnel'] = 4;
        $this->assertSame( 60.0, FactureCalculService::montant_acompte( $sejour ) );
    }

    public function test_l_acompte_d_une_journee_compte_le_chauffage(): void {
        $sejour = [
            'nb_nuits' => 0, 'min_personnes_total' => 40,
            'categories' => [ [ 'prix_nuit_snapshot' => '10.00' ] + self::CATEGORIES[0] ],
            'montant_chauffage' => FactureCalculService::montant_chauffage( [
                [ 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => 12, 'libelle' => 'Chauffage (journée sans nuitée)', 'prix_total' => '80.00' ],
                [ 'type_ligne' => 'SUPPLEMENT', 'config_item_id' => 4, 'libelle' => 'Assiette cassée', 'prix_total' => '2.00' ],
                [ 'type_ligne' => 'LIBRE', 'config_item_id' => null, 'libelle' => "Chauffage d'appoint cassé", 'prix_total' => '150.00' ],
            ] ),
        ];
        $this->assertSame( 240.0, FactureCalculService::montant_acompte( $sejour ) );
    }

    public function test_le_minimum_par_defaut_depend_du_type_de_sejour(): void {
        $this->assertSame( 40, FactureCalculService::min_personnes( [ 'nb_nuits' => 0 ], [] ) );
        $this->assertSame( 40, FactureCalculService::min_personnes( [ 'nb_nuits' => 2 ], [] ) );
    }
}
