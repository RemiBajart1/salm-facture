<?php
/**
 * Plugin Name:       LocaGest
 * Plugin URI:        https://github.com/RemiBajart1/salm-facture
 * Description:       Système de facturation pour la maison de vacances UCJG Salm.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Rémi Bajart
 * License:           GPL v2 or later
 * Text Domain:       locagest
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'LOCAGEST_VERSION',    '0.1.0' );
define( 'LOCAGEST_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LOCAGEST_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
// Chemins définis ici car WP_CONTENT_DIR n'est pas disponible dans wp-config.php
define( 'LOCAGEST_PDF_DIR',    WP_CONTENT_DIR . '/uploads/locagest/factures/' );
define( 'LOCAGEST_CHEQUE_DIR', WP_CONTENT_DIR . '/uploads/locagest/cheques/' );

// Clé secrète JWT — doit être définie dans wp-config.php via :
//   define( 'LOCAGEST_JWT_SECRET', 'votre-clé-secrète-longue-et-aléatoire' );
// Fallback : sel WordPress (déconseillé en production).
// wp_salt() n'existe qu'une fois les fichiers « pluggable » chargés.
add_action( 'plugins_loaded', static function (): void {
    if ( ! defined( 'LOCAGEST_JWT_SECRET' ) ) {
        define( 'LOCAGEST_JWT_SECRET', wp_salt( 'auth' ) );
    }
} );

// Chiffrement des factures, bons et photos de chèques — obligatoire, à définir dans wp-config.php :
//   define( 'LOCAGEST_ENCRYPTION_KEY', '32 caractères aléatoires minimum' );
// Paiement CB (HelloAsso) :
//   define( 'LOCAGEST_HELLOASSO_ORGANISATION', 'identifiant-de-l-association' );
//   define( 'LOCAGEST_HELLOASSO_CLIENT_ID', '...' );
//   define( 'LOCAGEST_HELLOASSO_CLIENT_SECRET', '...' );
//   define( 'LOCAGEST_HELLOASSO_SANDBOX', true );   // serveur de test seulement
// À sauvegarder à part : sans elle, les fichiers enregistrés sont irrécupérables.

// Autoloader Composer (disponible après `composer install` dans plugin/)
if ( file_exists( LOCAGEST_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
    require_once LOCAGEST_PLUGIN_DIR . 'vendor/autoload.php';
}

if ( class_exists( \Locagest\Plugin::class ) ) {
    register_activation_hook( __FILE__, [ \Locagest\Plugin::class, 'activate' ] );
    register_deactivation_hook( __FILE__, [ \Locagest\Plugin::class, 'deactivate' ] );
    \Locagest\Plugin::run();
}
