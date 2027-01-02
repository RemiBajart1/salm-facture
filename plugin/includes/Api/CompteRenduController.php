<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\CompteRenduService;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Upload;

class CompteRenduController {

    private const NS = 'locagest/v1';

    public function __construct( private readonly CompteRenduService $service ) {}

    public function register_routes(): void {
        $lecture = Auth::require_role( 'locagest_gardien', 'locagest_resp_location' );
        $gardien = Auth::require_role( 'locagest_gardien' );
        $base    = '/sejours/(?P<id>\d+)/compte-rendu';

        register_rest_route( self::NS, $base, [
            [ 'methods' => 'GET', 'callback' => [ $this, 'consulter' ], 'permission_callback' => $lecture ],
            [ 'methods' => 'PUT', 'callback' => [ $this, 'enregistrer' ], 'permission_callback' => $gardien ],
        ] );
        register_rest_route( self::NS, "$base/photos", [
            'methods' => 'POST', 'callback' => [ $this, 'ajouter_photos' ], 'permission_callback' => $gardien,
        ] );
        register_rest_route( self::NS, "$base/photos/(?P<photo>\d+)", [
            'methods' => 'DELETE', 'callback' => [ $this, 'supprimer_photo' ], 'permission_callback' => $gardien,
        ] );
    }

    public function consulter( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle(
            fn() => $this->service->consulter( (int) $request['id'], Auth::est_gestionnaire( $request ), (int) $request->get_param( '_jwt_user_id' ) )
        );
    }

    public function enregistrer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $corps   = (array) $request->get_json_params();
            $version = $this->service->enregistrer(
                (int) $request['id'],
                $corps['commentaire'] ?? null,
                isset( $corps['version'] ) ? (int) $corps['version'] : null,
                (int) $request->get_param( '_jwt_user_id' )
            );
            return [ 'version' => $version ];
        } );
    }

    public function ajouter_photos( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->service->ajouter_photos(
                (int) $request['id'],
                Upload::images( $request->get_file_params()['photo'] ?? null ),
                (int) $request->get_param( '_jwt_user_id' )
            );
            return [ 'ok' => true ];
        } );
    }

    public function supprimer_photo( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->service->supprimer_photo( (int) $request['id'], (int) $request['photo'], (int) $request->get_param( '_jwt_user_id' ) );
            return [ 'ok' => true ];
        } );
    }
}
