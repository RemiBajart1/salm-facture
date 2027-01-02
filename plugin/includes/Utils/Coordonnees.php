<?php

declare(strict_types=1);

namespace Locagest\Utils;

use Locagest\Utils\Exceptions\InvalidInputException;

/** Coordonnées d'un locataire : contrôle de la saisie et adresse complète. */
class Coordonnees {

    /** Champ => [ libellé, longueur maximale ]. */
    private const CHAMPS = [
        'telephone'   => [ 'Le téléphone', 50 ],
        'adresse'     => [ "L'adresse", 500 ],
        'code_postal' => [ 'Le code postal', 10 ],
        'ville'       => [ 'La ville', 100 ],
    ];

    /** Les coordonnées présentes dans la saisie, sans espaces autour. Une valeur vide efface. */
    public static function nettoyer( array $saisie ): array {
        $propres = [];
        foreach ( self::CHAMPS as $champ => [ $libelle, $max ] ) {
            if ( ! array_key_exists( $champ, $saisie ) ) continue;
            $valeur = $saisie[ $champ ] ?? '';
            if ( ! is_string( $valeur ) ) throw new InvalidInputException( "$libelle doit être un texte." );
            $valeur = trim( $valeur );
            if ( mb_strlen( $valeur ) > $max ) throw new InvalidInputException( "$libelle dépasse $max caractères." );
            $propres[ $champ ] = $valeur;
        }
        return $propres;
    }

    /** Adresse telle qu'imprimée : la rue, puis « code postal ville » à la ligne. */
    public static function adresse_complete( ?string $rue, ?string $code_postal, ?string $ville ): string {
        return implode( "\n", array_filter( [ (string) $rue, trim( "$code_postal $ville" ) ], 'strlen' ) );
    }
}
