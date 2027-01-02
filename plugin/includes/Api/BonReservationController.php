<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\BonReservationService;
use Locagest\Service\PaiementCbService;
use Locagest\Service\SejourService;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\ForbiddenException;

/** Réservation : confirmation du séjour et bons de réservation (resp. location). */
class BonReservationController {

    private const NS = 'locagest/v1';

    public function __construct(
        private readonly BonReservationService $service,
        private readonly SejourService         $sejour_service,
        private readonly ?PaiementCbService    $paiement_cb = null,
    ) {}

    public function register_routes(): void {
        $resp = Auth::require_role( 'locagest_resp_location' );

        $lecture = Auth::require_role( 'locagest_resp_location', 'locagest_gardien' );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/bons', [
            [ 'methods' => 'GET', 'callback' => [ $this, 'lister' ], 'permission_callback' => $lecture ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'generer' ], 'permission_callback' => $resp ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/confirmer', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'confirmer' ],
            'permission_callback' => $resp,
        ] );
    }

    public function lister( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id = (int) $request['id'];
            if ( in_array( 'locagest_resp_location', (array) $request->get_param( '_jwt_user_roles' ), true ) ) {
                return $this->service->lister( $id );
            }
            // Gardien : seulement après confirmation, et seulement le bon valide.
            $sejour = $this->sejour_service->find_or_fail( $id );
            if ( SejourService::jamais_confirme( $sejour ) ) {
                throw new ForbiddenException( "La réservation n'est pas encore confirmée." );
            }
            if ( ( $sejour['statut'] ?? '' ) === 'ANNULE' ) {
                throw new ForbiddenException( 'Ce séjour est annulé.' );
            }
            $reservation         = $this->service->lister( $id );
            $reservation['bons'] = array_slice( $reservation['bons'], 0, 1 );
            return $reservation;
        } );
    }

    public function generer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $params  = (array) $request->get_json_params();
            $saisi   = $params['montant_acompte'] ?? null;
            // Un montant illisible ne doit pas être remplacé en silence par l'acompte proposé.
            if ( $saisi !== null && ! is_numeric( $saisi ) ) {
                throw new InvalidInputException( "Indiquez un montant d'acompte valide." );
            }
            $acompte = $saisi === null ? null : (float) $saisi;
            $result = $this->service->generer( (int) $request['id'], $acompte, (int) $request->get_param( '_jwt_user_id' ) );
            // Le bon existe déjà : un échec ici ne doit pas pousser à en générer un second.
            // « Vérifier le paiement » rétablira la facture d'acompte.
            try {
                if ( $acompte !== null ) $this->paiement_cb?->completer_acompte( (int) $request['id'] );
            } catch ( \Throwable $e ) {
                error_log( sprintf( '[LocaGest][ERREUR] Facture d\'acompte non établie, séjour #%d : %s', (int) $request['id'], $e->getMessage() ) );
            }
            AuditLog::log( $request, 'bon_reservation.generer', [ 'sejour_id' => (int) $request['id'], 'numero' => $result['bons'][0]['numero'] ?? '' ] );
            return new \WP_REST_Response( $result, 201 );
        } );
    }

    public function confirmer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour = $this->sejour_service->confirmer( (int) $request['id'] );
            do_action( 'locagest_sejour_confirme', (int) $request['id'] );
            AuditLog::log( $request, 'sejour.confirmer', [ 'sejour_id' => (int) $request['id'] ] );
            return $sejour;
        } );
    }
}
