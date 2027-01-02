<?php

declare(strict_types=1);

namespace Locagest;

use Locagest\Api\AdminController;
use Locagest\Api\Auth;
use Locagest\Api\AuthController;
use Locagest\Api\AcompteController;
use Locagest\Api\BonReservationController;
use Locagest\Api\SejourStatistiquesController;
use Locagest\Api\ChecklistController;
use Locagest\Api\CompteRenduController;
use Locagest\Api\GardeController;
use Locagest\Api\DisponibiliteController;
use Locagest\Api\PagePaiement;
use Locagest\Api\PaiementCbController;
use Locagest\Api\LocataireController;
use Locagest\Api\SejourController;
use Locagest\Api\SignalementController;
use Locagest\Api\TravailController;
use Locagest\Db\Migration100;
use Locagest\Db\Migration200;
use Locagest\Db\Migration201;
use Locagest\Db\Migration202;
use Locagest\Db\Migration203;
use Locagest\Db\Migration204;
use Locagest\Db\Migration205;
use Locagest\Db\Migration206;
use Locagest\Db\Migration207;
use Locagest\Db\Migration208;
use Locagest\Db\Migration209;
use Locagest\Db\Migration210;
use Locagest\Db\Migration211;
use Locagest\Db\Migration212;
use Locagest\Db\Migration213;
use Locagest\Db\Migration214;
use Locagest\Db\Migration215;
use Locagest\Db\Migration216;
use Locagest\Db\Migration217;
use Locagest\Db\Migration219;
use Locagest\Db\Migration220;
use Locagest\Db\Migration221;
use Locagest\Db\Migration222;
use Locagest\Db\Migration223;
use Locagest\Db\Migration224;
use Locagest\Api\TableauBordController;
use Locagest\Repository\TableauBordRepository;
use Locagest\Service\TableauBordService;
use Locagest\Api\ReservationGardeController;
use Locagest\Repository\ReservationGardeRepository;
use Locagest\Service\ReservationGardeService;
use Locagest\Repository\GardeRepository;
use Locagest\Service\GardeService;
use Locagest\Repository\PieceRepository;
use Locagest\Repository\TravailRepository;
use Locagest\Service\PieceService;
use Locagest\Service\TravailService;
use Locagest\Repository\CompteRenduRepository;
use Locagest\Repository\PhotoRepository;
use Locagest\Service\CompteRenduService;
use Locagest\Service\PhotoService;
use Locagest\Repository\BonReservationRepository;
use Locagest\Service\BonPdfService;
use Locagest\Service\AcompteService;
use Locagest\Service\BonReservationService;
use Locagest\Service\SejourStatistiquesService;
use Locagest\Repository\ChecklistRepository;
use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Repository\PaiementRepository;
use Locagest\Repository\SejourCategorieRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Repository\TarifPersonneRepository;
use Locagest\Service\ChecklistService;
use Locagest\Service\ConfigItemService;
use Locagest\Service\EmailService;
use Locagest\Service\FactureCalculService;
use Locagest\Service\FactureService;
use Locagest\Service\FileService;
use Locagest\Service\LienPaiement;
use Locagest\Repository\PaiementCbRepository;
use Locagest\Service\HelloAssoClient;
use Locagest\Service\PaiementCbService;
use Locagest\Db\Migration218;
use Locagest\Repository\PeriodeIndisponibleRepository;
use Locagest\Service\DisponibiliteService;
use Locagest\Service\PaiementService;
use Locagest\Service\PdfService;
use Locagest\Service\SejourService;
use Locagest\Service\SignalementService;
use Locagest\Service\SupplementService;
use Locagest\Utils\AuditLog;
use Locagest\Utils\CacheStatistiques;
use Locagest\Utils\Transaction;
use Locagest\Utils\Crypto;
use Locagest\Utils\Exceptions\LocagestException;
use Locagest\Utils\LimiteConnexion;

class Plugin {

    private const DB_VERSION_OPTION = 'locagest_db_version';
    private const DB_VERSION        = '1.24.0';
    private const TACHE_RAPPELS     = 'locagest_rappels_garde';

    /**
     * Pages du menu de la barre du haut : route de l'application => [ libellé, rôles, sous-pages ].
     * À compléter pour toute nouvelle page ou nouvel onglet (cf. specs-fonctionnelles.md).
     */
    private const PAGES_MENU = [
        '/tableau-de-bord'  => [ 'Tableau de bord', [ 'locagest_tresorier' ] ],
        '/nouveau-sejour'   => [ 'Nouveau séjour', [ 'locagest_resp_location' ] ],
        '/sejours'          => [ 'Séjours & factures', [ 'locagest_resp_location', 'locagest_tresorier' ] ],
        '/planning'         => [ 'Planning des gardes', [ 'locagest_resp_location' ] ],
        '/indisponibilites' => [ 'Dates indisponibles', [ 'locagest_resp_location' ] ],
        '/gardien'          => [ 'Mes séjours', [ 'locagest_gardien' ] ],
        '/configuration'    => [ 'Configuration', [ 'locagest_tresorier', 'locagest_resp_location', 'locagest_administrateur' ], [
            'facturation' => [ 'Données facturation', [ 'locagest_tresorier' ] ],
            'tarifs'      => [ 'Tarifs / personne', [ 'locagest_tresorier' ] ],
            'items'       => [ 'Items', [ 'locagest_tresorier' ] ],
            'checklist'   => [ 'Checklist', [ 'locagest_administrateur' ] ],
            'pieces'      => [ 'Pièces', [ 'locagest_administrateur' ] ],
            'bon'         => [ 'Bon de réservation', [ 'locagest_tresorier', 'locagest_resp_location' ] ],
            'general'     => [ 'Général', [ 'locagest_tresorier' ] ],
        ] ],
    ];

    private SejourService    $sejour_svc;
    private FactureService   $facture_svc;
    private PaiementService  $paiement_svc;
    private SupplementService $supplement_svc;
    private FactureCalculService $calcul_svc;
    private GardeService     $garde_svc;
    private ReservationGardeService $reservation_garde_svc;

    // ── Accesseurs pour les tests d'intégration ───────────────────────────────
    public function reservation_garde_service(): ReservationGardeService { return $this->reservation_garde_svc; }
    public function sejour_service():     SejourService      { return $this->sejour_svc; }
    public function facture_service():    FactureService     { return $this->facture_svc; }
    public function paiement_service():   PaiementService    { return $this->paiement_svc; }
    public function supplement_service(): SupplementService   { return $this->supplement_svc; }
    public function calcul_service():     FactureCalculService { return $this->calcul_svc; }

    /** Crée une instance câblée, sans hooks WP — pour les tests d'intégration uniquement. */
    public static function instance_for_tests(): self {
        $instance = new self();
        $instance->build_services();
        return $instance;
    }

    public static function run(): void {
        $instance = new self();
        $instance->build_services();
        add_action( 'rest_api_init',         [ $instance, 'register_routes' ] );
        add_action( 'init',                  [ $instance, 'maybe_migrate' ] );
        add_action( 'init',                  [ $instance, 'planifier_rappels' ] );
        add_action( self::TACHE_RAPPELS,     [ $instance->garde_svc, 'envoyer_rappels' ] );
        add_action( self::TACHE_RAPPELS,     [ $instance->garde_svc, 'envoyer_alertes' ] );
        add_action( 'locagest_sejour_confirme', [ $instance->reservation_garde_svc, 'sejour_confirme' ] );
        add_action( 'locagest_sejour_modifie',  [ $instance->reservation_garde_svc, 'sejour_modifie' ] );
        add_action( 'locagest_sejour_annule',   [ $instance->reservation_garde_svc, 'sejour_annule' ] );
        add_action( 'rest_api_init',         [ $instance, 'register_file_download_route' ] );
        add_action( 'admin_menu',            [ $instance, 'register_admin_page' ] );
        add_action( 'admin_enqueue_scripts', [ $instance, 'enqueue_frontend' ] );
        add_action( 'admin_bar_menu',        [ $instance, 'ajouter_lien_barre_admin' ], 80 );
        add_shortcode( 'locagest_gardien',   [ $instance, 'render_shortcode_gardien' ] );
        add_shortcode( 'locagest_disponibilites', [ $instance, 'render_shortcode_disponibilites' ] );
        add_action( 'template_redirect',     [ $instance, 'interdire_cache_page_gardien' ] );
        add_action( 'template_redirect',     [ new PagePaiement( $instance->build_paiement_cb_service() ), 'afficher_si_demandee' ], 1 );
        add_action( 'admin_notices',         [ $instance, 'signaler_secrets_manquants' ] );

        // Anti force brute sur toutes les entrées WordPress.
        add_filter( 'authenticate',          [ LimiteConnexion::class, 'verifier' ], 99, 2 );
        add_action( 'wp_login_failed',       [ LimiteConnexion::class, 'echec' ], 10, 2 );
        add_action( 'wp_login',              [ LimiteConnexion::class, 'reussite' ] );

        // Traçabilité : connexions WordPress et toute requête de modification de l'API.
        add_action( 'wp_login',              [ AuditLog::class, 'connexion' ] );
        add_action( 'wp_login_failed',       [ AuditLog::class, 'echec_connexion' ] );
        add_filter( 'rest_post_dispatch',    [ AuditLog::class, 'tracer_modification' ], 10, 3 );

        // Les totaux des séjours sont recalculés après toute modification.
        add_filter( 'rest_post_dispatch',    [ CacheStatistiques::class, 'vider_apres_modification' ], 10, 3 );
    }

    public function signaler_secrets_manquants(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $alertes = [];
        if ( ! Crypto::est_configure() ) {
            $alertes[] = 'définissez LOCAGEST_ENCRYPTION_KEY (32 caractères minimum) dans wp-config.php. Sans elle, aucune facture ni photo ne peut être enregistrée.';
        }
        if ( strlen( (string) LOCAGEST_JWT_SECRET ) < 32 ) {
            $alertes[] = 'LOCAGEST_JWT_SECRET doit faire 32 caractères minimum, sinon personne ne peut se connecter.';
        }
        foreach ( $alertes as $alerte ) {
            echo '<div class="notice notice-error"><p>LocaGest : ' . esc_html( $alerte ) . '</p></div>';
        }
    }

    public static function activate(): void {
        self::create_roles();
        Migration100::run();
        Migration200::run();
        Migration201::run();
        Migration202::run();
        Migration203::run();
        Migration204::run();
        Migration205::run();
        Migration206::run();
        Migration207::run();
        Migration208::run();
        Migration209::run();
        Migration210::run();
        Migration211::run();
        Migration212::run();
        Migration213::run();
        Migration214::run();
        Migration215::run();
        Migration216::run();
        Migration217::run();
        Migration218::run();
        Migration219::run();
        Migration220::run();
        Migration221::run();
        Migration222::run();
        Migration223::run();
        // Conversion interrompue : la version n'est pas enregistrée, elle sera rejouée.
        if ( Migration224::run() ) {
            update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
        }
    }

    /** Rappels de garde : une fois par jour, par le planificateur de WordPress. */
    public function planifier_rappels(): void {
        if ( ! wp_next_scheduled( self::TACHE_RAPPELS ) ) {
            wp_schedule_event( time(), 'daily', self::TACHE_RAPPELS );
        }
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook( self::TACHE_RAPPELS );
        self::remove_roles();
    }

    /** Applique les migrations si la version en base est dépassée. */
    public function maybe_migrate(): void {
        if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
            Migration100::run();
            Migration200::run();
            Migration201::run();
            Migration202::run();
            Migration203::run();
            Migration204::run();
            Migration205::run();
            Migration206::run();
            Migration207::run();
            Migration208::run();
            Migration209::run();
            Migration210::run();
            Migration211::run();
            Migration212::run();
            Migration213::run();
            Migration214::run();
            Migration215::run();
            Migration216::run();
            Migration217::run();
            Migration218::run();
            Migration219::run();
            Migration220::run();
            Migration221::run();
            Migration222::run();
            Migration223::run();
            // Conversion interrompue : la version n'est pas enregistrée, elle sera rejouée.
            if ( Migration224::run() ) {
                update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
            }
        }
    }

    public function register_routes(): void {
        $this->build_sejour_controller()->register_routes();
        $this->build_admin_controller()->register_routes();
        ( new AuthController() )->register_routes();
        ( new PaiementCbController( $this->build_paiement_cb_service() ) )->register_routes();
        $bon_service = new BonReservationService(
            new BonReservationRepository(),
            $this->sejour_svc,
            new ConfigSiteRepository(),
            new ConfigItemRepository(),
            new LigneSejourRepository(),
            $this->calcul_svc,
            new BonPdfService(),
            new FileService(),
            new LienPaiement( new PaiementCbRepository(), new HelloAssoClient() ),
        );
        ( new BonReservationController( $bon_service, $this->sejour_svc, $this->build_paiement_cb_service() ) )->register_routes();
        ( new AcompteController( new AcompteService( new PaiementRepository(), $this->facture_svc, $bon_service, new FileService() ) ) )->register_routes();
        $sejour_repo = new SejourRepository();
        ( new SejourStatistiquesController(
            new SejourStatistiquesService( $sejour_repo, $this->sejour_svc, $bon_service ),
            $sejour_repo,
        ) )->register_routes();
        ( new TableauBordController( new TableauBordService( new TableauBordRepository() ) ) )->register_routes();
        $photo_service = new PhotoService( new PhotoRepository(), new FileService() );
        $piece_repo    = new PieceRepository();
        ( new TravailController(
            new TravailService( new TravailRepository(), $piece_repo, $this->sejour_svc, $photo_service ),
            new PieceService( $piece_repo, new Transaction() ),
        ) )->register_routes();
        ( new GardeController( $this->garde_svc ) )->register_routes();
        ( new ReservationGardeController( $this->reservation_garde_svc ) )->register_routes();
        $checklist_service = new ChecklistService( new ChecklistRepository(), $this->sejour_svc, $this->garde_svc );
        ( new ChecklistController( $checklist_service ) )->register_routes();
        ( new CompteRenduController( new CompteRenduService(
            new CompteRenduRepository(),
            $this->garde_svc,
            $this->sejour_svc,
            $checklist_service,
            $photo_service,
        ) ) )->register_routes();
        ( new LocataireController( new LocataireRepository() ) )->register_routes();
        ( new DisponibiliteController( new DisponibiliteService( new PeriodeIndisponibleRepository(), $sejour_repo ) ) )->register_routes();
        ( new SignalementController( SignalementService::depuis_config() ) )->register_routes();
    }

    public function build_paiement_cb_service(): PaiementCbService {
        $client = new HelloAssoClient();
        $repo   = new PaiementCbRepository();
        $liens  = new LienPaiement( $repo, $client );
        return new PaiementCbService(
            $repo,
            new PaiementRepository(),
            $this->facture_svc,
            $this->sejour_svc,
            new BonReservationService(
                new BonReservationRepository(), $this->sejour_svc, new ConfigSiteRepository(), new ConfigItemRepository(),
                new LigneSejourRepository(), $this->calcul_svc, new BonPdfService(), new FileService(), $liens,
            ),
            $client,
            $liens,
            new EmailService( new ConfigSiteRepository() ),
        );
    }

    private function build_services(): void {
        $sejour_repo    = new SejourRepository();
        $categorie_repo = new SejourCategorieRepository();
        $tarif_repo     = new TarifPersonneRepository();
        $locataire_repo = new LocataireRepository();
        $config_repo    = new ConfigSiteRepository();
        $facture_repo   = new FactureRepository();
        $ligne_repo     = new LigneSejourRepository();
        $paiement_repo  = new PaiementRepository();
        $item_repo      = new ConfigItemRepository();

        $this->calcul_svc     = new FactureCalculService();
        $pdf_service          = new PdfService();
        $file_service         = new FileService();
        $email_service        = new EmailService( $config_repo );
        $this->sejour_svc     = new SejourService( $sejour_repo, $categorie_repo, $tarif_repo, $locataire_repo, $config_repo, $item_repo, $ligne_repo, $facture_repo, new Transaction() );
        $reservations         = new ReservationGardeRepository();
        $this->garde_svc      = new GardeService( new GardeRepository(), $sejour_repo, $config_repo, $email_service, $reservations );
        $this->reservation_garde_svc = new ReservationGardeService( $reservations, new GardeRepository(), $sejour_repo, $config_repo, $email_service, $this->garde_svc );
        $this->facture_svc    = new FactureService( $facture_repo, $ligne_repo, $paiement_repo, $config_repo, $locataire_repo, $this->calcul_svc, $pdf_service, $file_service, $email_service, $this->sejour_svc, new Transaction(), $this->garde_svc, new LienPaiement( new PaiementCbRepository(), new HelloAssoClient() ) );
        $this->paiement_svc   = new PaiementService( $paiement_repo, $facture_repo, $this->sejour_svc, $file_service );
        $this->supplement_svc = new SupplementService( $ligne_repo, $item_repo, $this->sejour_svc, $facture_repo, $email_service );
    }

    /** Enregistre la page d'administration LocaGest dans le menu WP. */
    public function register_admin_page(): void {
        add_menu_page(
            'LocaGest',
            'LocaGest',
            'read',
            'locagest',
            [ $this, 'render_admin_page' ],
            'dashicons-home',
            30,
        );
    }

    /** Ajoute un accès à LocaGest dans la barre du haut, dans l'administration comme sur le site. */
    public function ajouter_lien_barre_admin( \WP_Admin_Bar $barre ): void {
        $roles = Auth::locagest_roles( wp_get_current_user() );
        if ( ! $roles ) {
            return;
        }
        $barre->add_node( [
            'id'    => 'locagest',
            'title' => '<span class="ab-icon dashicons dashicons-admin-home" aria-hidden="true"></span><span class="ab-label">LocaGest</span>',
            'href'  => admin_url( 'admin.php?page=locagest' ),
        ] );

        $pages = array_filter( self::PAGES_MENU, fn( array $page ) => (bool) array_intersect( $page[1], $roles ) );
        // Un seul écran : pas de menu déroulant.
        if ( count( $pages ) < 2 ) {
            return;
        }
        foreach ( $pages as $route => $page ) {
            $id = 'locagest-' . sanitize_key( $route );
            self::ajouter_page( $barre, 'locagest', $id, $page[0], $route );
            foreach ( $page[2] ?? [] as $onglet => [ $libelle, $permis ] ) {
                if ( array_intersect( $permis, $roles ) ) {
                    self::ajouter_page( $barre, $id, "$id-$onglet", $libelle, "$route?onglet=$onglet" );
                }
            }
        }
    }

    private static function ajouter_page( \WP_Admin_Bar $barre, string $parent, string $id, string $libelle, string $route ): void {
        $barre->add_node( [
            'parent' => $parent,
            'id'     => $id,
            'title'  => esc_html( $libelle ),
            'href'   => admin_url( 'admin.php?page=locagest#' . $route ),
        ] );
    }

    /** Affiche le point de montage de l'application React, ou un message si l'utilisateur n'a aucun rôle LocaGest. */
    public function render_admin_page(): void {
        if ( ! Auth::locagest_roles( wp_get_current_user() ) ) {
            echo '<div class="wrap"><h1>LocaGest</h1><div class="notice notice-error"><p>'
                . esc_html( "Votre compte n'a pas les droits nécessaires pour utiliser LocaGest. Demandez à un administrateur du site de vous attribuer l'un de ces rôles : Gardien, Responsable location, Trésorier ou Administrateur LocaGest." )
                . '</p></div></div>';
            return;
        }
        echo '<div id="locagest-root"></div>';
    }

    /**
     * Enqueue les assets React compilés par Vite et injecte la config (apiBase + JWT).
     * Ne s'exécute que sur la page LocaGest (hook = 'toplevel_page_locagest').
     */
    public function enqueue_frontend( string $hook ): void {
        if ( $hook !== 'toplevel_page_locagest' ) {
            return;
        }
        // Sans rôle, la page n'a pas de point de montage : inutile de charger l'application.
        if ( ! Auth::locagest_roles( wp_get_current_user() ) ) {
            return;
        }

        $this->charger_application();
    }

    /**
     * Shortcode [locagest_gardien] : la vue gardien dans une page du site.
     */
    public function render_shortcode_gardien(): string {
        // Hors de sa page (liste, archive, extrait), l'application n'est pas chargée.
        if ( ! is_singular() ) {
            return '';
        }
        // La page porte un jeton personnel : elle ne doit pas être mise en cache.
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }

        if ( ! is_user_logged_in() ) {
            return '<p><a href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">'
                . esc_html( 'Connectez-vous pour accéder à vos séjours.' ) . '</a></p>';
        }
        if ( ! in_array( 'locagest_gardien', Auth::locagest_roles( wp_get_current_user() ), true ) ) {
            return '<p>' . esc_html( 'Cette page est réservée aux gardiens. Demandez à un administrateur du site de vous attribuer le rôle Gardien LocaGest.' ) . '</p>';
        }

        // Les autres rôles du compte restent dans l'administration : le jeton ne porte que le gardien.
        $this->charger_application( [ 'locagest_gardien' ] );
        return '<div id="locagest-root"></div>';
    }

    /** Interdit au navigateur et aux proxys de conserver la page qui contient le shortcode. */
    public function interdire_cache_page_gardien(): void {
        $page = get_post();
        if ( is_singular() && $page && has_shortcode( $page->post_content, 'locagest_gardien' ) ) {
            nocache_headers();
        }
    }

    /**
     * Shortcode [locagest_disponibilites] : calendrier public en consultation.
     * Aucun jeton : la page reste la même pour tous et peut être mise en cache.
     */
    public function render_shortcode_disponibilites(): string {
        $this->charger_entree( 'locagest-public', 'src/public.tsx' );
        return '<div class="locagest-public" data-api="' . esc_url( rest_url( 'locagest/v1' ) ) . '"></div>';
    }

    /** Charge l'application React et sa configuration pour l'utilisateur courant. */
    private function charger_application( ?array $roles_affiches = null ): void {
        $this->charger_entree( 'locagest-app', 'index.html' );

        // Génère un JWT pour l'utilisateur WP courant s'il possède un rôle LocaGest
        $token = null;
        $roles = [];
        $wp_user = wp_get_current_user();
        if ( $wp_user && $wp_user->ID ) {
            $locagest_roles = Auth::locagest_roles( $wp_user );
            // Clé trop courte : php-jwt lèverait une erreur fatale ; l'avis d'administration l'explique.
            if ( ! empty( $locagest_roles ) && strlen( (string) LOCAGEST_JWT_SECRET ) >= 32 ) {
                $token_data = Auth::generate_token( $wp_user, $roles_affiches );
                $token      = $token_data['token'];
                $roles      = $token_data['roles'];
            }
        }

        wp_localize_script( 'locagest-app', 'locagestConfig', [
            'apiBase' => rest_url( 'locagest/v1' ),
            'token'   => $token,
            'roles'   => $roles_affiches ?? $roles,
            // Dans une page du site, la navigation de l'application ne touche pas à l'URL.
            'embarque'  => $roles_affiches !== null,
            'userEmail' => $wp_user->user_email ?? null,
            'username'  => $wp_user->user_login ?? null,
            'signalement' => SignalementService::depuis_config()->est_configure(),
        ] );
    }

    /** Charge un point d'entrée compilé par Vite, avec les styles des fragments qu'il importe. */
    private function charger_entree( string $handle, string $source ): void {
        $build_dir = plugin_dir_path( __DIR__ ) . 'frontend/build';
        $build_url = plugin_dir_url( __DIR__ ) . 'frontend/build';

        // Le manifest Vite se trouve dans build/.vite/manifest.json
        $manifest_path = $build_dir . '/.vite/manifest.json';
        if ( ! file_exists( $manifest_path ) ) {
            // Fallback : manifest à la racine du build (ancienne version Vite)
            $manifest_path = $build_dir . '/manifest.json';
        }
        if ( ! file_exists( $manifest_path ) ) {
            return;
        }
        $manifest = json_decode( (string) file_get_contents( $manifest_path ), true );
        if ( ! isset( $manifest[ $source ]['file'] ) ) {
            return;
        }

        wp_enqueue_script( $handle, $build_url . '/' . $manifest[ $source ]['file'], [], null, true );
        // Vite produit un module ES : ses variables ne doivent pas devenir des globales de WordPress.
        add_filter( 'script_loader_tag', static fn( string $tag, string $courant ): string =>
            $courant === $handle ? self::en_module( $tag ) : $tag, 10, 2 );
        foreach ( self::styles( $manifest, $source ) as $i => $css ) {
            wp_enqueue_style( $i ? "$handle-$i" : $handle, $build_url . '/' . $css, [], null );
        }
    }

    /** Feuilles de style d'une entrée et de ses imports, sans doublon. */
    private static function styles( array $manifest, string $cle, array &$vus = [] ): array {
        if ( isset( $vus[ $cle ] ) ) {
            return [];
        }
        $vus[ $cle ] = true;
        $css = [];
        foreach ( $manifest[ $cle ]['imports'] ?? [] as $import ) {
            $css = array_merge( $css, self::styles( $manifest, $import, $vus ) );
        }
        return array_values( array_unique( array_merge( $css, $manifest[ $cle ]['css'] ?? [] ) ) );
    }

    /** Passe en module la balise du fichier, quel que soit le format écrit par WordPress pour le thème. */
    public static function en_module( string $tag ): string {
        return (string) preg_replace_callback(
            '/<script\b[^>]*\ssrc=[^>]*>/',
            static fn( array $m ): string => str_replace(
                '<script',
                '<script type="module"',
                (string) preg_replace( '/\stype=(["\']).*?\1/', '', $m[0] ),
            ),
            $tag,
        );
    }

    public function register_file_download_route(): void {
        $file_service = new FileService();
        register_rest_route( 'locagest/v1', '/files/download', [
            'methods'             => 'GET',
            'callback'            => function ( \WP_REST_Request $req ) use ( $file_service ) {
                $path    = rawurldecode( $req->get_param( 'locagest_file' ) ?? '' );
                $token   = $req->get_param( 'token' ) ?? '';
                $expires = (int) ( $req->get_param( 'expires' ) ?? 0 );

                if ( ! $file_service->verify_download_token( $path, $token, $expires ) ) {
                    return new \WP_REST_Response( [ 'message' => 'Lien expiré ou invalide.' ], 403 );
                }

                $uploads_base = wp_upload_dir()['basedir'];
                $full_path    = $uploads_base . '/' . $path;
                $real_base    = realpath( $uploads_base . '/locagest' );
                $real_path    = realpath( $full_path );

                // Protection path traversal : le fichier doit rester sous uploads/locagest/
                if ( ! $real_path || ! $real_base || ! str_starts_with( $real_path, $real_base . DIRECTORY_SEPARATOR ) ) {
                    return new \WP_REST_Response( [ 'message' => 'Accès refusé.' ], 403 );
                }

                $types = [ 'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ];
                $type  = $types[ strtolower( pathinfo( $real_path, PATHINFO_EXTENSION ) ) ] ?? null;
                if ( ! $type ) {
                    return new \WP_REST_Response( [ 'message' => 'Accès refusé.' ], 403 );
                }
                try {
                    $contenu = Crypto::dechiffrer( (string) file_get_contents( $real_path ) );
                } catch ( LocagestException $e ) {
                    error_log( '[LocaGest][ERROR] ' . $e->getMessage() . ' ' . basename( $real_path ) );
                    return new \WP_REST_Response( [ 'message' => 'Fichier illisible.' ], 500 );
                }

                header( 'Content-Type: ' . $type );
                header( 'Content-Disposition: inline; filename="' . basename( $real_path ) . '"' );
                header( 'Content-Length: ' . strlen( $contenu ) );
                header( 'X-Content-Type-Options: nosniff' );
                header( 'Cache-Control: private, no-store' );
                echo $contenu;
                exit;
            },
            'permission_callback' => '__return_true',
        ] );
    }

    private static function create_roles(): void {
        add_role( 'locagest_gardien',        'Gardien LocaGest',               [ 'read' => true ] );
        add_role( 'locagest_resp_location',  'Responsable location LocaGest',  [ 'read' => true ] );
        add_role( 'locagest_tresorier',      'Trésorier LocaGest',             [ 'read' => true ] );
        add_role( 'locagest_administrateur', 'Administrateur LocaGest',        [ 'read' => true ] );
    }

    private static function remove_roles(): void {
        foreach ( [ 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier', 'locagest_administrateur' ] as $role ) {
            remove_role( $role );
        }
    }

    // ── Factories ─────────────────────────────────────────────────────────────

    private function build_sejour_controller(): SejourController {
        $sejour_repo = new SejourRepository();
        $ligne_repo  = new LigneSejourRepository();

        return new SejourController(
            $sejour_repo,
            $this->sejour_svc,
            $this->facture_svc,
            $this->paiement_svc,
            $this->supplement_svc,
            $ligne_repo,
            $this->garde_svc,
        );
    }

    private function build_admin_controller(): AdminController {
        $tarif_repo  = new TarifPersonneRepository();
        $config_repo = new ConfigSiteRepository();
        $ligne_repo  = new LigneSejourRepository();
        $item_repo   = new ConfigItemRepository();
        $item_service = new ConfigItemService( $item_repo );
        return new AdminController( $tarif_repo, $config_repo, $ligne_repo, $item_service );
    }
}
