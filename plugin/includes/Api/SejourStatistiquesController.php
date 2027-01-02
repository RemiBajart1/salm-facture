<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Repository\SejourRepository;
use Locagest\Service\SejourStatistiquesService;
use Locagest\Utils\CacheStatistiques;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Exceptions\InvalidInputException;

/** Vue d'ensemble des séjours : totaux annuels et dates déjà prises. */
class SejourStatistiquesController {

    private const NS = 'locagest/v1';

    public function __construct(
        private readonly SejourStatistiquesService $service,
        private readonly SejourRepository          $sejour_repo,
    ) {}

    public function register_routes(): void {
        $permission = Auth::require_role( 'locagest_resp_location', 'locagest_tresorier' );

        register_rest_route( self::NS, '/sejours/statistiques', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'statistiques' ],
            // Chiffres d'affaires : trésorier seul.
            'permission_callback' => Auth::require_role( 'locagest_tresorier' ),
        ] );

        register_rest_route( self::NS, '/sejours/chevauchements', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'chevauchements' ],
            'permission_callback' => $permission,
        ] );
    }

    public function statistiques(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => CacheStatistiques::lire_ou_calculer(
            (int) current_time( 'Y' ),
            fn( int $annee ) => $this->service->calculer( $annee )
        ) );
    }

    public function chevauchements( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $debut = (string) $request->get_param( 'date_debut' );
            $fin   = (string) $request->get_param( 'date_fin' );
            if ( ! $debut || ! $fin ) throw new InvalidInputException( 'Les dates de début et de fin sont obligatoires.' );

            return $this->sejour_repo->find_chevauchements( $debut, $fin, (int) $request->get_param( 'exclure' ) );
        } );
    }
}
