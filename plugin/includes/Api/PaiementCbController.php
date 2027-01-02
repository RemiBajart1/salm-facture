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
        $lecture = Auth::require_role( 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier' );
        $saisie  = Auth::require_role( ...array_values( self::ROLES ) );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements-cb', [
            [ 'methods' => 'GET', 'callback' => [ $this, 'etat' ], 'permission_callback' => $lecture ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'demander' ], 'permission_callback' => $saisie ],
        ] );
        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements-cb/envoyer', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'envoyer' ],
            'permission_callback' => $saisie,
        ] );
        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements-cb/verifier', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'verifier' ],
            'permission_callback' => $lecture,
        ] );
        // Publique : HelloAsso n'a pas de compte ; rien n'est cru sans revérification.
        register_rest_route( self::NS, '/helloasso/notification', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'notifier' ],
            'permission_callback' => '__return_true',
        ] );
    }

    public function etat( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->controler_acces( $request );
            return $this->service->etat( (int) $request->get_param( 'id' ) );
        } );
    }

    public function demander( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            [ $id, $objet, $montant, $auteur ] = $this->saisie( $request );
            $demande = $this->service->demander( $id, $objet, $montant, $auteur );
            return new \WP_REST_Response( [
                'objet'   => $demande['objet'],
                'montant' => $demande['montant'],
                'lien'    => $demande['url'],
                'qr'      => $demande['qr'],
            ], 201 );
        } );
    }

    public function envoyer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->service->envoyer( ...$this->saisie( $request ) );
            return new \WP_REST_Response( null, 204 );
        } );
    }

    private function controler_acces( \WP_REST_Request $request ): void {
        $roles = (array) $request->get_param( '_jwt_user_roles' );
        if ( array_intersect( $roles, [ 'locagest_resp_location', 'locagest_tresorier' ] ) ) return;
        $this->service->exiger_visible_au_gardien( (int) $request->get_param( 'id' ) );
    }

    /** @return array [ séjour, objet, montant, auteur ], après contrôle du rôle */
    private function saisie( \WP_REST_Request $request ): array {
        $corps = (array) $request->get_json_params();
        $objet = (string) ( $corps['objet'] ?? '' );
        $role  = self::ROLES[ $objet ] ?? null;
        if ( $role && ! in_array( $role, (array) $request->get_param( '_jwt_user_roles' ), true ) ) {
            throw new ForbiddenException( "Le resp. location propose l'acompte, le gardien le solde." );
        }
        $this->controler_acces( $request );
        return [ (int) $request->get_param( 'id' ), $objet, $corps['montant'] ?? null, (int) $request->get_param( '_jwt_user_id' ) ];
    }

    public function verifier( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->controler_acces( $request );
            return [ 'nouveaux' => $this->service->verifier( (int) $request->get_param( 'id' ) ) ];
        } );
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
