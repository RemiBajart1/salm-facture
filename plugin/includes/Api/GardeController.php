<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\GardeService;
use Locagest\Service\Presence;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;

class GardeController {

    private const NS = 'locagest/v1';

    public function __construct( private readonly GardeService $service ) {}

    public function register_routes(): void {
        $gardien = Auth::require_role( GardeService::ROLE );
        $resp    = Auth::require_role( 'locagest_resp_location' );

        $this->route( '/gardiens', 'GET', 'gardiens', $resp );
        $this->route( '/sejours/(?P<id>\d+)/gardes/moi', 'POST', 'prendre', $gardien );
        $this->route( '/sejours/(?P<id>\d+)/gardes/moi', 'DELETE', 'se_desister', $gardien );
        $this->route( '/sejours/(?P<id>\d+)/gardes/(?P<user>\d+)', 'POST', 'affecter', $resp );
        $this->route( '/sejours/(?P<id>\d+)/gardes/(?P<user>\d+)', 'DELETE', 'retirer', $resp );
    }

    private function route( string $path, string $method, string $callback, callable $permission ): void {
        register_rest_route( self::NS, $path, [
            'methods'             => $method,
            'callback'            => [ $this, $callback ],
            'permission_callback' => $permission,
        ] );
    }

    public function gardiens(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->gardiens() );
    }

    public function prendre( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'garde.prendre', function () use ( $request ) {
            $data     = (array) $request->get_json_params();
            $presence = isset( $data['arrivee'] ) || isset( $data['depart'] )
                ? Presence::creneau( $data['arrivee'] ?? null, $data['depart'] ?? null )
                : null;
            $this->service->prendre( (int) $request['id'], (int) $request->get_param( '_jwt_user_id' ), $presence );
        } );
    }

    public function se_desister( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'garde.desister',
            fn() => $this->service->se_desister( (int) $request['id'], (int) $request->get_param( '_jwt_user_id' ) ) );
    }

    public function affecter( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'garde.affecter',
            fn() => $this->service->affecter( (int) $request['id'], (int) $request['user'] ) );
    }

    public function retirer( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'garde.retirer',
            fn() => $this->service->retirer( (int) $request['id'], (int) $request['user'] ) );
    }

    /** Exécute une modification et la trace si elle aboutit. */
    private function modification( \WP_REST_Request $request, string $action, callable $fn ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request, $action, $fn ) {
            $result = $fn();
            AuditLog::log( $request, $action, $request->get_url_params() );
            return $result ?? [ 'ok' => true ];
        } );
    }
}
