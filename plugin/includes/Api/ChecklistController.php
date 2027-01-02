<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\ChecklistService;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;

class ChecklistController {

    private const NS = 'locagest/v1';

    public function __construct( private readonly ChecklistService $service ) {}

    public function register_routes(): void {
        $admin   = Auth::require_role( 'locagest_administrateur' );
        $gardien = Auth::require_role( 'locagest_gardien' );

        $this->route( '/sejours/(?P<id>\d+)/checklists', 'GET', 'pour_sejour', $gardien );
        $this->route( '/sejours/(?P<id>\d+)/checklists/items/(?P<item>\d+)', 'PUT', 'saisir', $gardien );

        $this->route( '/admin/checklists', 'GET', 'lister', $admin );
        $this->route( '/admin/checklists', 'POST', 'creer_liste', $admin );
        $this->route( '/admin/checklists/ordre', 'PUT', 'ordonner_listes', $admin );
        $this->route( '/admin/checklists/(?P<id>\d+)', 'PUT', 'renommer_liste', $admin );
        $this->route( '/admin/checklists/(?P<id>\d+)', 'DELETE', 'supprimer_liste', $admin );
        $this->route( '/admin/checklists/(?P<id>\d+)/items', 'POST', 'creer_item', $admin );
        $this->route( '/admin/checklists/items/ordre', 'PUT', 'ordonner_items', $admin );
        $this->route( '/admin/checklists/items/(?P<id>\d+)', 'PUT', 'modifier_item', $admin );
        $this->route( '/admin/checklists/items/(?P<id>\d+)', 'DELETE', 'supprimer_item', $admin );
    }

    private function route( string $path, string $method, string $callback, callable $permission ): void {
        register_rest_route( self::NS, $path, [
            'methods'             => $method,
            'callback'            => [ $this, $callback ],
            'permission_callback' => $permission,
        ] );
    }

    public function pour_sejour( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->pour_sejour( (int) $request['id'], Auth::est_gestionnaire( $request ), (int) $request->get_param( '_jwt_user_id' ) ) );
    }

    public function saisir( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist.saisie', fn() => $this->service->saisir(
            (int) $request['id'],
            (int) $request['item'],
            $this->texte( $request, 'valeur' ),
            (int) $request->get_param( '_jwt_user_id' )
        ) );
    }

    public function lister(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->lister() );
    }

    public function creer_liste( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist.creer', fn() => [
            'id' => $this->service->creer_liste( $this->texte( $request, 'nom' ) ),
        ] );
    }

    public function renommer_liste( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist.renommer',
            fn() => $this->service->renommer_liste( (int) $request['id'], $this->texte( $request, 'nom' ) ) );
    }

    public function supprimer_liste( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist.supprimer',
            fn() => $this->service->supprimer_liste( (int) $request['id'], filter_var( $request->get_param( 'force' ), FILTER_VALIDATE_BOOLEAN ) ) );
    }

    public function ordonner_listes( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist.ordonner',
            fn() => $this->service->ordonner_listes( $this->ids( $request ) ) );
    }

    public function creer_item( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist_item.creer', fn() => [
            'id' => $this->service->creer_item( (int) $request['id'], $this->texte( $request, 'libelle' ), $this->texte( $request, 'type' ) ),
        ] );
    }

    public function modifier_item( \WP_REST_Request $request ): \WP_REST_Response {
        $aide = isset( ( (array) $request->get_json_params() )['aide'] ) ? $this->texte( $request, 'aide' ) : null;
        return $this->modification( $request, 'checklist_item.modifier',
            fn() => $this->service->modifier_item( (int) $request['id'], $this->texte( $request, 'libelle' ), $this->texte( $request, 'type' ), $aide ) );
    }

    public function supprimer_item( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist_item.supprimer',
            fn() => $this->service->supprimer_item( (int) $request['id'], filter_var( $request->get_param( 'force' ), FILTER_VALIDATE_BOOLEAN ) ) );
    }

    public function ordonner_items( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'checklist_item.ordonner',
            fn() => $this->service->ordonner_items( $this->ids( $request ) ) );
    }

    /** Exécute une modification et la trace si elle aboutit. */
    private function modification( \WP_REST_Request $request, string $action, callable $fn ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request, $action, $fn ) {
            $result = $fn();
            AuditLog::log( $request, $action, $request->get_url_params() + (array) $request->get_json_params() );
            return $result ?? [ 'ok' => true ];
        } );
    }

    private function texte( \WP_REST_Request $request, string $champ ): string {
        // Texte conservé tel quel (« <60° ») : React échappe à l'affichage, le SQL est préparé.
        $valeur = (string) ( ( (array) $request->get_json_params() )[ $champ ] ?? '' );
        return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', ' ', wp_check_invalid_utf8( $valeur ) ) );
    }

    private function ids( \WP_REST_Request $request ): array {
        return array_map( 'intval', (array) ( ( (array) $request->get_json_params() )['ids'] ?? [] ) );
    }
}
