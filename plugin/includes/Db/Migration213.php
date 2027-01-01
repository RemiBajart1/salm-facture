<?php

declare(strict_types=1);

namespace Locagest\Db;

use Locagest\Utils\Transaction;

/** Module travaux : pièces de la maison (configurables), signalements et réponses. */
class Migration213 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}piece_categorie (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nom VARCHAR(100) NOT NULL,
            ordre INT NOT NULL DEFAULT 0,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (id)
        ) $collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}piece (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            categorie_id BIGINT UNSIGNED NOT NULL,
            nom VARCHAR(100) NOT NULL,
            ordre INT NOT NULL DEFAULT 0,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (id),
            KEY idx_categorie (categorie_id)
        ) $collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}travail (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            titre VARCHAR(200) NOT NULL,
            piece_id BIGINT UNSIGNED NOT NULL,
            precision_lieu VARCHAR(200) NOT NULL DEFAULT '',
            description TEXT NOT NULL,
            urgent TINYINT(1) NOT NULL DEFAULT 0,
            sejour_id BIGINT UNSIGNED NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id)
        ) $collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}travail_reponse (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            travail_id BIGINT UNSIGNED NOT NULL,
            statut ENUM('EN_COURS','RESOLU','A_SUIVRE') NOT NULL,
            commentaire TEXT NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_travail (travail_id)
        ) $collate;" );

        // Un retrait est logique : une table vide signifie que les pièces n'ont jamais été créées.
        if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}piece_categorie" ) ) {
            ( new Transaction() )->executer( self::insert_default_data( ... ) );
        }
    }

    /** @return array<string, string[]> pièces par catégorie */
    public static function pieces_par_defaut(): array {
        $chambres = static fn( int ...$numeros ): array => array_map( static fn( $n ) => sprintf( 'Chambre %03d', $n ), $numeros );

        return [
            'Extérieur' => [
                'Parking', 'Côté lac', 'Côté route', 'Côté montagne', 'Cabane', 'Amphithéâtre',
                'Escalier secours Lac', 'Escalier secours Parking', 'Toiture',
            ],
            'Sous-sol' => [
                'Chaufferie', 'Cuve à fioul', 'Chambre froide', 'Sous-cuisine', 'Zone stockage divers',
                'Zone stockage peinture', 'Escalier vers cuisine', 'Escalier vers entrée',
            ],
            'Rez-de-chaussée' => [
                'Cuisine - Frigos', 'Cuisine - Cuisson', 'Cuisine - Plonge', 'Réfectoire', 'Bar du réfectoire',
                'Entrée', 'Bureau', ...$chambres( ...range( 4, 8 ) ), 'Toilette séparée', 'Sanitaires', 'Douches',
                'Escalier vers 1er',
            ],
            '1er étage' => [
                'Salle de réunion', ...$chambres( ...range( 103, 107 ), ...[ 111, 112, 116, 117, 118 ] ), 'Sanitaires',
                'Couloir Lac', 'Couloir Parking', 'Lingerie', 'Laverie', 'Balcon', 'Escalier vers 2e',
            ],
            '2e étage' => [
                'Dortoir', 'Grenier', ...$chambres( ...range( 201, 205 ), ...range( 209, 212 ), ...range( 216, 218 ) ),
                'Couloir Lac', 'Sanitaires côté Lac', 'Toilettes côté Lac', 'Salle de bain',
                'Toilettes côté Parking', 'Couloir Parking', 'Cuisine 2e étage',
            ],
        ];
    }

    private static function insert_default_data(): void {
        global $wpdb;
        $p     = $wpdb->prefix . 'locagest_';
        $ordre = 0;
        foreach ( self::pieces_par_defaut() as $categorie => $pieces ) {
            Transaction::verifier( $wpdb->insert( "{$p}piece_categorie", [ 'nom' => $categorie, 'ordre' => ++$ordre ] ) );
            $categorie_id = (int) $wpdb->insert_id;
            foreach ( $pieces as $i => $nom ) {
                Transaction::verifier( $wpdb->insert( "{$p}piece", [ 'categorie_id' => $categorie_id, 'nom' => $nom, 'ordre' => $i + 1 ] ) );
            }
        }
    }
}
