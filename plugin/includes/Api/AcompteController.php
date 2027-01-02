<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\AcompteService;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Upload;

/** Réception de l'acompte : resp. location et trésorier (virement : trésorier, contrôlé par le service). */
class AcompteController {

    private const NS = 'locagest/v1';

    public function __construct( private readonly AcompteService $service ) {}

    public function register_routes(): void {
        $resp  = Auth::require_role( 'locagest_resp_location', 'locagest_tresorier' );
        $route = fn( string $methode, string $callback ) => [
            'methods'             => $methode,
            'callback'            => [ $this, $callback ],
            'permission_callback' => $resp,
        ];

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/acompte', [
            $route( 'GET', 'get' ),
            // POST et non PUT : PHP ne lit les fichiers multipart que sur un POST.
            $route( 'POST', 'enregistrer' ),
            $route( 'DELETE', 'supprimer' ),
        ] );
    }

    public function get( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->consulter( (int) $request['id'] ) );
    }

    public function enregistrer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $raw = $request->get_file_params()['photo'] ?? null;
            return $this->service->enregistrer(
                (int) $request['id'],
                $request->get_body_params(),
                $raw ? Upload::images( $raw ) : [],
                $this->est_tresorier( $request ),
                ! empty( $request->get_body_params()['envoyer_email'] )
            );
        } );
    }

    public function supprimer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->service->supprimer( (int) $request['id'], $this->est_tresorier( $request ) ) );
    }

    private function est_tresorier( \WP_REST_Request $request ): bool {
        return in_array( 'locagest_tresorier', (array) $request->get_param( '_jwt_user_roles' ), true );
    }
}
