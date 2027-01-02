<?php

declare(strict_types=1);

// Autoloader Composer
require_once __DIR__ . '/../vendor/autoload.php';

// Constantes WP minimales
define( 'ABSPATH', '/tmp/wp/' );
define( 'WPINC', 'wp-includes' );
define( 'LOCAGEST_VERSION', '0.1.0' );
define( 'LOCAGEST_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'LOCAGEST_PDF_DIR', '/tmp/locagest-test/factures/' );
define( 'LOCAGEST_CHEQUE_DIR', '/tmp/locagest-test/cheques/' );
define( 'LOCAGEST_JWT_SECRET', 'jwt-secret-de-test-0123456789-abcdefgh' );
define( 'LOCAGEST_ENCRYPTION_KEY', 'cle-de-chiffrement-de-test-0123456789' );

// Stub minimal pour tester les contrôleurs sans charger WordPress.
if ( ! class_exists( 'WP_REST_Response' ) ) {
    class WP_REST_Response {
        public function __construct( private mixed $data = null, private int $status = 200 ) {}
        public function get_status(): int { return $this->status; }
        public function get_data(): mixed { return $this->data; }
    }
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
    class WP_REST_Request {
        public function __construct( private string $method = 'GET', private string $route = '', private array $headers = [], private array $params = [], private array $json = [] ) {}
        public function get_method(): string { return $this->method; }
        public function get_route(): string { return $this->route; }
        public function get_header( string $nom ): ?string { return $this->headers[ $nom ] ?? null; }
        public function get_param( string $nom ): mixed { return $this->params[ $nom ] ?? null; }
        public function set_param( string $nom, mixed $valeur ): void { $this->params[ $nom ] = $valeur; }
        public function get_json_params(): array { return $this->json; }
    }
}
if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        public function __construct( public string $code = '', public string $message = '', public array $data = [] ) {}
    }
}
if ( ! class_exists( 'WP_User' ) ) {
    class WP_User {
        public function __construct( public int $ID = 0, public array $roles = [] ) {}
    }
}
if ( ! class_exists( 'WP_Admin_Bar' ) ) {
    class WP_Admin_Bar {
        public array $noeuds = [];
        public function add_node( array $noeud ): void { $this->noeuds[] = $noeud; }
    }
}
