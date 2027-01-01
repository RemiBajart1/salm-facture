<?php

declare(strict_types=1);

namespace Locagest\Utils;

/** Exécute des écritures en tout ou rien. Ne pas imbriquer : MariaDB validerait la première. */
class Transaction {

    public function executer( callable $ecritures ): mixed {
        global $wpdb;
        self::verifier( $wpdb->query( 'START TRANSACTION' ) );
        try {
            $resultat = $ecritures();
            self::verifier( $wpdb->query( 'COMMIT' ) );
            return $resultat;
        } catch ( \Throwable $e ) {
            $wpdb->query( 'ROLLBACK' );
            throw $e;
        }
    }

    /** `$wpdb` signale un échec par `false`, sans exception : sans ce contrôle, rien ne serait annulé. */
    public static function verifier( mixed $resultat ): void {
        if ( $resultat === false ) {
            throw new \RuntimeException( 'Écriture en base en échec.' );
        }
    }
}
