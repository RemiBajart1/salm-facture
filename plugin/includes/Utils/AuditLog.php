<?php

declare(strict_types=1);

namespace Locagest\Utils;

/** Trace des actions de modification (exigence d'audit). */
class AuditLog {

    public static function log( \WP_REST_Request $request, string $action, array $contexte = [] ): void {
        error_log( sprintf(
            '[LocaGest][AUDIT] user=%d action=%s %s',
            (int) $request->get_param( '_jwt_user_id' ),
            $action,
            wp_json_encode( $contexte )
        ) );
    }

    public static function connexion( string $identifiant ): void {
        self::ecrire_connexion( 'connexion', $identifiant );
    }

    public static function echec_connexion( string $identifiant ): void {
        self::ecrire_connexion( 'connexion.echec', $identifiant );
    }

    /**
     * Filtre rest_post_dispatch : trace toute requête de modification de l'API LocaGest,
     * y compris les routes ajoutées plus tard. La connexion est tracée à part.
     */
    public static function tracer_modification( mixed $response, mixed $server, \WP_REST_Request $request ): mixed {
        $route = $request->get_route();
        if ( str_starts_with( $route, '/locagest/v1/' ) && $route !== '/locagest/v1/auth/token'
            && ! in_array( $request->get_method(), [ 'GET', 'HEAD', 'OPTIONS' ], true ) ) {
            $statut = $response->get_status();
            error_log( sprintf(
                '[LocaGest][AUDIT] user=%d %s %s status=%d',
                // Non authentifiée : l'identifiant du corps de requête n'est pas fiable.
                $statut === 401 || $route === '/locagest/v1/helloasso/notification' ? 0 : (int) $request->get_param( '_jwt_user_id' ),
                $request->get_method(),
                $route,
                $statut
            ) );
        }
        return $response;
    }

    private static function ecrire_connexion( string $action, string $identifiant ): void {
        // Encodage JSON : un identifiant saisi ne peut pas forger de ligne de log.
        error_log( sprintf(
            '[LocaGest][AUDIT] action=%s identifiant=%s ip=%s',
            $action,
            wp_json_encode( $identifiant ),
            wp_json_encode( $_SERVER['REMOTE_ADDR'] ?? '' )
        ) );
    }
}
