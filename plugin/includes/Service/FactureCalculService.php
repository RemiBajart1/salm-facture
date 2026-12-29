<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Utils\Exceptions\InvalidInputException;

/**
 * Contient toute la logique de calcul des lignes de facture.
 * Implémente les règles §4.1 (hébergement), §4.2 (énergie), §4.3 (taxe).
 * Ne fait aucun accès à la base de données.
 */
class FactureCalculService {

    /**
     * Catégorie de référence du forfait. Si elle n'est pas définie ou absente du séjour,
     * on retient le tarif plein : la catégorie la plus chère du séjour (18 € par défaut).
     */
    public static function categorie_reference( array $categories, int $tarif_personne_id ): ?array {
        $plein_tarif = null;
        foreach ( $categories as $cat ) {
            if ( (int) $cat['tarif_personne_id'] === $tarif_personne_id ) {
                return $cat;
            }
            if ( $plein_tarif === null || (float) $cat['prix_nuit_snapshot'] > (float) $plein_tarif['prix_nuit_snapshot'] ) {
                $plein_tarif = $cat;
            }
        }
        return $plein_tarif;
    }

    /**
     * Calcule la ligne hébergement selon §4.1.
     *
     * @param array  $categories     Lignes sejour_categorie avec prix_nuit_snapshot et nb_reelles.
     * @param int    $nb_nuits
     * @param int    $min_personnes  Forfait minimum (sejour.min_personnes_total ou config_site.min_personnes_defaut).
     * @param int    $forfait_tarif_personne_id  ID tarif_personne de la catégorie de référence.
     * @return array{libelle: string, quantite: float, prix_unitaire: float, prix_total: float, forfait_applique: bool}
     */
    public function calculer_hebergement( array $categories, int $nb_nuits, int $min_personnes, int $forfait_tarif_personne_id ): array {
        $total_reel   = 0;
        $montant_reel = 0.0;
        $prix_ref     = 0.0;

        foreach ( $categories as $cat ) {
            $nb    = (int)   $cat['nb_reelles'];
            $prix  = (float) $cat['prix_nuit_snapshot'];
            $total_reel   += $nb;
            $montant_reel += $nb * $prix;

            if ( (int) $cat['tarif_personne_id'] === $forfait_tarif_personne_id ) {
                $prix_ref = $prix;
            }
        }

        $forfait_applique = $total_reel < $min_personnes;

        if ( $forfait_applique && $prix_ref <= 0.0 ) {
            throw new InvalidInputException(
                "Aucune catégorie ne correspond au forfait_tarif_personne_id=$forfait_tarif_personne_id. Impossible de calculer le forfait hébergement."
            );
        }

        if ( $forfait_applique ) {
            $montant_nuit = $min_personnes * $prix_ref;
            $libelle      = sprintf( 'Forfait hébergement – %d personnes · %d nuits', $min_personnes, $nb_nuits );
            $quantite     = (float) $nb_nuits;
            $prix_unit    = (float) $montant_nuit;
        } else {
            $montant_nuit = $montant_reel;
            $nuitees      = $total_reel * $nb_nuits;
            $libelle      = sprintf( 'Hébergement – %d nuitées', $nuitees );
            $quantite     = (float) $nb_nuits;
            $prix_unit    = (float) $montant_reel;
        }

        return [
            'libelle'          => $libelle,
            'quantite'         => $quantite,
            'prix_unitaire'    => $prix_unit,
            'prix_total'       => round( $quantite * $prix_unit, 2 ),
            'forfait_applique' => $forfait_applique,
        ];
    }

    /**
     * Calcule la ligne énergie selon §4.2.
     * min(nb_nuits, energie_nb_nuits) × energie_prix_nuit
     */
    public function calculer_energie( int $nb_nuits, int $energie_nb_nuits, float $energie_prix_nuit ): array {
        $nuits_fact = min( $nb_nuits, $energie_nb_nuits );
        $total      = round( $nuits_fact * $energie_prix_nuit, 2 );
        return [
            'libelle'       => sprintf( 'Énergie – %d nuit(s) × %.2f €', $nuits_fact, $energie_prix_nuit ),
            'quantite'      => (float) $nuits_fact,
            'prix_unitaire' => $energie_prix_nuit,
            'prix_total'    => $total,
        ];
    }

    /**
     * Calcule la ligne taxe de séjour adultes selon §4.3.
     * nb_adultes × nb_nuits × taxe_adulte_nuit
     */
    public function calculer_taxe( int $nb_adultes, int $nb_nuits, float $taxe_adulte_nuit ): array {
        $total = round( $nb_adultes * $nb_nuits * $taxe_adulte_nuit, 2 );
        return [
            'libelle'       => sprintf( 'Taxe de séjour – %d adulte(s) × %d nuit(s) × %.2f €', $nb_adultes, $nb_nuits, $taxe_adulte_nuit ),
            'quantite'      => (float) ( $nb_adultes * $nb_nuits ),
            'prix_unitaire' => $taxe_adulte_nuit,
            'prix_total'    => $total,
        ];
    }

    /**
     * Calcule la ligne taxe de séjour enfants (§4.3 extension).
     * nb_enfants × nb_nuits × taxe_enfant_nuit (0 par défaut = exonéré)
     */
    public function calculer_taxe_enfants( int $nb_enfants, int $nb_nuits, float $taxe_enfant_nuit ): array {
        $total = round( $nb_enfants * $nb_nuits * $taxe_enfant_nuit, 2 );
        return [
            'libelle'       => sprintf( 'Taxe de séjour enfants – %d enfant(s) × %d nuit(s) × %.2f €', $nb_enfants, $nb_nuits, $taxe_enfant_nuit ),
            'quantite'      => (float) ( $nb_enfants * $nb_nuits ),
            'prix_unitaire' => $taxe_enfant_nuit,
            'prix_total'    => $total,
        ];
    }

    /** Forfait hébergement seul : personnes minimum × prix de référence × nuits. */
    public static function montant_forfait( array $sejour ): float {
        $reference = self::categorie_reference( $sejour['categories'] ?? [], (int) ( $sejour['tarif_forfait_categorie_id'] ?? 0 ) );
        if ( ! $reference ) return 0.0;
        return round( (int) ( $sejour['min_personnes_total'] ?? 40 ) * (float) $reference['prix_nuit_snapshot'] * (int) $sejour['nb_nuits'], 2 );
    }

    /** Acompte retenu par le responsable, sinon la moitié du forfait. */
    public static function montant_acompte( array $sejour ): float {
        return isset( $sejour['montant_acompte'] )
            ? (float) $sejour['montant_acompte']
            : round( 0.5 * self::montant_forfait( $sejour ), 2 );
    }

}
