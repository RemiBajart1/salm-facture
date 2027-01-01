<?php

declare(strict_types=1);

namespace Locagest\Utils;

use Locagest\Utils\Exceptions\InvalidInputException;

class Texte {

    /**
     * Nettoie un texte saisi en gardant les retours à la ligne. Le reste est conservé tel quel
     * (« <60° ») : React échappe à l'affichage, le SQL est préparé.
     */
    public static function nettoyer( mixed $valeur, int $max, string $champ, bool $obligatoire = false ): string {
        $texte = is_string( $valeur ) ? wp_check_invalid_utf8( $valeur ) : '';
        $texte = trim( (string) preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]/', ' ', str_replace( "\r\n", "\n", $texte ) ) );
        if ( $obligatoire && $texte === '' ) {
            throw new InvalidInputException( "$champ est obligatoire." );
        }
        if ( mb_strlen( $texte ) > $max ) {
            throw new InvalidInputException( "$champ dépasse $max caractères." );
        }
        return $texte;
    }
}
