<?php

declare(strict_types=1);

namespace Locagest\Tests\Integration;

use Locagest\Repository\GardeRepository;
use Locagest\Repository\ReservationGardeRepository;

/** Créneau réservé → confirmation de la location → garde avec ses horaires. */
class ReservationGardeWorkflowTest extends LocagestIntegrationTestCase {

    public function test_un_creneau_reserve_affecte_le_gardien_a_la_confirmation(): void {
        if ( ! get_role( 'locagest_gardien' ) ) add_role( 'locagest_gardien', 'Gardien' );
        $gardien = (int) wp_insert_user( [ 'user_login' => 'g_' . uniqid(), 'user_pass' => 'x', 'role' => 'locagest_gardien' ] );
        $plugin  = $this->make_plugin();
        $debut   = gmdate( 'Y-m-d', strtotime( '+30 days' ) );
        $fin     = gmdate( 'Y-m-d', strtotime( '+32 days' ) );

        $sejour = $plugin->sejour_service()->creer( [
            'date_debut'                 => $debut,
            'date_fin'                   => $fin,
            'locataire'                  => [ 'nom' => 'Test', 'email' => 'test@locagest.fr' ],
            'categories'                 => [ [ 'tarif_personne_id' => 1, 'nb_previsionnel' => 40 ] ],
            'tarif_forfait_categorie_id' => 1,
            'min_personnes_total'        => 40,
        ] );
        $id = (int) $sejour['id'];

        $service = $plugin->reservation_garde_service();
        $service->reserver( $gardien, "$debut 10:00", "$fin 18:00" );
        $this->assertNull( ( new GardeRepository() )->find( $id, $gardien ), 'Pas de garde avant confirmation' );
        $this->assertCount( 1, ( new ReservationGardeRepository() )->find_depuis( $debut ) );

        $plugin->sejour_service()->confirmer( $id );
        $service->sejour_confirme( $id );

        $garde = ( new GardeRepository() )->find( $id, $gardien );
        $this->assertSame( "$debut 10:00:00", $garde['arrivee'] );
        $this->assertSame( "$fin 18:00:00", $garde['depart'] );
        $this->assertFalse( $service->a_venir( $gardien )[0]['modifiable'] );
    }
}
