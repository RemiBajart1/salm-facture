<?php

declare(strict_types=1);

namespace Locagest\Repository;

use Locagest\Utils\Crypto;

/**
 * Identifiants HelloAsso, dans une option WordPress à part de `config_site` :
 * celle-ci est renvoyée en entier par l'API, et le secret ne doit jamais sortir.
 */
class HelloAssoConfigRepository {

    private const OPTION = 'locagest_helloasso';

    /** @return array{organisation:string,client_id:string,secret_defini:bool} */
    public function lire(): array {
        $config = (array) get_option( self::OPTION, [] );
        return [
            'organisation'  => (string) ( $config['organisation'] ?? '' ),
            'client_id'     => (string) ( $config['client_id'] ?? '' ),
            'secret_defini' => ! empty( $config['secret'] ),
        ];
    }

    public function secret(): string {
        $chiffre = (string) ( ( (array) get_option( self::OPTION, [] ) )['secret'] ?? '' );
        return $chiffre === '' ? '' : Crypto::dechiffrer( (string) base64_decode( $chiffre, true ) );
    }

    public function enregistrer( string $organisation, string $client_id, #[\SensitiveParameter] string $secret ): void {
        update_option( self::OPTION, [
            'organisation' => $organisation,
            'client_id'    => $client_id,
            'secret'       => base64_encode( Crypto::chiffrer( $secret ) ),
        ], false );
    }
}
