<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Domain\Enums\StatutFacture;
use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Repository\SejourCategorieRepository;
use Locagest\Repository\TarifPersonneRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Utils\Transaction;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

class SejourService {

    public function __construct(
        private readonly SejourRepository          $sejour_repo,
        private readonly SejourCategorieRepository $categorie_repo,
        private readonly TarifPersonneRepository   $tarif_repo,
        private readonly LocataireRepository       $locataire_repo,
        private readonly ConfigSiteRepository      $config_repo,
        private readonly ?ConfigItemRepository     $item_repo = null,
        private readonly ?LigneSejourRepository    $ligne_repo = null,
        private readonly ?FactureRepository        $facture_repo = null,
        private readonly ?Transaction              $transaction = null,
    ) {}

    /**
     * Crée un séjour avec ses catégories (snapshots inclus).
     *
     * @param array $data {
     *   locataire: {nom, email, telephone?, adresse?},
     *   date_debut: 'YYYY-MM-DD',
     *   date_fin:   'YYYY-MM-DD',
     *   categories: [{tarif_personne_id, nb_previsionnel}],
     *   min_personnes_total?: int,
     *   tarif_forfait_categorie_id: int,   // tarif_personne_id de la catégorie référence forfait
     *   heure_arrivee_prevue?: 'HH:MM',
     *   heure_depart_prevu?: 'HH:MM',
     *   notes?: string,
     *   supplements?: [{config_item_id: int, quantite: int}],
     *   deja_membre_item_ids?: int[],
     * }
     */
    public function creer( array $data ): array {
        // Locataire, séjour, catégories et suppléments sont créés ensemble, ou pas du tout.
        return $this->atomiquement( fn() => $this->appliquer_creation( $data ) );
    }

    private function appliquer_creation( array $data ): array {
        $this->validate_dates( $data['date_debut'] ?? '', $data['date_fin'] ?? '' );

        if ( empty( $data['categories'] ) ) {
            throw new InvalidInputException( 'Au moins une catégorie de tarif est requise.' );
        }

        $this->validate_forfait_categorie_id( $data );
        $this->valider_previsions( $data );

        $nb_nuits  = $this->calc_nb_nuits( $data['date_debut'], $data['date_fin'] );
        if ( $nb_nuits === 0 ) $this->exiger_categories_journee( $data['categories'] );
        $min_def   = $this->minimum_defaut( $nb_nuits === 0 );

        // Upsert locataire si un email est fourni
        $locataire_id = null;
        if ( ! empty( $data['locataire']['email'] ) ) {
            $loc          = $data['locataire'];
            $locataire_id = $this->locataire_repo->upsert_by_email(
                $loc['nom'] ?? '',
                $loc['email'],
                $loc['telephone'] ?? '',
                $loc['adresse'] ?? ''
            );
        }

        $sejour_id = $this->sejour_repo->create( [
            'locataire_id'              => $locataire_id,
            'date_debut'                => $data['date_debut'],
            'date_fin'                  => $data['date_fin'],
            'nb_nuits'                  => $nb_nuits,
            'heure_arrivee_prevue'      => ( $data['heure_arrivee_prevue'] ?? '' ) ?: null,
            'heure_depart_prevu'        => ( $data['heure_depart_prevu'] ?? '' ) ?: null,
            'statut'                    => 'NON_CONFIRME',
            'min_personnes_total'       => $data['min_personnes_total'] ?? $min_def,
            'tarif_forfait_categorie_id'=> $data['tarif_forfait_categorie_id'] ?? null,
            'notes'                     => $data['notes'] ?? '',
            'objet_sejour'              => $data['objet_sejour'] ?? '',
            'nom_groupe'                => $data['nom_groupe'] ?? '',
            'mode_paiement'             => $data['mode_paiement'] ?? '',
            'date_limite_paiement'      => ( $data['date_limite_paiement'] ?? '' ) ?: null,
            'options_presaisies'        => $data['options_presaisies'] ?? null,
        ] );

        // Créer les catégories avec snapshots
        foreach ( $data['categories'] as $i => $cat_data ) {
            $tarif = $this->tarif_repo->find_by_id( (int) $cat_data['tarif_personne_id'] );
            if ( ! $tarif ) {
                throw new NotFoundException( "Tarif #{$cat_data['tarif_personne_id']} introuvable." );
            }
            $this->categorie_repo->create( [
                'sejour_id'          => $sejour_id,
                'tarif_personne_id'  => $tarif['id'],
                'nom_snapshot'       => $tarif['nom'],
                'prix_nuit_snapshot' => $this->prix_snapshot( $tarif, $nb_nuits === 0 ),
                'nb_previsionnel'    => $cat_data['nb_previsionnel'] ?? 0,
                'nb_reelles'         => 0,
                'ordre'              => $i,
            ] );
        }

        $this->creer_lignes_prevues( $sejour_id, $nb_nuits === 0, $data );

        return $this->get_detail( $sejour_id );
    }

    /**
     * Met à jour les informations d'un séjour (resp. location et trésorier), y compris passé.
     * Une facture émise ou payée doit d'abord être invalidée (réouverture explicite).
     *
     * Les suppléments prévus ne se modifient que tant que la réservation n'est pas confirmée.
     *
     * @param array $data Champs modifiables : locataire, dates, horaires, categories, notes, objet_sejour, nom_groupe, min_personnes_total,
     *                    supplements et deja_membre_item_ids (remplacent ceux de la réservation)
     */
    public function update_sejour( int $sejour_id, array $data ): array {
        // Fiche, catégories et suppléments sont modifiés ensemble, ou pas du tout.
        return $this->atomiquement( fn() => $this->appliquer_modification( $sejour_id, $data ) );
    }

    private function atomiquement( callable $ecritures ): array {
        return $this->transaction ? $this->transaction->executer( $ecritures ) : $ecritures();
    }

    private function appliquer_modification( int $sejour_id, array $data ): array {
        $this->valider_previsions( $data );
        $sejour = $this->find_or_fail( $sejour_id );

        if ( $sejour['statut'] === 'ANNULE' ) {
            throw new InvalidInputException( 'Un séjour annulé ne peut plus être modifié.' );
        }
        $this->check_facture_not_locked( $sejour_id );

        $remplacer_supplements = array_key_exists( 'supplements', $data ) || array_key_exists( 'deja_membre_item_ids', $data );
        if ( $remplacer_supplements && $sejour['statut'] !== 'NON_CONFIRME' ) {
            throw new ConflictException( 'Les suppléments prévus ne se modifient qu\'avant la confirmation de la réservation.' );
        }

        // Valider avant toute écriture : la référence forfait doit rester une catégorie du séjour
        if ( ! empty( $data['categories'] ) || array_key_exists( 'tarif_forfait_categorie_id', $data ) ) {
            $this->validate_forfait_categorie_id( [
                'tarif_forfait_categorie_id' => array_key_exists( 'tarif_forfait_categorie_id', $data )
                    ? $data['tarif_forfait_categorie_id']
                    : ( $sejour['tarif_forfait_categorie_id'] ?? null ),
                'categories'                 => ! empty( $data['categories'] )
                    ? $data['categories']
                    : $this->categorie_repo->find_by_sejour( $sejour_id ),
            ] );
        }

        // Refus avant toute écriture, y compris de la fiche locataire.
        if ( isset( $data['date_debut'], $data['date_fin'] ) ) {
            $this->validate_dates( $data['date_debut'], $data['date_fin'] );
            // Les catégories et le minimum d'une journée et d'un séjour avec nuits sont incompatibles.
            if ( ( $this->calc_nb_nuits( $data['date_debut'], $data['date_fin'] ) === 0 ) !== FactureCalculService::est_a_la_journee( $sejour ) ) {
                throw new InvalidInputException( 'Une journée sans nuitée ne peut pas devenir un séjour avec nuits, ni l\'inverse : annulez et créez une nouvelle réservation.' );
            }
        }
        if ( ! empty( $data['categories'] ) && FactureCalculService::est_a_la_journee( $sejour ) ) {
            $this->exiger_categories_journee( $data['categories'] );
        }

        $anciennes = $this->categorie_repo->find_by_sejour( $sejour_id );
        $update    = [];

        // Locataire
        if ( ! empty( $data['locataire']['email'] ) || ! empty( $data['locataire']['nom'] ) ) {
            $loc          = $data['locataire'];
            $locataire_id = $this->locataire_repo->upsert_by_email(
                $loc['nom'] ?? '',
                $loc['email'] ?? '',
                $loc['telephone'] ?? '',
                $loc['adresse'] ?? ''
            );
            $update['locataire_id'] = $locataire_id;
        }

        // Dates
        if ( isset( $data['date_debut'], $data['date_fin'] ) ) {
            $update['date_debut'] = $data['date_debut'];
            $update['date_fin']   = $data['date_fin'];
            $update['nb_nuits']   = $this->calc_nb_nuits( $data['date_debut'], $data['date_fin'] );
        }

        // Champs simples
        $simple = [ 'heure_arrivee_prevue', 'heure_depart_prevu', 'notes', 'objet_sejour', 'nom_groupe', 'min_personnes_total', 'tarif_forfait_categorie_id', 'mode_paiement', 'date_limite_paiement', 'options_presaisies' ];
        foreach ( $simple as $field ) {
            if ( array_key_exists( $field, $data ) ) {
                $update[ $field ] = $data[ $field ];
            }
        }

        // Champ effacé : NULL, et non '' que MariaDB enregistrerait comme 00:00.
        foreach ( [ 'heure_arrivee_prevue', 'heure_depart_prevu', 'date_limite_paiement' ] as $champ ) {
            if ( array_key_exists( $champ, $update ) && ! $update[ $champ ] ) {
                $update[ $champ ] = null;
            }
        }

        if ( $update ) {
            $this->sejour_repo->update( $sejour_id, $update );
        }

        // Catégories : si fournies, remplacer les existantes
        if ( ! empty( $data['categories'] ) ) {
            $this->categorie_repo->delete_by_sejour( $sejour_id );
            // Une catégorie conservée garde le nom et le prix figés à la réservation.
            $figees = array_column( $anciennes, null, 'tarif_personne_id' );
            foreach ( $data['categories'] as $i => $cat_data ) {
                $tarif = $this->tarif_repo->find_by_id( (int) $cat_data['tarif_personne_id'] );
                if ( ! $tarif ) {
                    throw new NotFoundException( "Tarif #{$cat_data['tarif_personne_id']} introuvable." );
                }
                $this->categorie_repo->create( [
                    'sejour_id'          => $sejour_id,
                    'tarif_personne_id'  => $tarif['id'],
                    'nom_snapshot'       => $figees[ $tarif['id'] ]['nom_snapshot'] ?? $tarif['nom'],
                    'prix_nuit_snapshot' => $figees[ $tarif['id'] ]['prix_nuit_snapshot']
                        ?? $this->prix_snapshot( $tarif, FactureCalculService::est_a_la_journee( $sejour ) ),
                    'nb_previsionnel'    => $cat_data['nb_previsionnel'] ?? 0,
                    'nb_reelles'         => 0,
                    'ordre'              => $i,
                ] );
            }
        }

        if ( ! empty( $data['categories'] ) || isset( $update['date_debut'] ) ) {
            $this->reporter_effectifs( $sejour_id, $anciennes );
        }

        if ( $remplacer_supplements ) {
            $this->remplacer_lignes_prevues( $sejour_id, FactureCalculService::est_a_la_journee( $sejour ), $data );
        }

        return $this->get_detail( $sejour_id );
    }

    /**
     * Remplace les suppléments prévus (`supplements`) et les « déjà membre » (`deja_membre_item_ids`),
     * chacun seulement si sa clé est fournie. Les articles désactivés depuis sont conservés.
     */
    private function remplacer_lignes_prevues( int $sejour_id, bool $journee, array $data ): void {
        if ( ! $this->item_repo || ! $this->ligne_repo ) return;

        $prix_figes = [];
        foreach ( $this->ligne_repo->find_by_sejour( $sejour_id ) as $ligne ) {
            if ( $ligne['type_ligne'] !== 'SUPPLEMENT' || empty( $ligne['config_item_id'] ) ) continue;
            $item_id = (int) $ligne['config_item_id'];
            $item    = $this->item_repo->find_by_id( $item_id );
            if ( ! $item || ! $item['actif'] ) continue;
            if ( ! array_key_exists( $item['obligatoire'] ? 'deja_membre_item_ids' : 'supplements', $data ) ) continue;
            $prix_figes[ $item_id ] = (float) $ligne['prix_unitaire'];
            $this->ligne_repo->delete( (int) $ligne['id'] );
        }
        $this->creer_lignes_prevues( $sejour_id, $journee, $data, $prix_figes );
    }

    /**
     * Lignes saisies à la réservation : suppléments prévus et « déjà membre » (quantité 0).
     *
     * @param array<int, float> $prix_figes Prix déjà retenus pour ce séjour, par article.
     */
    private function creer_lignes_prevues( int $sejour_id, bool $journee, array $data, array $prix_figes = [] ): void {
        if ( ! $this->item_repo || ! $this->ligne_repo ) return;

        foreach ( array_unique( array_map( 'intval', (array) ( $data['deja_membre_item_ids'] ?? [] ) ) ) as $item_id ) {
            $item = $this->item_repo->find_by_id( (int) $item_id );
            if ( $item && $item['actif'] && $item['obligatoire'] ) {
                $this->creer_ligne_prevue( $sejour_id, $item, 0, $prix_figes, " – Déjà membre pour l'année civile" );
            }
        }

        // Un article cité deux fois ne donne qu'une ligne : la dernière quantité l'emporte.
        foreach ( array_column( (array) ( $data['supplements'] ?? [] ), null, 'config_item_id' ) as $supplement ) {
            $item     = $this->item_repo->find_by_id( (int) ( $supplement['config_item_id'] ?? 0 ) );
            $quantite = (int) ( $supplement['quantite'] ?? 0 );
            if ( ! $item || ! $item['actif'] || $item['obligatoire'] || $quantite < 1 ) continue;
            if ( ! $journee && FactureCalculService::est_chauffage( $item ) ) continue;

            $this->creer_ligne_prevue( $sejour_id, $item, $item['unite'] === 'SEJOUR' ? 1 : $quantite, $prix_figes );
        }
    }

    private function creer_ligne_prevue( int $sejour_id, array $item, int $quantite, array $prix_figes, string $suffixe = '' ): void {
        $prix = $prix_figes[ (int) $item['id'] ] ?? (float) $item['prix_unitaire'];
        $this->ligne_repo->create( [
            'sejour_id'      => $sejour_id,
            'type_ligne'     => 'SUPPLEMENT',
            'libelle'        => $item['libelle'] . $suffixe,
            'quantite'       => $quantite,
            'prix_unitaire'  => $prix,
            'prix_total'     => round( $quantite * $prix, 2 ),
            'config_item_id' => (int) $item['id'],
            'statut'         => 'CONFIRME',
        ] );
    }

    /** Valide la réservation : le séjour devient visible des gardiens. */
    public function confirmer( int $sejour_id ): array {
        if ( $this->find_or_fail( $sejour_id )['statut'] !== 'NON_CONFIRME' ) {
            throw new ConflictException( 'Ce séjour n\'est pas en attente de confirmation.' );
        }
        $this->sejour_repo->update( $sejour_id, [ 'statut' => 'PLANIFIE' ] );
        return $this->get_detail( $sejour_id );
    }

    public function definir_acompte( int $sejour_id, float $montant ): void {
        $this->check_facture_not_locked( $sejour_id );
        $this->sejour_repo->update( $sejour_id, [ 'montant_acompte' => $montant ] );
    }

    /** Un séjour annulé n'a plus d'effectifs, d'horaires ni de suppléments à saisir. */
    public static function check_non_annule( array $sejour ): void {
        if ( ( $sejour['statut'] ?? '' ) === 'ANNULE' ) {
            throw new InvalidInputException( 'Ce séjour est annulé.' );
        }
    }

    /** @param bool $non_confirme demande jamais confirmée : elle reste cachée aux gardiens */
    public function marquer_annule( int $sejour_id, bool $non_confirme = false ): void {
        $this->sejour_repo->update( $sejour_id, [ 'statut' => 'ANNULE' ] + ( $non_confirme ? [ 'annule_non_confirme' => 1 ] : [] ) );
    }

    /** En attente de confirmation, ou annulée sans avoir été confirmée. */
    public static function jamais_confirme( array $sejour ): bool {
        return ( $sejour['statut'] ?? '' ) === 'NON_CONFIRME' || ! empty( $sejour['annule_non_confirme'] );
    }

    /** Avant confirmation, un gardien ne voit que les dates prévisionnelles. */
    public function masquer_non_confirme( array $sejour ): array {
        if ( ! self::jamais_confirme( $sejour ) ) return $sejour;

        $visibles = [ 'id', 'statut', 'date_debut', 'date_fin', 'nb_nuits', 'heure_arrivee_prevue', 'heure_depart_prevu' ];
        return array_intersect_key( $sejour, array_flip( $visibles ) ) + [ 'categories' => [] ];
    }

    /** Adresse de facturation du locataire, saisie avant d'établir la facture. */
    public function update_coordonnees( int $sejour_id, array $data ): array {
        $sejour = $this->find_or_fail( $sejour_id );
        $this->check_facture_not_locked( $sejour_id );
        if ( ! is_string( $data['adresse'] ?? null ) ) throw new InvalidInputException( "L'adresse doit être un texte." );
        // Vide accepté : la facture montre ce que le gardien voit à l'écran.
        $adresse = trim( $data['adresse'] );
        if ( mb_strlen( $adresse ) > 500 ) throw new InvalidInputException( "L'adresse est trop longue (500 caractères au plus)." );
        if ( empty( $sejour['locataire_id'] ) ) {
            throw new InvalidInputException( 'Aucun locataire enregistré pour ce séjour : prévenez le responsable location.' );
        }
        $this->locataire_repo->update( (int) $sejour['locataire_id'], [ 'adresse' => $adresse ] );
        return $this->get_detail( $sejour_id );
    }

    /** Met à jour les horaires réels d'un séjour. */
    public function update_horaires( int $sejour_id, array $data ): array {
        $sejour = $this->find_or_fail( $sejour_id );
        $this->check_facture_not_locked( $sejour_id );
        self::check_non_annule( $sejour );
        $update = [];
        if ( isset( $data['heure_arrivee_reelle'] ) ) $update['heure_arrivee_reelle'] = $data['heure_arrivee_reelle'] ?: null;
        if ( isset( $data['heure_depart_reel'] ) )    $update['heure_depart_reel']    = $data['heure_depart_reel'] ?: null;
        if ( isset( $data['statut'] ) ) {
            if ( ! in_array( $data['statut'], [ 'NON_CONFIRME', 'PLANIFIE', 'ANNULE' ], true ) ) {
                throw new InvalidInputException( 'Statut invalide.' );
            }
            // Annulée sans avoir été confirmée : elle ne revient pas par un changement de statut.
            if ( ! empty( $sejour['annule_non_confirme'] ) ) {
                throw new InvalidInputException( 'Cette demande a été annulée sans être confirmée.' );
            }
            // La confirmation passe uniquement par confirmer() ; une demande en attente peut être annulée.
            if ( $data['statut'] === 'NON_CONFIRME' || ( $sejour['statut'] === 'NON_CONFIRME' && $data['statut'] !== 'ANNULE' ) ) {
                throw new InvalidInputException( 'Changement de statut non autorisé.' );
            }
            // Une réservation confirmée s'annule avec sa facture d'annulation.
            if ( $data['statut'] === 'ANNULE' && $sejour['statut'] !== 'NON_CONFIRME' ) {
                throw new InvalidInputException( "Utilisez l'annulation avec facturation." );
            }
            $update['statut'] = $data['statut'];
            // Jamais validée : elle doit rester cachée aux gardiens après annulation.
            // Un acompte facturé s'annule par un avoir, que seule l'annulation avec facturation établit.
            if ( $data['statut'] === 'ANNULE' && $sejour['statut'] === 'NON_CONFIRME'
                && round( array_sum( array_column( $this->facture_repo?->find_documents( $sejour_id ) ?? [], 'montant_total' ) ), 2 ) !== 0.0 ) {
                throw new ConflictException( "Un acompte est facturé : utilisez « Annuler la demande »." );
            }
            if ( $sejour['statut'] === 'NON_CONFIRME' ) $update['annule_non_confirme'] = 1;
        }
        if ( $update ) $this->sejour_repo->update( $sejour_id, $update );
        return $this->get_detail( $sejour_id );
    }

    /**
     * Enregistre les effectifs réels, nuit par nuit et jour par jour.
     *
     * @param array $data {
     *   nuits:    [{date: 'YYYY-MM-DD', nb_adultes: int, nb_enfants: int, categories: [{id: int, nb: int}]}],
     *   journees: [{date: 'YYYY-MM-DD', categories: [{id: int, nb: int}]}]
     * }
     * @throws InvalidInputException
     */
    public function update_personnes( int $sejour_id, array $data ): array {
        $sejour = $this->get_detail( $sejour_id );
        self::check_non_annule( $sejour );
        $this->check_facture_not_locked( $sejour_id );

        $effectifs = $this->valider_effectifs( $sejour, $data );
        if ( FactureCalculService::est_a_la_journee( $sejour ) && ! $effectifs['journees'] ) {
            throw new InvalidInputException( 'Saisissez les personnes présentes.' );
        }
        $this->enregistrer_effectifs( $sejour_id, $sejour['categories'], $effectifs );
        return $this->get_detail( $sejour_id );
    }

    private function valider_effectifs( array $sejour, array $data ): array {
        $nuits_attendues = array_column( FactureCalculService::nuits( $sejour ), 'date' );
        $jours           = array_merge( $nuits_attendues, [ $sejour['date_fin'] ] );
        $journee_ids     = [];
        $nuitee_ids      = [];
        foreach ( $sejour['categories'] as $cat ) {
            if ( FactureCalculService::est_journee( $cat ) ) $journee_ids[] = (int) $cat['id'];
            else $nuitee_ids[] = (int) $cat['id'];
        }

        $nuits = [];
        foreach ( (array) ( $data['nuits'] ?? [] ) as $nuit ) {
            $lignes  = $this->valider_lignes( (array) ( $nuit['categories'] ?? [] ), $nuitee_ids );
            $adultes = $this->nombre( $nuit['nb_adultes'] ?? 0 );
            $enfants = $this->nombre( $nuit['nb_enfants'] ?? 0 );
            if ( $adultes + $enfants !== array_sum( array_column( $lignes, 'nb' ) ) ) {
                throw new InvalidInputException(
                    'Le nombre total de personnes (adultes + enfants) doit être égal au nombre total saisi.'
                );
            }
            $date           = (string) ( $nuit['date'] ?? '' );
            if ( isset( $nuits[ $date ] ) ) throw new InvalidInputException( "Nuit saisie deux fois : $date." );
            $nuits[ $date ] = [ 'date' => $date, 'nb_adultes' => $adultes, 'nb_enfants' => $enfants, 'categories' => $lignes ];
        }
        ksort( $nuits );
        if ( array_keys( $nuits ) !== $nuits_attendues ) {
            throw new InvalidInputException( 'Les effectifs doivent être saisis pour chaque nuit du séjour.' );
        }

        $journees = [];
        foreach ( (array) ( $data['journees'] ?? [] ) as $journee ) {
            $date = (string) ( $journee['date'] ?? '' );
            if ( ! in_array( $date, $jours, true ) || isset( $journees[ $date ] ) ) {
                throw new InvalidInputException( "Journée invalide : $date." );
            }
            $journees[ $date ] = [ 'date' => $date, 'categories' => $this->valider_lignes( (array) ( $journee['categories'] ?? [] ), $journee_ids ) ];
        }
        ksort( $journees );

        return [ 'nuits' => array_values( $nuits ), 'journees' => array_values( $journees ) ];
    }

    private function valider_lignes( array $lignes, array $ids_autorises ): array {
        $valides = [];
        foreach ( $lignes as $ligne ) {
            $id = (int) ( $ligne['id'] ?? 0 );
            if ( ! in_array( $id, $ids_autorises, true ) ) {
                throw new InvalidInputException( "Catégorie #$id non autorisée pour cette saisie." );
            }
            $valides[ $id ] = [ 'id' => $id, 'nb' => $this->nombre( $ligne['nb'] ?? 0 ) ];
        }
        return array_values( $valides );
    }

    /** Effectifs prévus et minimum facturé saisis à la réservation : entiers positifs ou nuls. */
    private function valider_previsions( array $data ): void {
        if ( isset( $data['min_personnes_total'] ) ) $this->nombre( $data['min_personnes_total'] );
        foreach ( (array) ( $data['categories'] ?? [] ) as $categorie ) {
            $this->nombre( $categorie['nb_previsionnel'] ?? 0 );
        }
        foreach ( (array) ( $data['supplements'] ?? [] ) as $supplement ) {
            $this->nombre( $supplement['quantite'] ?? 0 );
        }
    }

    private function nombre( mixed $valeur ): int {
        $nb = filter_var( $valeur, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
        if ( $nb === false ) throw new InvalidInputException( 'Les effectifs et les quantités doivent être des nombres positifs.' );
        return $nb;
    }

    /** Écrit le détail et les totaux qui en découlent (nuitées, nuitées adultes et enfants). */
    private function enregistrer_effectifs( int $sejour_id, array $categories, array $effectifs ): void {
        $this->sejour_repo->update( $sejour_id, [
            'effectifs_jours' => json_encode( $effectifs ),
            'nb_adultes'      => array_sum( array_column( $effectifs['nuits'], 'nb_adultes' ) ),
            'nb_enfants'      => array_sum( array_column( $effectifs['nuits'], 'nb_enfants' ) ),
        ] );
        $totaux = [];
        foreach ( array_merge( $effectifs['nuits'], $effectifs['journees'] ) as $saisie ) {
            foreach ( $saisie['categories'] as $ligne ) {
                $totaux[ $ligne['id'] ] = ( $totaux[ $ligne['id'] ] ?? 0 ) + $ligne['nb'];
            }
        }
        foreach ( $categories as $cat ) {
            $this->categorie_repo->update_nb_reelles( (int) $cat['id'], $totaux[ (int) $cat['id'] ] ?? 0 );
        }
    }

    /**
     * Après un changement de dates ou de catégories : garde la saisie des jours qui existent encore
     * et la rattache aux catégories de même tarif.
     *
     * @param array $anciennes Catégories avant la modification.
     */
    private function reporter_effectifs( int $sejour_id, array $anciennes ): void {
        $sejour = $this->get_detail( $sejour_id );
        if ( empty( $sejour['effectifs'] ) ) return;

        $tarif_par_ancien_id = array_column( $anciennes, 'tarif_personne_id', 'id' );
        $id_par_tarif        = array_column( $sejour['categories'], 'id', 'tarif_personne_id' );
        $nuits               = array_column( FactureCalculService::nuits( $sejour ), 'date' );
        $jours               = array_merge( $nuits, [ $sejour['date_fin'] ] );

        $garder = function ( array $saisies, array $dates ) use ( $tarif_par_ancien_id, $id_par_tarif ): array {
            $gardees = [];
            foreach ( $saisies as $saisie ) {
                if ( ! in_array( $saisie['date'], $dates, true ) ) continue;
                $lignes = [];
                foreach ( $saisie['categories'] as $ligne ) {
                    $id = $id_par_tarif[ $tarif_par_ancien_id[ $ligne['id'] ] ?? 0 ] ?? null;
                    if ( $id !== null ) $lignes[] = [ 'id' => (int) $id, 'nb' => (int) $ligne['nb'] ];
                }
                $gardees[] = [ 'categories' => $lignes ] + $saisie;
            }
            return $gardees;
        };

        // Une nuit qui a perdu des personnes (catégorie retirée) ne vaut plus saisie : elle sera à refaire.
        $coherentes = array_filter(
            $garder( $sejour['effectifs']['nuits'] ?? [], $nuits ),
            fn( $n ) => $n['nb_adultes'] + $n['nb_enfants'] === array_sum( array_column( $n['categories'], 'nb' ) )
        );

        $this->enregistrer_effectifs( $sejour_id, $sejour['categories'], [
            'nuits'    => array_values( $coherentes ),
            'journees' => $garder( $sejour['effectifs']['journees'] ?? [], $jours ),
        ] );
    }

    /**
     * Enrichit le résultat paginé avec les catégories de chaque séjour (1 requête IN).
     * @param array{items: array, total: int, page: int, size: int} $paginated
     * @return array{items: array, total: int, page: int, size: int}
     */
    public function enrich_list_with_categories( array $paginated ): array {
        $items = $paginated['items'];
        if ( empty( $items ) ) return $paginated;
        $ids = array_map( 'intval', array_column( $items, 'id' ) );
        $cats_by_sejour = $this->categorie_repo->find_by_sejour_ids( $ids );
        $paginated['items'] = array_map(
            fn( $sejour ) => array_merge( $sejour, [ 'categories' => $cats_by_sejour[(int) $sejour['id']] ?? [] ] ),
            $items
        );
        return $paginated;
    }

    public function get_detail( int $sejour_id ): array {
        $sejour     = $this->find_or_fail( $sejour_id );
        $categories = $this->categorie_repo->find_by_sejour( $sejour_id );
        $effectifs  = json_decode( (string) ( $sejour['effectifs_jours'] ?? '' ), true );
        unset( $sejour['effectifs_jours'] );
        return array_merge( $sejour, [ 'categories' => $categories, 'effectifs' => $effectifs ] );
    }

    public function find_or_fail( int $id ): array {
        $sejour = $this->sejour_repo->find_by_id( $id );
        if ( ! $sejour ) throw new NotFoundException( "Séjour #$id introuvable." );
        return $sejour;
    }

    public function check_facture_not_locked( int $sejour_id ): void {
        if ( ! $this->facture_repo ) return;
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        if ( StatutFacture::verrouillee( $facture ) ) {
            throw new ImmuabiliteFactureException( $facture['numero'] );
        }
    }

    /** Minimums proposés à la création d'une réservation (réglés par le trésorier). */
    public function minimums_defaut(): array {
        return [
            'min_personnes_defaut'  => $this->minimum_defaut( false ),
            'min_personnes_journee' => $this->minimum_defaut( true ),
            'prix_journee_seule'    => $this->prix_journee_seule(),
        ];
    }

    private function minimum_defaut( bool $journee ): int {
        return $journee
            ? (int) ( $this->config_repo->get( 'min_personnes_journee' ) ?? 40 )
            : (int) ( $this->config_repo->get( 'min_personnes_defaut' ) ?? 40 );
    }

    private function prix_journee_seule(): float {
        return (float) ( $this->config_repo->get( 'prix_journee_seule' ) ?? 10 );
    }

    /** Une réservation sans nuit a son propre prix ; les visiteurs d'un séjour gardent celui du tarif. */
    private function prix_snapshot( array $tarif, bool $journee_seule ): mixed {
        return $journee_seule ? $this->prix_journee_seule() : $tarif['prix_nuit'];
    }

    /** Une journée sans nuitée ne porte que le tarif « Présence journée ». */
    private function exiger_categories_journee( array $categories ): void {
        foreach ( $categories as $cat ) {
            $tarif = $this->tarif_repo->find_by_id( (int) $cat['tarif_personne_id'] );
            if ( ! $tarif || ! FactureCalculService::est_journee( [ 'nom_snapshot' => $tarif['nom'] ] ) ) {
                throw new InvalidInputException( 'Une réservation sans nuitée ne porte que le tarif « Présence journée ».' );
            }
        }
    }

    private function validate_dates( string $debut, string $fin ): void {
        if ( ! $debut || ! $fin ) throw new InvalidInputException( 'Les dates de début et de fin sont obligatoires.' );
        if ( $fin < $debut )     throw new InvalidInputException( 'La date de fin ne peut pas précéder la date de début.' );
    }

    private function calc_nb_nuits( string $debut, string $fin ): int {
        $d1 = new \DateTimeImmutable( $debut );
        $d2 = new \DateTimeImmutable( $fin );
        return (int) $d1->diff( $d2 )->days;
    }

    private function validate_forfait_categorie_id( array $data ): void {
        $forfait_id = (int) ( $data['tarif_forfait_categorie_id'] ?? 0 );
        if ( $forfait_id === 0 ) return;

        $cat_ids = array_map( fn( $c ) => (int) ( $c['tarif_personne_id'] ?? 0 ), $data['categories'] ?? [] );
        if ( ! in_array( $forfait_id, $cat_ids, true ) ) {
            throw new InvalidInputException(
                "tarif_forfait_categorie_id=$forfait_id ne correspond à aucune catégorie du séjour."
            );
        }
    }
}
