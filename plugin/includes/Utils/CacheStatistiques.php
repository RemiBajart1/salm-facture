<?php

declare(strict_types=1);

namespace Locagest\Utils;

/**
 * Cache des totaux de la page « Séjours et factures » (transient WordPress).
 * Vidé après toute requête de modification de l'API : nouveau séjour, modification, confirmation,
 * annulation, facture, suppléments, tarifs et configuration.
 */
class CacheStatistiques {

    private const CLE = 'locagest_statistiques_sejours';

    /** Filet de sécurité pour une écriture faite hors de l'API. */
    private const DUREE = 86400;

    public static function lire_ou_calculer( int $annee, callable $calcul ): array {
        $cache = get_transient( self::CLE );
        // « Planifiés » dépend du jour : un total de la veille est recalculé.
        $jour = current_time( 'Y-m-d' );
        if ( is_array( $cache ) && ( $cache['annee'] ?? null ) === $annee && ( $cache['jour'] ?? null ) === $jour ) {
            return array_diff_key( $cache, [ 'jour' => null ] );
        }

        $valeurs = $calcul( $annee );
        set_transient( self::CLE, $valeurs + [ 'jour' => $jour ], self::DUREE );
        return $valeurs;
    }

    /** Filtre `rest_post_dispatch` : une requête en échec vide aussi le cache, elle a pu écrire en partie. */
    public static function vider_apres_modification( mixed $response, mixed $server, \WP_REST_Request $request ): mixed {
        if ( str_starts_with( $request->get_route(), '/locagest/v1/' )
            && ! in_array( $request->get_method(), [ 'GET', 'HEAD', 'OPTIONS' ], true ) ) {
            delete_transient( self::CLE );
        }
        return $response;
    }
}
