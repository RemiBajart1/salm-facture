<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\BonReservationService;
use Locagest\Service\SejourService;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;

/** Réservation : confirmation du séjour et bons de réservation (resp. location). */
class BonReservationController {

    private const NS = 'locagest/v1';

    public function __construct(
        private readonly BonReservationService $service,
        private readonly SejourService         $sejour_service,
    ) {}

    public function register_routes(): void {
        $resp = Auth::require_role( 'locagest_resp_location' );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/bons', [
            [ 'methods' => 'GET', 'callback' => [ $this, 'lister' ], 'permission_callback' => $resp ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'generer' ], 'permission_callback' => $resp ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/confirmer', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'confirmer' ],
            'permission_callback' => $resp,
        ] );
    }

    public function lister( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->lister( (int) $request['id'] ) );
    }

    public function generer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $params  = (array) $request->get_json_params();
            $acompte = isset( $params['montant_acompte'] ) && is_numeric( $params['montant_acompte'] )
                ? (float) $params['montant_acompte']
                : null;
            $result = $this->service->generer( (int) $request['id'], $acompte, (int) $request->get_param( '_jwt_user_id' ) );
            AuditLog::log( $request, 'bon_reservation.generer', [ 'sejour_id' => (int) $request['id'], 'numero' => $result['bons'][0]['numero'] ?? '' ] );
            return new \WP_REST_Response( $result, 201 );
        } );
    }

    public function confirmer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour = $this->sejour_service->confirmer( (int) $request['id'] );
            AuditLog::log( $request, 'sejour.confirmer', [ 'sejour_id' => (int) $request['id'] ] );
            return $sejour;
        } );
    }
}
