<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Repository\TarifPersonneRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Service\ConfigItemService;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

class AdminController {

    private const NS = 'locagest/v1';

    /** Réglages qui attendent un nombre (entier ou montant). */
    private const REGLAGES_ENTIERS  = [ 'min_personnes_defaut', 'min_personnes_journee', 'energie_nb_nuits', 'delai_reglement_jours', 'garde_rappel_1_jours', 'garde_rappel_2_jours' ];
    private const REGLAGES_MONTANTS = [ 'energie_prix_nuit', 'taxe_adulte_nuit', 'taxe_enfant_nuit', 'prix_journee_seule', 'prix_carte_membre' ];

    public function __construct(
        private readonly TarifPersonneRepository $tarif_repo,
        private readonly ConfigSiteRepository    $config_repo,
        private readonly LigneSejourRepository   $ligne_repo,
        private readonly ConfigItemService       $item_service,
    ) {}

    public function register_routes(): void {
        $tresorier     = Auth::require_role( 'locagest_tresorier' );
        $resp_tresor   = Auth::require_role( 'locagest_resp_location', 'locagest_tresorier' );
        $any_admin     = Auth::require_role( 'locagest_resp_location', 'locagest_tresorier', 'locagest_administrateur' );
        $items_read    = Auth::require_role( 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier', 'locagest_administrateur' );

        // Tarifs
        register_rest_route( self::NS, '/admin/tarifs', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'list_tarifs' ],
                'permission_callback' => $resp_tresor,
            ],
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'create_tarif' ],
                'permission_callback' => $tresorier,
            ],
        ] );

        register_rest_route( self::NS, '/admin/tarifs/(?P<id>\d+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [ $this, 'update_tarif' ],
                'permission_callback' => $tresorier,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [ $this, 'delete_tarif' ],
                'permission_callback' => $tresorier,
            ],
        ] );

        // Items catalogue
        register_rest_route( self::NS, '/admin/items', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'list_items' ],
                'permission_callback' => $items_read,
            ],
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'create_item' ],
                'permission_callback' => $any_admin,
            ],
        ] );

        register_rest_route( self::NS, '/admin/items/(?P<id>\d+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [ $this, 'update_item' ],
                'permission_callback' => $any_admin,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [ $this, 'delete_item' ],
                'permission_callback' => $any_admin,
            ],
        ] );

        // Lignes libres
        register_rest_route( self::NS, '/admin/lignes-libres', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'list_lignes_libres' ],
            'permission_callback' => $resp_tresor,
        ] );

        register_rest_route( self::NS, '/admin/lignes-libres/(?P<id>\d+)/promouvoir', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'promouvoir' ],
            'permission_callback' => $resp_tresor,
        ] );

        // Config site
        register_rest_route( self::NS, '/admin/config', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_config' ],
                'permission_callback' => $tresorier,
            ],
            [
                'methods'             => 'PATCH',
                'callback'            => [ $this, 'patch_config' ],
                'permission_callback' => $tresorier,
            ],
        ] );
    }

    public function list_tarifs(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->tarif_repo->find_all_actifs() );
    }

    public function create_tarif( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $data  = $this->valider_tarif( (array) $request->get_json_params() );
            $max_o = max( array_column( $this->tarif_repo->find_all_actifs(), 'ordre' ) ?: [0] );
            $id    = $this->tarif_repo->create( $data['nom'], (float) $data['prix_nuit'], $max_o + 1 );
            return new \WP_REST_Response( $this->tarif_repo->find_by_id( $id ), 201 );
        } );
    }

    public function delete_tarif( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id = (int) $request->get_param( 'id' );
            if ( ! $this->tarif_repo->find_by_id( $id ) ) throw new NotFoundException( "Tarif #$id introuvable." );
            if ( $this->tarif_repo->is_used( $id ) ) {
                throw new ConflictException( "Ce tarif est utilisé par des séjours existants. Vous pouvez uniquement le désactiver." );
            }
            $this->tarif_repo->hard_delete( $id );
            return new \WP_REST_Response( null, 204 );
        } );
    }

    public function update_tarif( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id   = (int) $request->get_param( 'id' );
            $data = $this->valider_tarif( (array) $request->get_json_params(), partiel: true );
            if ( ! $this->tarif_repo->find_by_id( $id ) ) throw new NotFoundException( "Tarif #$id introuvable." );
            $this->tarif_repo->update( $id, array_filter( [
                'nom'      => $data['nom']      ?? null,
                'prix_nuit'=> $data['prix_nuit'] ?? null,
                'ordre'    => $data['ordre']     ?? null,
                'actif'    => isset( $data['actif'] ) ? (int) $data['actif'] : null,
            ], fn( $v ) => $v !== null ) );
            return new \WP_REST_Response( $this->tarif_repo->find_by_id( $id ), 200 );
        } );
    }

    public function list_items(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->item_service->list_actifs() );
    }

    public function create_item( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $item = $this->item_service->create( (array) $request->get_json_params() );
            return new \WP_REST_Response( $item, 201 );
        } );
    }

    public function update_item( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() =>
            $this->item_service->update( (int) $request->get_param( 'id' ), (array) $request->get_json_params() )
        );
    }

    public function delete_item( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->item_service->delete( (int) $request->get_param( 'id' ) );
            return new \WP_REST_Response( null, 204 );
        } );
    }

    public function list_lignes_libres( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->item_service->lignes_en_attente( $this->est_tresorier( $request ) ) );
    }

    public function promouvoir( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id   = (int) $request->get_param( 'id' );
            $data = (array) $request->get_json_params();
            $item = $this->item_service->promouvoir( $id, $data, $this->est_tresorier( $request ) );
            AuditLog::log( $request, 'ligne_libre.promouvoir', [ 'ligne_id' => $id, 'montant' => $data['montant'] ?? null ] );
            return new \WP_REST_Response( $item, 200 );
        } );
    }

    private function est_tresorier( \WP_REST_Request $request ): bool {
        return in_array( 'locagest_tresorier', (array) $request->get_param( '_jwt_user_roles' ), true );
    }

    private function valider_reglage( string $cle, string $valeur ): void {
        if ( in_array( $cle, self::REGLAGES_ENTIERS, true ) && ! ctype_digit( $valeur ) ) {
            throw new InvalidInputException( "Réglage $cle : un nombre entier positif est requis." );
        }
        if ( in_array( $cle, self::REGLAGES_MONTANTS, true ) && ! preg_match( '/^(\d+(\.\d*)?|\.\d+)$/', $valeur ) ) {
            throw new InvalidInputException( "Réglage $cle : un montant positif est requis." );
        }
    }

    private function valider_tarif( array $data, bool $partiel = false ): array {
        if ( ! $partiel || isset( $data['nom'] ) ) {
            $data['nom'] = sanitize_text_field( (string) ( $data['nom'] ?? '' ) );
            if ( $data['nom'] === '' ) throw new InvalidInputException( 'Le nom du tarif est obligatoire.' );
        }
        if ( ! $partiel || isset( $data['prix_nuit'] ) ) {
            if ( ! is_numeric( $data['prix_nuit'] ?? null ) || $data['prix_nuit'] < 0 ) {
                throw new InvalidInputException( 'Le prix par nuit doit être un nombre positif.' );
            }
        }
        return $data;
    }

    public function get_config(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->config_repo->list_all() );
    }

    public function patch_config( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $body    = (array) $request->get_json_params();
            $entries = $body['entries'] ?? [];
            $map     = [];
            foreach ( $entries as $entry ) {
                if ( isset( $entry['cle'], $entry['valeur'] ) ) {
                    $cle    = sanitize_key( $entry['cle'] );
                    // Texte conservé tel quel (« enfants < 6 ans ») : échappé à l'affichage et dans les PDF, SQL préparé.
                    $valeur = trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $entry['valeur'] ) ) );
                    // Utilisée en en-tête d'e-mail.
                    if ( str_starts_with( $cle, 'email' ) && $valeur !== '' && ! is_email( $valeur ) ) {
                        throw new InvalidInputException( 'Adresse e-mail invalide.' );
                    }
                    $this->valider_reglage( $cle, $valeur );
                    $map[ $cle ] = $valeur;
                }
            }
            $this->config_repo->patch( $map );
            return new \WP_REST_Response( $this->config_repo->list_all(), 200 );
        } );
    }
}
