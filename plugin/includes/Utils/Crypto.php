<?php

declare(strict_types=1);

namespace Locagest\Utils;

use Locagest\Utils\Exceptions\LocagestException;

/** Chiffrement au repos des fichiers sensibles (factures, bons, photos de chèques). */
class Crypto {

    private const PREFIXE = 'LGENC1';

    public static function est_configure(): bool {
        return defined( 'LOCAGEST_ENCRYPTION_KEY' ) && strlen( (string) LOCAGEST_ENCRYPTION_KEY ) >= 32;
    }

    public static function chiffrer( string $clair ): string {
        $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        return self::PREFIXE . $nonce . sodium_crypto_secretbox( $clair, $nonce, self::cle() );
    }

    /** Un contenu sans préfixe a été écrit avant le chiffrement : il est rendu tel quel. */
    public static function dechiffrer( string $contenu ): string {
        if ( ! str_starts_with( $contenu, self::PREFIXE ) ) return $contenu;

        $nonce = substr( $contenu, strlen( self::PREFIXE ), SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $clair = sodium_crypto_secretbox_open(
            substr( $contenu, strlen( self::PREFIXE ) + SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
            $nonce,
            self::cle()
        );
        if ( $clair === false ) {
            throw new LocagestException( 'Fichier illisible : clé de chiffrement différente ou fichier altéré.' );
        }
        return $clair;
    }

    /** Refuser plutôt qu'écrire en clair. À appeler avant toute opération qui produira un fichier. */
    public static function exiger_cle(): void {
        if ( ! self::est_configure() ) {
            throw new LocagestException( 'Clé de chiffrement absente : définissez LOCAGEST_ENCRYPTION_KEY (32 caractères minimum) dans wp-config.php.' );
        }
    }

    private static function cle(): string {
        self::exiger_cle();
        return hash( 'sha256', (string) LOCAGEST_ENCRYPTION_KEY, true );
    }
}
