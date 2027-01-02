<?php

declare(strict_types=1);

namespace Locagest\Utils;

use Locagest\Utils\Exceptions\InvalidInputException;

class DateSaisie {

    /** @throws InvalidInputException Si la date manque ou n'est pas au format AAAA-MM-JJ. */
    public static function obligatoire( mixed $valeur, string $objet ): string {
        $date = (string) $valeur;
        $lue  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
        if ( ! $lue || $lue->format( 'Y-m-d' ) !== $date ) {
            throw new InvalidInputException( "La date $objet est obligatoire." );
        }
        return $date;
    }

    /** Date d'un versement constaté : obligatoire, au format AAAA-MM-JJ, jamais future. */
    public static function passee( mixed $valeur, string $objet ): string {
        $date = (string) $valeur;
        $lue  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
        if ( ! $lue || $lue->format( 'Y-m-d' ) !== $date || $date > current_time( 'Y-m-d' ) ) {
            throw new InvalidInputException( "La date $objet est obligatoire et ne peut pas être future." );
        }
        return $date;
    }
}
