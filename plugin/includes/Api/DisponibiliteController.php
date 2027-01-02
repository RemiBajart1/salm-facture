<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\DisponibiliteService;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;

class DisponibiliteController {

    private const NS = 'locagest/v1';

    public function __construct( private readonly DisponibiliteService $service ) {}

    public function register_routes(): void {
        $resp    = Auth::require_role( 'locagest_resp_location' );
        $lecture = Auth::require_role( 'locagest_resp_location', 'locagest_gardien' );

        // Publique : calendrier du site, sans aucune donnée de locataire.
        $this->route( '/disponibilites', 'GET', 'publiques', '__return_true' );

        $this->route( '/indisponibilites', 'GET', 'lister', $lecture );
        $this->route( '/indisponibilites', 'POST', 'creer', $resp );
        $this->route( '/indisponibilites/(?P<id>\d+)', 'PUT', 'modifier', $resp );
        $this->route( '/indisponibilites/(?P<id>\d+)', 'DELETE', 'supprimer', $resp );
    }

    private function route( string $path, string $method, string $callback, callable|string $permission ): void {
        register_rest_route( self::NS, $path, [
            'methods'             => $method,
            'callback'            => [ $this, $callback ],
            'permission_callback' => $permission,
        ] );
    }

    public function publiques(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->occupations_publiques() );
    }

    public function lister(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->periodes() );
    }

    public function creer( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'indisponibilite.creer',
            fn() => $this->service->creer( (array) $request->get_json_params() ) );
    }

    public function modifier( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'indisponibilite.modifier',
            fn() => $this->service->modifier( (int) $request['id'], (array) $request->get_json_params() ) );
    }

    public function supprimer( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'indisponibilite.supprimer', function () use ( $request ) {
            $this->service->supprimer( (int) $request['id'] );
            return [ 'ok' => true ];
        } );
    }

    /** Exécute une modification et la trace si elle aboutit. */
    private function modification( \WP_REST_Request $request, string $action, callable $fn ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request, $action, $fn ) {
            $result = $fn();
            AuditLog::log( $request, $action, [ 'id' => $result['id'] ?? (int) $request['id'] ] );
            return $result;
        } );
    }
}
