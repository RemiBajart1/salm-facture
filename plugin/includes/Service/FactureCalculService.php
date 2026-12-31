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

    public const PREFIXE_JOURNEE = 'Présence journée';
    /** Option du catalogue réservée aux journées sans nuitée. */
    public const PREFIXE_CHAUFFAGE = 'Chauffage';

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

    /** Une catégorie « présence journée » ne compte ni en nuitées ni dans le minimum (§4.1 bis). */
    public static function est_journee( array $categorie ): bool {
        return str_starts_with( (string) ( $categorie['nom_snapshot'] ?? '' ), self::PREFIXE_JOURNEE );
    }

    /**
     * Les nuits du séjour, avec les effectifs saisis (vides pour une nuit non saisie).
     *
     * @return array<int, array{date: string, effectifs: array<int, int>}>
     */
    public static function nuits( array $sejour ): array {
        $saisies = array_column( $sejour['effectifs']['nuits'] ?? [], null, 'date' );
        $jour    = new \DateTimeImmutable( $sejour['date_debut'] );
        $nuits   = [];
        for ( $i = 0; $i < (int) $sejour['nb_nuits']; $i++ ) {
            $date    = $jour->modify( "+$i day" )->format( 'Y-m-d' );
            $nuits[] = [ 'date' => $date, 'effectifs' => self::effectifs( $saisies[ $date ] ?? [] ) ];
        }
        return $nuits;
    }

    /** @return array<int, int> nombre de personnes par id de catégorie du séjour */
    public static function effectifs( array $saisie ): array {
        return array_column( $saisie['categories'] ?? [], 'nb', 'id' );
    }

    public static function est_chauffage( array $item ): bool {
        return str_starts_with( (string) ( $item['libelle'] ?? '' ), self::PREFIXE_CHAUFFAGE );
    }

    /** Montant de l'option chauffage : l'article du catalogue, pas les saisies libres. */
    public static function montant_chauffage( array $lignes ): float {
        $options = array_filter(
            $lignes,
            fn( $l ) => ( $l['type_ligne'] ?? '' ) === 'SUPPLEMENT' && ! empty( $l['config_item_id'] ) && self::est_chauffage( $l )
        );
        return (float) array_sum( array_column( $options, 'prix_total' ) );
    }

    /** Journée sans nuitée (§4.1 bis) : arrivée et départ le même jour. */
    public static function est_a_la_journee( array $sejour ): bool {
        return (int) $sejour['nb_nuits'] === 0;
    }

    /** Minimum facturé du séjour ; à défaut, le réglage correspondant à son type. */
    public static function min_personnes( array $sejour, array $config ): int {
        return (int) ( $sejour['min_personnes_total'] ?? ( self::est_a_la_journee( $sejour )
            ? $config['min_personnes_journee'] ?? 40
            : $config['min_personnes_defaut'] ?? 40 ) );
    }

    /** Ligne unique d'une journée sans nuitée : au moins `$min_personnes` au tarif « Présence journée ». */
    public function calculer_journee( array $categories, array $journees, int $min_personnes ): array {
        $categories = array_values( array_filter( $categories, [ self::class, 'est_journee' ] ) );
        $total      = 0;
        $montant    = 0.0;
        foreach ( $journees as $journee ) {
            $effectifs = self::effectifs( $journee );
            foreach ( $categories as $cat ) {
                $nb       = (int) ( $effectifs[ $cat['id'] ] ?? 0 );
                $total   += $nb;
                $montant += $nb * (float) $cat['prix_nuit_snapshot'];
            }
        }
        $forfait = $total < $min_personnes;
        $montant = round( $forfait ? $min_personnes * (float) ( $categories[0]['prix_nuit_snapshot'] ?? 0 ) : $montant, 2 );

        return [
            'libelle'          => $forfait
                ? sprintf( 'Journée sans nuitée – forfait %d personnes (%d présentes)', $min_personnes, $total )
                : sprintf( 'Journée sans nuitée – %d personnes', $total ),
            'quantite'         => 1.0,
            'prix_unitaire'    => $montant,
            'prix_total'       => $montant,
            'forfait_applique' => $forfait,
        ];
    }

    /**
     * Lignes d'hébergement selon §4.1 : une par nuit, le minimum s'appliquant à chacune.
     *
     * @param array $categories Lignes sejour_categorie (les présences journée sont ignorées).
     * @param array $nuits      Résultat de nuits().
     * @param int   $min_personnes  Forfait minimum par nuit.
     * @param int   $forfait_tarif_personne_id  ID tarif_personne de la catégorie de référence.
     * @return array<int, array{libelle: string, quantite: float, prix_unitaire: float, prix_total: float, forfait_applique: bool}>
     */
    public function calculer_hebergement( array $categories, array $nuits, int $min_personnes, int $forfait_tarif_personne_id ): array {
        $categories = array_filter( $categories, fn( $c ) => ! self::est_journee( $c ) );
        $reference  = self::categorie_reference( $categories, $forfait_tarif_personne_id );
        $prix_ref   = (float) ( $reference['prix_nuit_snapshot'] ?? 0 );

        $lignes = [];
        foreach ( $nuits as $nuit ) {
            $total   = 0;
            $montant = 0.0;
            foreach ( $categories as $cat ) {
                $nb       = (int) ( $nuit['effectifs'][ (int) $cat['id'] ] ?? 0 );
                $total   += $nb;
                $montant += $nb * (float) $cat['prix_nuit_snapshot'];
            }

            $forfait = $total < $min_personnes;
            if ( $forfait && $prix_ref <= 0.0 ) {
                throw new InvalidInputException( 'Aucune catégorie de référence : impossible de calculer le forfait hébergement.' );
            }
            $montant = round( $forfait ? $min_personnes * $prix_ref : $montant, 2 );
            $date    = self::date_fr( $nuit['date'] );

            $lignes[] = [
                'libelle'          => $forfait
                    ? sprintf( 'Nuit du %s – forfait %d personnes (%d présentes)', $date, $min_personnes, $total )
                    : sprintf( 'Nuit du %s – %d personnes', $date, $total ),
                'quantite'         => 1.0,
                'prix_unitaire'    => $montant,
                'prix_total'       => $montant,
                'forfait_applique' => $forfait,
            ];
        }
        return $lignes;
    }

    /**
     * Présences journée d'un séjour avec nuitées (§4.1 bis) : une ligne par jour, jamais multipliée par les nuits.
     *
     * @param array $journees [ {date, categories: [{id, nb}]} ]
     */
    public function calculer_presence_journee( array $categories, array $journees ): array {
        $lignes = [];
        foreach ( $journees as $journee ) {
            $effectifs = self::effectifs( $journee );
            foreach ( array_filter( $categories, [ self::class, 'est_journee' ] ) as $cat ) {
                $nb = (int) ( $effectifs[ (int) $cat['id'] ] ?? 0 );
                if ( $nb === 0 ) continue;
                $prix     = (float) $cat['prix_nuit_snapshot'];
                $lignes[] = [
                    'libelle'       => sprintf( 'Présence journée du %s – %d personne(s)', self::date_fr( $journee['date'] ), $nb ),
                    'quantite'      => (float) $nb,
                    'prix_unitaire' => $prix,
                    'prix_total'    => round( $nb * $prix, 2 ),
                ];
            }
        }
        return $lignes;
    }

    private static function date_fr( string $date ): string {
        return ( new \DateTimeImmutable( $date ) )->format( 'd/m/Y' );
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
     * nuitées adultes (somme de toutes les nuits) × taxe_adulte_nuit
     */
    public function calculer_taxe( int $nuitees_adultes, float $taxe_adulte_nuit ): array {
        return [
            'libelle'       => sprintf( 'Taxe de séjour – %d nuitée(s) adulte × %.2f €', $nuitees_adultes, $taxe_adulte_nuit ),
            'quantite'      => (float) $nuitees_adultes,
            'prix_unitaire' => $taxe_adulte_nuit,
            'prix_total'    => round( $nuitees_adultes * $taxe_adulte_nuit, 2 ),
        ];
    }

    /** Taxe de séjour enfants (§4.3 extension), exonérés par défaut. */
    public function calculer_taxe_enfants( int $nuitees_enfants, float $taxe_enfant_nuit ): array {
        return [
            'libelle'       => sprintf( 'Taxe de séjour enfants – %d nuitée(s) × %.2f €', $nuitees_enfants, $taxe_enfant_nuit ),
            'quantite'      => (float) $nuitees_enfants,
            'prix_unitaire' => $taxe_enfant_nuit,
            'prix_total'    => round( $nuitees_enfants * $taxe_enfant_nuit, 2 ),
        ];
    }

    /**
     * Forfait hébergement seul : personnes minimum × prix de référence × nuits.
     * Journée sans nuitée : le plus grand du minimum et des participants prévus, au tarif « Présence journée ».
     */
    public static function montant_forfait( array $sejour ): float {
        if ( self::est_a_la_journee( $sejour ) ) {
            $categories = array_values( array_filter( $sejour['categories'] ?? [], [ self::class, 'est_journee' ] ) );
            $prevus     = (int) array_sum( array_column( $categories, 'nb_previsionnel' ) );
            return round( max( $prevus, self::min_personnes( $sejour, [] ) ) * (float) ( $categories[0]['prix_nuit_snapshot'] ?? 0 ), 2 );
        }
        $reference = self::categorie_reference( $sejour['categories'] ?? [], (int) ( $sejour['tarif_forfait_categorie_id'] ?? 0 ) );
        if ( ! $reference ) return 0.0;
        return round( (int) ( $sejour['min_personnes_total'] ?? 40 ) * (float) $reference['prix_nuit_snapshot'] * (int) $sejour['nb_nuits'], 2 );
    }

    /** Acompte retenu par le responsable, sinon la moitié du forfait (chauffage d'une journée compris). */
    public static function montant_acompte( array $sejour ): float {
        return isset( $sejour['montant_acompte'] )
            ? (float) $sejour['montant_acompte']
            : round( 0.5 * ( self::montant_forfait( $sejour ) + (float) ( $sejour['montant_chauffage'] ?? 0 ) ), 2 );
    }

}
