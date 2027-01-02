<?php

declare(strict_types=1);

namespace Locagest\Service;

/**
 * Présence des gardiens à l'arrivée et au départ d'un groupe.
 * Un « créneau » est une garde ou une réservation : { arrivee, depart } en 'Y-m-d H:i:s'.
 */
final class Presence {

    public const MOMENTS = [ 'arrivee' => [ 'date_debut', 'heure_arrivee_prevue' ], 'depart' => [ 'date_fin', 'heure_depart_prevu' ] ];

    /** Sans horaires, le gardien est là pour tout le séjour ; sans heure du groupe, seul le jour compte. */
    public static function couvre( array $creneau, array $sejour, string $moment ): bool {
        if ( empty( $creneau['arrivee'] ) || empty( $creneau['depart'] ) ) return true;

        [ $date, $heure ] = self::MOMENTS[ $moment ];
        if ( empty( $sejour[ $heure ] ) ) {
            return self::jour( $creneau['arrivee'] ) <= $sejour[ $date ] && $sejour[ $date ] <= self::jour( $creneau['depart'] );
        }
        $instant = $sejour[ $date ] . ' ' . substr( $sejour[ $heure ] . ':00', 0, 8 );
        return $creneau['arrivee'] <= $instant && $instant <= $creneau['depart'];
    }

    /** Le créneau tombe sur le jour d'arrivée ou de départ : affectation automatique. */
    public static function touche( array $creneau, array $sejour ): bool {
        [ $debut, $fin ] = [ self::jour( $creneau['arrivee'] ), self::jour( $creneau['depart'] ) ];
        return ( $debut <= $sejour['date_debut'] && $sejour['date_debut'] <= $fin )
            || ( $debut <= $sejour['date_fin'] && $sejour['date_fin'] <= $fin );
    }

    public static function chevauche( array $creneau, array $sejour ): bool {
        return self::jour( $creneau['arrivee'] ) <= $sejour['date_fin'] && self::jour( $creneau['depart'] ) >= $sejour['date_debut'];
    }

    /** @return array{arrivee:bool,depart:bool} vrai : personne à ce moment */
    public static function manques( array $sejour, array $gardes ): array {
        $manques = [];
        foreach ( array_keys( self::MOMENTS ) as $moment ) {
            $manques[ $moment ] = ! array_filter( $gardes, fn( $g ) => self::couvre( $g, $sejour, $moment ) );
        }
        return $manques;
    }

    public static function jour( string $instant ): string {
        return substr( $instant, 0, 10 );
    }

    /** Valide un créneau saisi ('Y-m-d H:i') et le rend au format de la base. */
    public static function creneau( mixed $arrivee, mixed $depart ): array {
        $creneau = [];
        foreach ( [ 'arrivee' => $arrivee, 'depart' => $depart ] as $cle => $valeur ) {
            $date = is_string( $valeur ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $valeur ) : false;
            if ( ! $date || $date->format( 'Y-m-d H:i' ) !== $valeur ) {
                throw new \Locagest\Utils\Exceptions\InvalidInputException( "Indiquez la date et l'heure d'arrivée et de départ." );
            }
            $creneau[ $cle ] = $valeur . ':00';
        }
        if ( $creneau['depart'] <= $creneau['arrivee'] ) {
            throw new \Locagest\Utils\Exceptions\InvalidInputException( "Le départ doit suivre l'arrivée." );
        }
        return $creneau;
    }
}
