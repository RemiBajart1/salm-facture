<?php

declare(strict_types=1);

namespace Locagest\Domain\Enums;

enum StatutFacture: string {
    case BROUILLON = 'BROUILLON';
    case EMISE     = 'EMISE';
    case PAYEE     = 'PAYEE';
    case INVALIDE  = 'INVALIDE';
    case PROFORMA  = 'PROFORMA';

    /** Une proforma envoyée, une facture émise ou payée bloquent la saisie du séjour. */
    public static function verrouille( ?string $statut ): bool {
        return in_array( $statut, [ 'PROFORMA', 'EMISE', 'PAYEE' ], true );
    }
}
