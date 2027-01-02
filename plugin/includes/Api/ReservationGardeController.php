<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\GardeService;
use Locagest\Service\ReservationGardeService;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;

class ReservationGardeController {

    private const NS = 'locagest/v1';

    public function __construct( private readonly ReservationGardeService $service ) {}

    public function register_routes(): void {
        $gardien = Auth::require_role( GardeService::ROLE );
        $lecture = Auth::require_role( GardeService::ROLE, 'locagest_resp_location' );

        $this->route( '/reservations-garde', 'GET', 'lister', $lecture );
        $this->route( '/reservations-garde', 'POST', 'reserver', $gardien );
        $this->route( '/reservations-garde/(?P<id>\d+)', 'PUT', 'modifier', $gardien );
        $this->route( '/reservations-garde/(?P<id>\d+)', 'DELETE', 'annuler', $gardien );
    }

    private function route( string $path, string $method, string $callback, callable $permission ): void {
        register_rest_route( self::NS, $path, [
            'methods'             => $method,
            'callback'            => [ $this, $callback ],
            'permission_callback' => $permission,
        ] );
    }

    public function lister( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->a_venir( (int) $request->get_param( '_jwt_user_id' ) ) );
    }

    public function reserver( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'reservation_garde.creer', fn( $user, $d ) =>
            $this->service->reserver( $user, $d['arrivee'] ?? null, $d['depart'] ?? null ) );
    }

    public function modifier( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'reservation_garde.modifier', fn( $user, $d ) =>
            $this->service->modifier( (int) $request['id'], $user, $d['arrivee'] ?? null, $d['depart'] ?? null ) );
    }

    public function annuler( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->modification( $request, 'reservation_garde.annuler', fn( $user ) =>
            $this->service->annuler( (int) $request['id'], $user ) );
    }

    private function modification( \WP_REST_Request $request, string $action, callable $fn ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request, $action, $fn ) {
            $fn( (int) $request->get_param( '_jwt_user_id' ), (array) $request->get_json_params() );
            AuditLog::log( $request, $action, $request->get_url_params() );
            return [ 'ok' => true ];
        } );
    }
}
