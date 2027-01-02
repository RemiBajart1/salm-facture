<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\SignalementService;
use Locagest\Utils\ExceptionHandler;

class SignalementController {

    public function __construct( private readonly SignalementService $service ) {}

    public function register_routes(): void {
        register_rest_route( 'locagest/v1', '/signalements', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'creer' ],
            'permission_callback' => Auth::require_role( 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier', 'locagest_administrateur' ),
        ] );
    }

    public function creer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => new \WP_REST_Response( $this->service->creer(
            (array) $request->get_json_params(),
            (int) $request->get_param( '_jwt_user_id' ),
            (array) $request->get_param( '_jwt_user_roles' ),
            (string) $request->get_header( 'User-Agent' )
        ), 201 ) );
    }
}
