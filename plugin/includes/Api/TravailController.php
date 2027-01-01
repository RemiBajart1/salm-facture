<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\PieceService;
use Locagest\Service\TravailService;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Upload;

/** Travaux (gardiens) et pièces de la maison (administrateur). */
class TravailController {

    private const NS = 'locagest/v1';

    public function __construct(
        private readonly TravailService $travaux,
        private readonly PieceService   $pieces,
    ) {}

    public function register_routes(): void {
        $gardien = Auth::require_role( 'locagest_gardien' );
        $admin   = Auth::require_role( 'locagest_administrateur' );
        $lecture = Auth::require_role( 'locagest_gardien', 'locagest_administrateur' );

        $this->route( '/travaux', 'GET', $gardien, fn() => $this->travaux->lister() );
        $this->route( '/travaux', 'POST', $gardien, fn( $r ) => [ 'id' => $this->travaux->creer( $this->corps( $r ), $this->user( $r ) ) ] );
        $this->route( '/travaux/(?P<id>\d+)', 'GET', $gardien, fn( $r ) => $this->travaux->consulter( (int) $r['id'] ) );
        $this->route( '/travaux/(?P<id>\d+)', 'PUT', $gardien, fn( $r ) => $this->travaux->modifier( (int) $r['id'], $this->corps( $r ) ) );
        $this->route( '/travaux/(?P<id>\d+)/photos', 'POST', $gardien, fn( $r ) => $this->travaux->ajouter_photos(
            (int) $r['id'], Upload::images( $r->get_file_params()['photo'] ?? null ), $this->user( $r )
        ) );
        $this->route( '/travaux/(?P<id>\d+)/photos/(?P<photo>\d+)', 'DELETE', $gardien,
            fn( $r ) => $this->travaux->supprimer_photo( (int) $r['id'], (int) $r['photo'] ) );
        $this->route( '/travaux/(?P<id>\d+)/reponses', 'POST', $gardien,
            fn( $r ) => $this->travaux->repondre( (int) $r['id'], $this->corps( $r ), $this->user( $r ) ) );
        $this->route( '/travaux/(?P<id>\d+)/reponses/(?P<reponse>\d+)', 'PUT', $gardien,
            fn( $r ) => $this->travaux->modifier_reponse( (int) $r['id'], (int) $r['reponse'], $this->corps( $r ) ) );

        $this->route( '/pieces', 'GET', $lecture, fn() => $this->pieces->lister() );
        $this->route( '/admin/pieces/categories', 'POST', $admin,
            fn( $r ) => [ 'id' => $this->pieces->creer_categorie( $this->corps( $r )['nom'] ?? null ) ] );
        $this->route( '/admin/pieces/categories/ordre', 'PUT', $admin,
            fn( $r ) => $this->pieces->ordonner_categories( (array) ( $this->corps( $r )['ids'] ?? [] ) ) );
        $this->route( '/admin/pieces/categories/(?P<id>\d+)', 'PUT', $admin,
            fn( $r ) => $this->pieces->renommer_categorie( (int) $r['id'], $this->corps( $r )['nom'] ?? null ) );
        $this->route( '/admin/pieces/categories/(?P<id>\d+)', 'DELETE', $admin,
            fn( $r ) => $this->pieces->retirer_categorie( (int) $r['id'] ) );
        $this->route( '/admin/pieces/categories/(?P<id>\d+)/pieces', 'POST', $admin,
            fn( $r ) => [ 'id' => $this->pieces->creer_piece( (int) $r['id'], $this->corps( $r )['nom'] ?? null ) ] );
        $this->route( '/admin/pieces/ordre', 'PUT', $admin,
            fn( $r ) => $this->pieces->ordonner_pieces( (array) ( $this->corps( $r )['ids'] ?? [] ) ) );
        $this->route( '/admin/pieces/(?P<id>\d+)', 'PUT', $admin,
            fn( $r ) => $this->pieces->renommer_piece( (int) $r['id'], $this->corps( $r )['nom'] ?? null ) );
        $this->route( '/admin/pieces/(?P<id>\d+)', 'DELETE', $admin, fn( $r ) => $this->pieces->retirer_piece( (int) $r['id'] ) );
    }

    private function route( string $path, string $method, callable $permission, \Closure $action ): void {
        register_rest_route( self::NS, $path, [
            'methods'             => $method,
            'callback'            => fn( \WP_REST_Request $r ) => ExceptionHandler::handle( fn() => $action( $r ) ?? [ 'ok' => true ] ),
            'permission_callback' => $permission,
        ] );
    }

    private function corps( \WP_REST_Request $request ): array {
        return (array) $request->get_json_params();
    }

    private function user( \WP_REST_Request $request ): int {
        return (int) $request->get_param( '_jwt_user_id' );
    }
}
