<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Repository\SejourRepository;

/** Séjours que le gardien peut marquer « En cours ». */
class SejourMarquableTest extends LocagestIntegrationTestCase {

    private function sejour( string $decalage, string $statut = 'PLANIFIE' ): int {
        $date = date( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " $decalage days" ) );
        return ( new SejourRepository() )->create( [
            'date_debut'          => $date,
            'date_fin'            => $date,
            'nb_nuits'            => 0,
            'statut'              => $statut,
            'min_personnes_total' => 40,
        ] );
    }

    public function test_dernier_passe_jour_meme_et_prochain(): void {
        $this->sejour( '-20' );
        $dernier = $this->sejour( '-10', 'TERMINE' );
        $this->sejour( '-5', 'ANNULE' );
        $jour = $this->sejour( '+0' );
        $this->sejour( '+5', 'NON_CONFIRME' );
        $prochain = $this->sejour( '+10' );
        $this->sejour( '+20' );

        $this->assertEqualsCanonicalizing( [ $dernier, $jour, $prochain ], ( new SejourRepository() )->find_ids_marquables() );
    }
}
