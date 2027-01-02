<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\PaiementCbService;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Exceptions\ForbiddenException;

class PaiementCbController {

    private const NS = 'locagest/v1';

    /** Qui propose quoi. */
    private const ROLES = [ 'ACOMPTE' => 'locagest_resp_location', 'SOLDE' => 'locagest_gardien' ];

    public function __construct( private readonly PaiementCbService $service ) {}

    public function register_routes(): void {
        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements-cb', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'demander' ],
            'permission_callback' => Auth::require_role( ...array_values( self::ROLES ) ),
        ] );
        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements-cb/verifier', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'verifier' ],
            'permission_callback' => Auth::require_role( 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier' ),
        ] );
        // Publique : HelloAsso n'a pas de compte ; rien n'est cru sans revérification.
        register_rest_route( self::NS, '/helloasso/notification', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'notifier' ],
            'permission_callback' => '__return_true',
        ] );
    }

    public function demander( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $corps = (array) $request->get_json_params();
            $objet = (string) ( $corps['objet'] ?? '' );
            $role  = self::ROLES[ $objet ] ?? null;
            if ( $role && ! in_array( $role, (array) $request->get_param( '_jwt_user_roles' ), true ) ) {
                throw new ForbiddenException( "Le resp. location propose l'acompte, le gardien le solde." );
            }
            $demande = $this->service->demander(
                (int) $request->get_param( 'id' ), $objet, $corps['montant'] ?? null, (int) $request->get_param( '_jwt_user_id' )
            );
            return new \WP_REST_Response( [
                'objet'   => $demande['objet'],
                'montant' => $demande['montant'],
                'lien'    => PagePaiement::adresse( $demande['jeton'] ),
            ], 201 );
        } );
    }

    public function verifier( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => [ 'nouveaux' => $this->service->verifier( (int) $request->get_param( 'id' ) ) ] );
    }

    /** Une erreur répond autre chose que 200 : HelloAsso renverra la notification. */
    public function notifier( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $corps = (array) $request->get_json_params();
            $jeton = $corps['metadata']['jeton'] ?? null;
            if ( is_string( $jeton ) ) $this->service->notifier( $jeton );
            return new \WP_REST_Response( null, 200 );
        } );
    }
}
