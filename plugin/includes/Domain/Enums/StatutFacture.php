<?php

declare(strict_types=1);

namespace Locagest\Domain\Enums;

/** EMISE et PAYEE sont les statuts métier ; BROUILLON et INVALIDE (remplacée) sont techniques. */
enum StatutFacture: string {
    case BROUILLON = 'BROUILLON';
    case EMISE     = 'EMISE';
    case PAYEE     = 'PAYEE';
    case INVALIDE  = 'INVALIDE';

    /** Une facture émise ou payée bloque la saisie, sauf pendant sa correction. */
    public static function verrouillee( ?array $facture ): bool {
        return $facture !== null
            && in_array( $facture['statut'], [ 'EMISE', 'PAYEE' ], true )
            && empty( $facture['correction_ouverte_le'] );
    }
}
