<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\TableauBordService;
use Locagest\Utils\ExceptionHandler;

class TableauBordController {

    public function __construct( private readonly TableauBordService $service ) {}

    public function register_routes(): void {
        register_rest_route( 'locagest/v1', '/tableau-de-bord', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'consulter' ],
            'permission_callback' => Auth::require_role( 'locagest_tresorier' ),
        ] );
    }

    public function consulter(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->consulter( current_time( 'Y-m-d' ) ) );
    }
}
