<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Tarifs d'une journée sans nuitée : 10 € par personne, minimum 40, option chauffage à 80 €. */
class Migration211 {

    public static function run(): void {
        global $wpdb;
        $config = $wpdb->prefix . 'locagest_config_site';
        // Une seule fois : ne pas écraser ensuite les réglages du trésorier.
        if ( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$config} WHERE cle = %s", 'prix_journee_seule' ) ) ) return;

        // Deux requêtes simultanées après un déploiement : seule celle qui crée la clé continue.
        $cree = $wpdb->insert( $config, [
            'cle'         => 'prix_journee_seule',
            'valeur'      => '10',
            'description' => 'Prix par personne d\'une réservation sans nuitée (€)',
        ] );
        if ( ! $cree ) return;

        $wpdb->update( $config, [ 'valeur' => '40' ], [ 'cle' => 'min_personnes_journee', 'valeur' => '15' ] );
        $wpdb->insert( $wpdb->prefix . 'locagest_config_item', [
            'libelle'       => 'Chauffage (journée sans nuitée)',
            'categorie'     => 'LOCATION',
            'prix_unitaire' => 80.00,
            'unite'         => 'SEJOUR',
        ] );
    }
}
