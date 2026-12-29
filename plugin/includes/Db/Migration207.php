<?php

declare(strict_types=1);

namespace Locagest\Db;

/** Module checklist : listes, items et saisies par séjour. */
class Migration207 {

    public static function run(): void {
        global $wpdb;
        $p       = $wpdb->prefix . 'locagest_';
        $collate = $wpdb->get_charset_collate();

        // Les listes par défaut ne sont créées qu'avec la table : elles ne reviennent pas si on les supprime.
        $premiere_installation = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', "{$p}checklist" ) ) === null;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}checklist (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nom VARCHAR(200) NOT NULL,
            ordre INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}checklist_item (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            checklist_id BIGINT UNSIGNED NOT NULL,
            libelle VARCHAR(500) NOT NULL,
            type ENUM('CASE','NOMBRE','TEXTE') NOT NULL DEFAULT 'CASE',
            ordre INT NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY idx_checklist (checklist_id)
        ) $collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$p}checklist_saisie (
            sejour_id BIGINT UNSIGNED NOT NULL,
            item_id BIGINT UNSIGNED NOT NULL,
            valeur VARCHAR(500) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (sejour_id, item_id),
            KEY idx_item (item_id)
        ) $collate;" );

        if ( $premiere_installation ) {
            self::insert_default_data();
        }
    }

    private static function insert_default_data(): void {
        global $wpdb;
        $p = $wpdb->prefix . 'locagest_';

        $proprete = 'réfectoire, salle de réunion, sanitaires RDC/étage, chambres, couloirs/escaliers, extérieur';
        $listes   = [
            'Ouverture de la maison' => [
                'Ouverture du portail avant',
                'Si bus ou demande particulière : ouverture portail arrière',
                "Vérification propreté cuisine, $proprete",
                [ 'Relevés de température des chauffe-eau', 'TEXTE' ],
                [ 'Nombre de poubelles vidées par la collecte des déchets', 'NOMBRE' ],
                'Les poubelles sont rentrées / 2 poubelles en place à côté de la cuisine',
            ],
            'Arrivée du groupe' => [
                "Présenter l'histoire de la maison et de l'association",
                'Faire un état des lieux avec le responsable du groupe avant installation',
                'Présenter les consignes de sécurité (évacuation, issues de secours…)',
                'Rappeler de remplir la liste des personnes présentes par chambre',
                'Consigne de départ (chambres rangées, poubelles vidées…)',
            ],
            'Pendant le séjour' => [
                "Si déclenchement de l'alarme, vérifier l'évacuation du bâtiment",
                'Si appel aux pompiers, ouvrir portail arrière',
            ],
            'Au départ du groupe' => [
                "Demander si tout s'est bien passé",
                "Vérification nettoyage cuisine, $proprete",
                'Faire la facture et encaisser le paiement',
            ],
            'Fermeture de la maison' => [
                'Fermeture de tous les volets',
                'Portes de toutes les chambres ouvertes',
                'Sortir les poubelles',
                [ 'Nombre de poubelles sorties', 'NOMBRE' ],
                'Vérifier les lumières éteintes',
                'Vérifier portail arrière fermé',
                'Fermeture portail avant',
            ],
        ];

        $ordre = 0;
        foreach ( $listes as $nom => $items ) {
            $wpdb->insert( "{$p}checklist", [ 'nom' => $nom, 'ordre' => ++$ordre, 'created_at' => current_time( 'mysql' ) ] );
            $checklist_id = (int) $wpdb->insert_id;
            foreach ( $items as $i => $item ) {
                [ $libelle, $type ] = is_array( $item ) ? $item : [ $item, 'CASE' ];
                $wpdb->insert( "{$p}checklist_item", [
                    'checklist_id' => $checklist_id,
                    'libelle'      => $libelle,
                    'type'         => $type,
                    'ordre'        => $i + 1,
                ] );
            }
        }
    }
}
