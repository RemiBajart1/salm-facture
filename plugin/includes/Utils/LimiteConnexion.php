<?php

declare(strict_types=1);

namespace Locagest\Utils;

/**
 * Anti force brute, branché sur l'authentification WordPress : couvre /auth/token,
 * wp-login.php et xmlrpc.php. Compteur par compte et adresse IP.
 */
class LimiteConnexion {

    public const CODE         = 'locagest_bloque';
    private const MAX_ECHECS  = 5;
    private const BLOCAGE_SEC = 900;

    /** Filtre `authenticate`, après la vérification du mot de passe : un compte bloqué est refusé même avec le bon. */
    public static function verifier( mixed $user, mixed $identifiant ): mixed {
        if ( $identifiant && (int) get_transient( self::cle( (string) $identifiant ) ) >= self::MAX_ECHECS ) {
            return new \WP_Error( self::CODE, 'Trop de tentatives. Réessayez dans 15 minutes.' );
        }
        return $user;
    }

    public static function echec( string $identifiant, mixed $erreur = null ): void {
        // Un refus pour blocage ne prolonge pas le blocage.
        if ( $erreur instanceof \WP_Error && $erreur->get_error_code() === self::CODE ) return;

        $cle = self::cle( $identifiant );
        set_transient( $cle, (int) get_transient( $cle ) + 1, self::BLOCAGE_SEC );
    }

    public static function reussite( string $identifiant ): void {
        delete_transient( self::cle( $identifiant ) );
    }

    /** Login et e-mail d'un même compte partagent le compteur. */
    private static function cle( string $identifiant ): string {
        $user   = get_user_by( 'login', $identifiant ) ?: get_user_by( 'email', $identifiant );
        $compte = $user ? 'id:' . $user->ID : 'nom:' . strtolower( sanitize_user( $identifiant, true ) );
        return 'locagest_login_' . md5( $compte . '|' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
    }
}
