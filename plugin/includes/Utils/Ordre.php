<?php

declare(strict_types=1);

namespace Locagest\Utils;

use Locagest\Utils\Exceptions\InvalidInputException;

class Ordre {

    /** Le nouvel ordre doit contenir exactement les identifiants attendus, une fois chacun. */
    public static function verifier( array $ids, array $attendu ): void {
        $ids     = array_map( 'intval', $ids );
        $attendu = array_map( 'intval', $attendu );
        sort( $ids );
        sort( $attendu );
        if ( $ids !== $attendu ) {
            throw new InvalidInputException( "La liste à réordonner n'est plus à jour, rechargez la page." );
        }
    }
}
