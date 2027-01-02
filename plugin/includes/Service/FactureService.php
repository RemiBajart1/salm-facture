<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Domain\Enums\StatutFacture;
use Locagest\Utils\Coordonnees;
use Locagest\Utils\Crypto;
use Locagest\Utils\DateSaisie;
use Locagest\Utils\Transaction;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\PaiementRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LocataireRepository;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

class FactureService {

    public function __construct(
        private readonly FactureRepository     $facture_repo,
        private readonly LigneSejourRepository $ligne_repo,
        private readonly PaiementRepository    $paiement_repo,
        private readonly ConfigSiteRepository  $config_repo,
        private readonly LocataireRepository   $locataire_repo,
        private readonly FactureCalculService  $calcul_service,
        private readonly PdfService            $pdf_service,
        private readonly FileService           $file_service,
        private readonly EmailService          $email_service,
        private readonly SejourService         $sejour_service,
        private readonly Transaction           $transaction,
        private readonly GardeService          $garde_service,
        private readonly ?LienPaiement $liens = null,
    ) {}

    private const MODES = [ 'CHEQUE', 'ESPECES', 'VIREMENT' ];
    /** Délai au-delà duquel corriger une facture émise demande une mise en garde. */
    private const HEURES_AVANT_AVERTISSEMENT = 4;

    /**
     * Établit la facture d'un séjour, ou le document qui la corrige quand une correction est ouverte.
     * Une facture EMISE est annulée et remplacée ; une facture PAYEE ne change pas : le trésorier
     * émet un avoir, une facture complémentaire, ou un avoir total suivi d'une nouvelle facture.
     *
     * @param ?string $motif     facture PAYEE seulement : MONTANT ou ADMINISTRATIF
     * @param array   $locataire nom ou adresse corrigés { nom?, adresse? }, pendant une correction
     */
    public function generer( int $sejour_id, bool $envoyer_email = true, bool $tresorier = false, ?string $motif = null, array $locataire = [] ): array {
        Crypto::exiger_cle();
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        $config = $this->config_repo->get_all();

        $resultat = $this->tout_ou_rien(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour, $config, $tresorier, $motif, $locataire ) {
                $existante = $this->facture_en_vigueur( (int) $sejour['id'] );
                if ( StatutFacture::verrouillee( $existante ) ) {
                    throw new ImmuabiliteFactureException( $existante['numero'] );
                }
                $payee         = $existante && $existante['statut'] === 'PAYEE';
                $administratif = $payee && $motif === 'ADMINISTRATIF';
                $annule        = ( $sejour['statut'] ?? '' ) === 'ANNULE';
                // Une facture d'annulation ne se réédite ici que pour son destinataire.
                if ( $annule && ! ( ! empty( $existante['correction_ouverte_le'] ) && ( ! $payee || $administratif ) ) ) {
                    throw new InvalidInputException( "Séjour annulé : seule la facture d'annulation peut être établie." );
                }
                if ( ! empty( $existante['correction_ouverte_le'] ) ) {
                    $this->corriger_locataire( $sejour, $locataire );
                }

                // Erreur administrative ou annulation : les montants facturés sont repris tels quels.
                if ( $annule || $administratif ) {
                    $lignes = $this->lignes_en_vigueur( (int) $sejour['id'] );
                } else {
                    $this->exiger_saisie_complete( $sejour );
                    $lignes = array_merge(
                        $this->lignes_de_la_saisie( $sejour, self::tarifs_figes( $config, $existante ) ),
                        $this->deductions( (int) $sejour['id'] )
                    );
                }

                return $payee
                    ? $this->corriger_facture_payee( $sejour, $config, $existante, $lignes, $tresorier, $motif, $ecrits )
                    : $this->emettre_facture( $sejour, $config, $existante, $lignes, $ecrits );
            }
        );
        [ $facture, $pdf_content ] = $resultat;
        // L'avoir qui solde l'ancienne facture part avec la nouvelle.
        if ( isset( $resultat[2] ) ) $this->envoyer( $resultat[2][0], $resultat[2][1], $envoyer_email );

        return $this->envoyer( $facture, $pdf_content, $envoyer_email );
    }

    /** Le séjour a-t-il été facturé ? La facture d'acompte (et son avoir) ne compte pas. */
    public function est_facture( int $sejour_id ): bool {
        if ( $this->facture_repo->find_active_by_sejour( $sejour_id ) ) return true;
        foreach ( $this->facture_repo->find_documents( $sejour_id ) as $document ) {
            if ( ! self::est_document_acompte( $document ) ) return true;
        }
        return false;
    }

    /**
     * Écritures réservées à un séjour sans facture, sous le même verrou que la facturation.
     *
     * @param callable $ecritures reçoit la liste des fichiers écrits, supprimés en cas d'échec
     */
    public function avant_facturation( int $sejour_id, callable $ecritures ): mixed {
        return $this->tout_ou_rien( $sejour_id, function ( array &$ecrits ) use ( $sejour_id, $ecritures ) {
            if ( $this->est_facture( $sejour_id ) ) {
                throw new ConflictException( "Le séjour est facturé : l'acompte ne se modifie plus." );
            }
            return $ecritures( $ecrits );
        } );
    }

    /** La facture d'acompte qu'aucun avoir n'a annulée, ou null. */
    public function acompte_en_vigueur( int $sejour_id ): ?array {
        $documents = $this->facture_repo->find_documents( $sejour_id );
        $annulees  = [];
        foreach ( $documents as $d ) {
            if ( $d['type'] === 'AVOIR' && self::est_document_acompte( $d ) ) $annulees[] = (int) ( $d['facture_origine_id'] ?? 0 );
        }
        $actives = array_filter( $documents, fn( $d ) => $d['type'] === 'ACOMPTE' && ! in_array( (int) $d['id'], $annulees, true ) );
        return $actives ? end( $actives ) : null;
    }

    /**
     * Établit la facture d'acompte, qui annule et remplace la précédente. À appeler dans
     * avant_facturation(), une fois le paiement enregistré.
     *
     * @return array [ la facture, son PDF ]
     */
    public function etablir_acompte( int $sejour_id, float $montant, array &$ecrits ): array {
        Crypto::exiger_cle();
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        SejourService::check_non_annule( $sejour );
        $ancienne = $this->acompte_en_vigueur( $sejour_id );
        if ( $ancienne ) $this->facture_repo->update( (int) $ancienne['id'], [ 'statut' => 'INVALIDE' ] );

        $libelle = sprintf(
            'Acompte sur le séjour du %s au %s',
            date( 'd/m/Y', strtotime( $sejour['date_debut'] ) ),
            date( 'd/m/Y', strtotime( $sejour['date_fin'] ) )
        );
        $ligne = [ 'type_ligne' => 'ACOMPTE', 'libelle' => $libelle, 'quantite' => 1, 'prix_unitaire' => $montant, 'prix_total' => $montant ];
        return $this->emettre_document( 'ACOMPTE', $sejour, $this->config_repo->get_all(), [ $ligne ], $ancienne, $ecrits );
    }

    /**
     * Annule la facture d'acompte par un avoir.
     *
     * @param bool $solde avoir sans remboursement à noter (saisie erronée)
     * @return array [ l'avoir, son PDF ], ou [ null, '' ] sans facture d'acompte
     */
    public function annuler_acompte( int $sejour_id, array &$ecrits, bool $solde = true ): array {
        Crypto::exiger_cle();
        $acompte = $this->acompte_en_vigueur( $sejour_id );
        if ( ! $acompte ) return [ null, '' ];
        return $this->emettre_document(
            'AVOIR', $this->sejour_service->get_detail( $sejour_id ), $this->config_repo->get_all(),
            self::opposees( self::lignes_figees( $acompte ) ), $acompte, $ecrits, solde: $solde
        );
    }

    /** Envoie par e-mail un document qui vient d'être établi. */
    public function envoyer_document( array $facture, string $pdf_content, bool $envoyer_email ): array {
        return $this->envoyer( $facture, $pdf_content, $envoyer_email );
    }

    /** Tous les documents émis pour un séjour, remplacés compris, du plus ancien au plus récent. */
    public function historique( int $sejour_id ): array {
        $documents = $this->facture_repo->find_historique( $sejour_id );
        $paiements = $this->paiement_repo->find_by_sejour( $sejour_id );
        return array_map( function ( array $d ) use ( $documents, $paiements ): array {
            $remplacee_par = null;
            $avoirs        = [];
            foreach ( $documents as $autre ) {
                if ( (int) ( $autre['facture_origine_id'] ?? 0 ) !== (int) $d['id'] ) continue;
                if ( $autre['type'] === 'AVOIR' ) $avoirs[] = $autre['numero'];
                elseif ( $d['statut'] === 'INVALIDE' && $autre['type'] === $d['type'] ) $remplacee_par = $autre['numero'];
            }
            // Sans la référence : les coordonnées de paiement ne sont pas pour tous les lecteurs.
            $remboursement = null;
            foreach ( $paiements as $p ) {
                if ( $d['type'] === 'AVOIR' && ( $p['notes'] ?? '' ) === 'Remboursement ' . $d['numero'] ) {
                    $remboursement = [ 'date' => $p['date_paiement'], 'mode' => $p['mode'] ];
                }
            }
            return array_intersect_key( $d, array_flip( [ 'id', 'numero', 'type', 'statut', 'montant_total', 'date_emission' ] ) )
                + [ 'remplacee_par' => $remplacee_par, 'avoirs' => $avoirs,
                    'remboursement' => $remboursement, 'annulation' => self::est_avoir_d_annulation( $d ),
                    'pdf_url' => $this->file_service->url_temporaire( $d['pdf_path'] ) ];
        }, $documents );
    }

    /** Ligne négative qui reprend, sur la facture du séjour, l'acompte déjà facturé. */
    private function deductions( int $sejour_id ): array {
        $acompte = $this->acompte_en_vigueur( $sejour_id );
        if ( ! $acompte ) return [];
        $montant = -1 * (float) $acompte['montant_total'];
        return [ [
            'type_ligne'    => 'ACOMPTE',
            'libelle'       => sprintf( 'Acompte versé – facture %s du %s', $acompte['numero'], date( 'd/m/Y', strtotime( $acompte['date_emission'] ) ) ),
            'quantite'      => 1,
            'prix_unitaire' => $montant,
            'prix_total'    => $montant,
        ] ];
    }

    /** Avoir qui porte à la fois des frais d'annulation et la déduction de l'acompte. */
    private static function est_avoir_d_annulation( array $document ): bool {
        // L'avoir d'une facture d'acompte n'a pas de frais : il ne compte pas.
        return ( $document['type'] ?? '' ) === 'AVOIR' && ! self::est_document_acompte( $document ) && (bool) array_filter(
            self::lignes_figees( $document ),
            fn( $l ) => $l['type_ligne'] === 'ACOMPTE' && (float) $l['prix_total'] < 0
        );
    }

    /** Facture d'acompte ou son avoir : toutes leurs lignes sont de l'acompte. */
    private static function est_document_acompte( array $document ): bool {
        $types = array_unique( array_column( self::lignes_figees( $document ), 'type_ligne' ) );
        return ( $document['type'] ?? '' ) === 'ACOMPTE' || $types === [ 'ACOMPTE' ];
    }

    /** Déverrouille la saisie. La facture en cours reste valable tant qu'aucun document ne la corrige. */
    public function ouvrir_correction( int $sejour_id, bool $tresorier ): array {
        return $this->tout_ou_rien( $sejour_id, function () use ( $sejour_id, $tresorier ) {
            $facture = $this->facture_a_corriger( $sejour_id, $tresorier );
            $this->facture_repo->update( (int) $facture['id'], [ 'correction_ouverte_le' => current_time( 'mysql' ) ] );
            return [ 'message' => 'Correction ouverte.', 'numero' => $facture['numero'] ];
        } );
    }

    public function abandonner_correction( int $sejour_id, bool $tresorier ): array {
        return $this->tout_ou_rien( $sejour_id, function () use ( $sejour_id, $tresorier ) {
            $facture = $this->facture_a_corriger( $sejour_id, $tresorier );
            $this->facture_repo->update( (int) $facture['id'], [ 'correction_ouverte_le' => null ] );
            return [ 'message' => 'Correction abandonnée.', 'numero' => $facture['numero'] ];
        } );
    }

    /** Une facture payée est en cours de correction : seul le trésorier touche à la saisie. */
    public function correction_payee_ouverte( int $sejour_id ): bool {
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        return $facture && $facture['statut'] === 'PAYEE' && ! empty( $facture['correction_ouverte_le'] );
    }

    /**
     * Encaisse le solde d'une facture émise, qui devient payée. La photo est exigée pour un chèque.
     *
     * @param array $data   { mode: CHEQUE|ESPECES|VIREMENT, reference?: string, montant?: paiement partiel }
     * @param array $photos [ ['content' => string, 'mime' => string] ]
     */
    public function regler( int $sejour_id, array $data, array $photos = [], bool $envoyer_email = true ): array {
        Crypto::exiger_cle();
        $mode = $this->exiger_mode( $data['mode'] ?? '' );

        [ $facture, $pdf_content ] = $this->tout_ou_rien(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour_id, $mode, $data, $photos ) {
                $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
                if ( ! $facture || ! empty( $facture['correction_ouverte_le'] ) ) {
                    throw new ConflictException( $facture ? 'Terminez ou abandonnez la correction avant d\'encaisser.' : 'Aucune facture à régler pour ce séjour.' );
                }
                $solde = $this->solde( $sejour_id );
                if ( $solde <= 0 ) throw new ConflictException( 'Il ne reste rien à encaisser pour ce séjour.' );

                $montant = $this->montant_encaisse( $data['montant'] ?? null, $solde );
                $this->encaisser( $sejour_id, $montant, $mode, (string) ( $data['reference'] ?? '' ), $photos, $ecrits );
                // Paiement partiel : la facture reste à régler.
                if ( round( $solde - $montant, 2 ) > 0 ) return [ $facture, '' ];
                return $this->marquer_reglees( $sejour_id, $ecrits );
            }
        );
        // Rien de nouveau à envoyer après un paiement partiel.
        return $this->envoyer( $facture, $pdf_content, $envoyer_email && $pdf_content !== '' );
    }

    /** Ce qui a été payé par carte, remboursements déduits. */
    private function solde_carte( int $sejour_id ): float {
        $cartes = array_filter( $this->paiement_repo->find_by_sejour( $sejour_id ), fn( $p ) => ( $p['mode'] ?? '' ) === 'CB' );
        return round( (float) array_sum( array_column( $cartes, 'montant' ) ), 2 );
    }

    /** Sans montant saisi : tout le solde. */
    private function montant_encaisse( mixed $saisi, float $solde ): float {
        if ( $saisi === null || $saisi === '' ) return $solde;

        $montant = is_numeric( $saisi ) ? round( (float) $saisi, 2 ) : 0.0;
        if ( $montant <= 0 || $montant > $solde ) {
            throw new InvalidInputException( 'Indiquez un montant entre 0 et ' . number_format( $solde, 2, ',', ' ' ) . ' €.' );
        }
        return $montant;
    }

    /**
     * Paiement saisi à part (acompte, solde) : l'enregistrement et le constat du règlement sont
     * en tout ou rien, sinon un nouvel essai après échec doublerait le paiement.
     *
     * @param callable $enregistrer écrit le paiement ; reçoit la liste des fichiers écrits
     */
    public function enregistrer_paiement( int $sejour_id, callable $enregistrer ): mixed {
        Crypto::exiger_cle();
        return $this->tout_ou_rien( $sejour_id, function ( array &$ecrits ) use ( $sejour_id, $enregistrer ) {
            $resultat = $enregistrer( $ecrits );
            if ( $this->solde( $sejour_id ) <= 0 ) $this->marquer_reglees( $sejour_id, $ecrits );
            return $resultat;
        } );
    }

    /** Ce qui reste à payer sur la facture du séjour ; 0 sans facture. */
    /** Le numéro de la facture en vigueur, null sans facture. */
    public function numero_facture( int $sejour_id ): ?string {
        return $this->facture_repo->find_active_by_sejour( $sejour_id )['numero'] ?? null;
    }

    public function reste_du( int $sejour_id ): float {
        return $this->facture_repo->find_active_by_sejour( $sejour_id ) ? max( 0, $this->solde( $sejour_id ) ) : 0;
    }

    public function est_reglee( int $sejour_id ): bool {
        return ( $this->facture_repo->find_active_by_sejour( $sejour_id )['statut'] ?? '' ) === 'PAYEE';
    }

    public function correction_ouverte( int $sejour_id ): bool {
        return ! empty( $this->facture_repo->find_active_by_sejour( $sejour_id )['correction_ouverte_le'] );
    }

    /** Le trésorier note le remboursement d'un avoir. */
    public function rembourser( int $sejour_id, int $avoir_id, array $data ): array {
        Crypto::exiger_cle();
        $mode = $data['mode'] ?? '';
        if ( ! in_array( $mode, [ 'CHEQUE', 'VIREMENT', 'CB' ], true ) ) {
            throw new InvalidInputException( 'Mode de remboursement attendu : CHEQUE, VIREMENT ou CB.' );
        }
        // Le remboursement par carte se fait dans HelloAsso : on en note la référence.
        if ( $mode === 'CB' && trim( (string) ( $data['reference'] ?? '' ) ) === '' ) {
            throw new InvalidInputException( "Indiquez la référence de l'annulation dans HelloAsso." );
        }
        $date = DateSaisie::passee( $data['date_paiement'] ?? '', 'du remboursement' );

        return $this->tout_ou_rien( $sejour_id, function ( array &$ecrits ) use ( $sejour_id, $avoir_id, $mode, $date, $data ) {
            $avoir = $this->facture_repo->find_by_id( $avoir_id );
            if ( ! $avoir || (int) $avoir['sejour_id'] !== $sejour_id || $avoir['type'] !== 'AVOIR' ) {
                throw new NotFoundException( "Avoir #$avoir_id introuvable pour ce séjour." );
            }
            if ( $avoir['statut'] !== 'EMISE' ) throw new ConflictException( 'Cet avoir est déjà soldé.' );

            // Jamais plus que ce qui a réellement été trop versé.
            $montant = max( (float) $avoir['montant_total'], $this->solde( $sejour_id ) );
            if ( $montant >= 0 ) throw new ConflictException( 'Il n\'y a plus rien à rembourser sur ce séjour.' );
            if ( $mode === 'CB' && $this->solde_carte( $sejour_id ) + $montant < -0.005 ) {
                throw new ConflictException( 'La somme à rendre dépasse ce qui a été payé par carte : remboursez par virement ou chèque.' );
            }
            $paiement = [
                'sejour_id'     => $sejour_id,
                // Négatif : c'est l'association qui rend l'argent.
                'montant'       => $montant,
                'mode'          => $mode,
                'reference'     => mb_substr( trim( (string) ( $data['reference'] ?? '' ) ), 0, 100 ),
                'date_paiement' => $date,
                'notes'         => 'Remboursement ' . $avoir['numero'],
            ];
            Transaction::verifier( $this->paiement_repo->create( $paiement ) ?: false );
            $this->acquitter( $avoir, [ $paiement ], $ecrits );
            $this->compenser( $sejour_id );
            return [ 'message' => 'Remboursement enregistré.', 'numero' => $avoir['numero'] ];
        } );
    }

    /**
     * Annule une réservation confirmée : sans frais, ou avec sa facture (acompte seul, ou base
     * forfaitaire avec ou sans énergie). Ni suppléments ni taxe de séjour. Une facture déjà établie
     * est corrigée selon les mêmes règles que les autres.
     */
    public function annuler( int $sejour_id, string $facturation, bool $avec_energie, bool $envoyer_email ): array {
        if ( ! in_array( $facturation, [ 'SANS_FRAIS', 'ACOMPTE', 'BASE' ], true ) ) {
            throw new InvalidInputException( 'Facturation attendue : SANS_FRAIS, ACOMPTE ou BASE.' );
        }
        // Sinon le séjour passerait à ANNULE sans facture.
        Crypto::exiger_cle();
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        if ( SejourService::jamais_confirme( $sejour ) ) {
            if ( $sejour['statut'] !== 'NON_CONFIRME' || $facturation !== 'SANS_FRAIS' ) {
                throw new InvalidInputException( "Réservation jamais confirmée : rien n'est à facturer." );
            }
            return $this->annuler_demande( $sejour_id, $envoyer_email );
        }
        $config = $this->config_repo->get_all();

        $acompte_carte = null;
        $resultat      = $this->tout_ou_rien(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour, $config, $facturation, $avec_energie, &$acompte_carte ) {
                $acompte_carte = $this->facturer_acompte_carte( (int) $sejour['id'], $ecrits );
                $acompte  = $facturation === 'SANS_FRAIS' ? $this->acompte_en_vigueur( (int) $sejour['id'] ) : null;
                $document = $this->etablir_annulation( $sejour, $config, $facturation, $avec_energie, $ecrits );
                if ( ! $acompte ) return $document;
                // Sans frais : l'acompte est à rendre.
                $avoir = $this->annuler_acompte( (int) $sejour['id'], $ecrits, solde: false );
                return $document[0] ? [ $document[0], $document[1], $avoir ] : $avoir;
            }
        );
        [ $facture, $pdf_content ] = $resultat;
        if ( $acompte_carte ) $this->envoyer( $acompte_carte[0], $acompte_carte[1], $envoyer_email );
        if ( isset( $resultat[2] ) ) $this->envoyer( $resultat[2][0], $resultat[2][1], $envoyer_email );
        return $facture ? $this->envoyer( $facture, $pdf_content, $envoyer_email ) : [ 'message' => 'Réservation annulée.' ];
    }

    /**
     * Un acompte versé en partie par carte n'a pas encore de facture : elle est établie à
     * l'annulation, sans quoi aucun avoir ne permettrait de noter son remboursement.
     */
    private function facturer_acompte_carte( int $sejour_id, array &$ecrits ): ?array {
        if ( $this->est_facture( $sejour_id ) || $this->acompte_en_vigueur( $sejour_id ) ) return null;

        $recus = array_filter(
            $this->paiement_repo->find_by_sejour( $sejour_id ),
            fn( $p ) => ( $p['type'] ?? '' ) === 'ACOMPTE' && ( $p['mode'] ?? '' ) === 'CB'
        );
        $montant = round( (float) array_sum( array_column( $recus, 'montant' ) ), 2 );
        return $montant > 0 ? $this->etablir_acompte( $sejour_id, $montant, $ecrits ) : null;
    }

    /** Demande jamais confirmée : seul un acompte déjà facturé reste à rendre. */
    private function annuler_demande( int $sejour_id, bool $envoyer_email ): array {
        $acompte_carte           = null;
        [ $avoir, $pdf_content ] = $this->tout_ou_rien( $sejour_id, function ( array &$ecrits ) use ( $sejour_id, &$acompte_carte ) {
            $acompte_carte = $this->facturer_acompte_carte( $sejour_id, $ecrits );
            $this->sejour_service->marquer_annule( $sejour_id, true );
            return $this->annuler_acompte( $sejour_id, $ecrits, solde: false );
        } );
        if ( $acompte_carte ) $this->envoyer( $acompte_carte[0], $acompte_carte[1], $envoyer_email );
        return $avoir ? $this->envoyer( $avoir, $pdf_content, $envoyer_email ) : [ 'message' => 'Demande annulée.' ];
    }

    /** @return array [ document établi ou null, son PDF ] */
    private function etablir_annulation( array $sejour, array $config, string $facturation, bool $avec_energie, array &$ecrits ): array {
        $sejour_id = (int) $sejour['id'];
        $existante = $this->facture_en_vigueur( $sejour_id );
        foreach ( $this->facture_repo->find_documents( $sejour_id ) as $document ) {
            if ( self::est_avoir_d_annulation( $document ) ) {
                throw new ConflictException( "L'avoir d'annulation est déjà établi." );
            }
        }
        if ( $facturation === 'BASE' && FactureCalculService::est_a_la_journee( $sejour ) ) {
            throw new InvalidInputException( "Journée sans nuitée : seul l'acompte est facturable." );
        }

        $lignes = $facturation === 'SANS_FRAIS' ? [] : $this->lignes_d_annulation( $sejour, self::tarifs_figes( $config, $existante ), $facturation, $avec_energie );
        $this->enregistrer_lignes( $sejour_id, array_map( fn( $l ) => [ 'type' => $l['type_ligne'], 'data' => $l ], $lignes ) );
        $this->sejour_service->marquer_annule( $sejour_id );
        if ( $lignes ) $lignes = array_merge( $lignes, $this->deductions( $sejour_id ) );
        $sejour = [ 'statut' => 'ANNULE' ] + $sejour;

        if ( $existante && $existante['statut'] === 'PAYEE' ) {
            // Montant dû inchangé : ni avoir ni complément à établir.
            if ( self::montants( $lignes )['montant_total'] === self::montants( $this->lignes_en_vigueur( $sejour_id ) )['montant_total'] ) {
                $this->facture_repo->update( (int) $existante['id'], [ 'correction_ouverte_le' => null ] );
                return [ null, '' ];
            }
            return $this->corriger_facture_payee( $sejour, $config, $existante, $lignes, true, 'MONTANT', $ecrits );
        }
        // Acompte supérieur aux frais : la différence est à rendre, donc un avoir.
        if ( $lignes && self::montants( $lignes )['montant_total'] < 0 ) {
            if ( $existante ) $this->facture_repo->update( (int) $existante['id'], [ 'statut' => 'INVALIDE', 'correction_ouverte_le' => null ] );
            return $this->emettre_document( 'AVOIR', $sejour, $config, $lignes, $this->acompte_en_vigueur( $sejour_id ), $ecrits );
        }
        if ( $lignes ) return $this->emettre_facture( $sejour, $config, $existante, $lignes, $ecrits );
        // Sans frais : une facture émise ne disparaît pas, un avoir la solde.
        if ( ! $existante ) return [ null, '' ];

        $this->facture_repo->update( (int) $existante['id'], [ 'correction_ouverte_le' => null ] );
        return $this->emettre_document( 'AVOIR', $sejour, $config, self::opposees( $this->lignes_en_vigueur( $sejour_id ) ), $existante, $ecrits );
    }

    private function lignes_d_annulation( array $sejour, array $config, string $facturation, bool $avec_energie ): array {
        $sejour['min_personnes_total'] = FactureCalculService::min_personnes( $sejour, $config );
        if ( FactureCalculService::est_a_la_journee( $sejour ) ) {
            $sejour['montant_chauffage'] = FactureCalculService::montant_chauffage( $this->ligne_repo->find_by_sejour( (int) $sejour['id'] ) );
        }
        [ $montant, $libelle ] = $facturation === 'ACOMPTE'
            ? [ FactureCalculService::montant_acompte( $sejour ), 'Annulation – acompte de réservation' ]
            : [ FactureCalculService::montant_forfait( $sejour ), 'Annulation – forfait hébergement' ];

        $lignes = [ [ 'type_ligne' => 'HEBERGEMENT', 'libelle' => $libelle, 'quantite' => 1, 'prix_unitaire' => $montant, 'prix_total' => $montant ] ];
        if ( $facturation === 'BASE' && $avec_energie ) {
            $lignes[] = [ 'type_ligne' => 'ENERGIE' ] + $this->calcul_service->calculer_energie(
                (int) $sejour['nb_nuits'],
                (int) ( $config['energie_nb_nuits'] ?? 2 ),
                (float) ( $config['energie_prix_nuit'] ?? 80 )
            );
        }
        return $lignes;
    }

    /** Les lignes calculées à partir de la saisie, suivies des suppléments. */
    private function lignes_de_la_saisie( array $sejour, array $config ): array {
        $sejour_id = (int) $sejour['id'];
        [
            'hebergement'  => $heberg,
            'energie'      => $energie,
            'taxe'         => $taxe,
            'taxe_enfants' => $taxe_enfants,
        ] = $this->calculer_lignes( $sejour, $config );

        // Journée sans nuitée : ni énergie ni taxe, donc pas de ligne.
        $calculees = array_map( fn( $l ) => [ 'type' => 'HEBERGEMENT', 'data' => $l ], $heberg );
        if ( $energie ) $calculees[] = [ 'type' => 'ENERGIE', 'data' => $energie ];
        if ( $taxe )    $calculees[] = [ 'type' => 'TAXE', 'data' => $taxe ];
        // N'ajouter la ligne enfants que si > 0 personnes ou tarif > 0
        if ( $taxe_enfants && ( $taxe_enfants['prix_total'] > 0 || (int) ( $sejour['nb_enfants'] ?? 0 ) > 0 ) ) {
            $calculees[] = [ 'type' => 'TAXE', 'data' => $taxe_enfants ];
        }
        $this->enregistrer_lignes( $sejour_id, $calculees );

        $supplements = array_filter(
            $this->ligne_repo->find_by_sejour( $sejour_id ),
            fn( $l ) => in_array( $l['type_ligne'], [ 'SUPPLEMENT', 'LIBRE' ], true )
        );
        return array_values( array_merge(
            array_map( fn( $l ) => [ 'type_ligne' => $l['type'] ] + $l['data'], $calculees ),
            $supplements
        ) );
    }

    /** Nouvelle facture ; celle qu'elle remplace est conservée, écartée des montants dus. */
    private function emettre_facture( array $sejour, array $config, ?array $remplacee, array $lignes, array &$ecrits ): array {
        if ( $remplacee ) {
            $this->facture_repo->update( (int) $remplacee['id'], [ 'statut' => 'INVALIDE', 'correction_ouverte_le' => null ] );
            // Un brouillon resté d'un PDF en échec n'a jamais été émis : rien à citer.
            if ( ! in_array( $remplacee['statut'], [ 'EMISE', 'PAYEE' ], true ) ) $remplacee = null;
        }
        return $this->emettre_document( 'FACTURE', $sejour, $config, $lignes, $remplacee, $ecrits );
    }

    private function corriger_facture_payee( array $sejour, array $config, array $payee, array $lignes, bool $tresorier, ?string $motif, array &$ecrits ): array {
        if ( ! $tresorier ) throw new ForbiddenException( 'La facture est payée : seul le trésorier peut la corriger.' );
        $sejour_id = (int) $sejour['id'];
        $en_vigueur = $this->lignes_en_vigueur( $sejour_id );
        $this->facture_repo->update( (int) $payee['id'], [ 'correction_ouverte_le' => null ] );

        if ( $motif === 'ADMINISTRATIF' ) {
            // Avoir total puis facture corrigée : l'argent reçu se rattache à la nouvelle.
            // L'avoir total annule aussi les compléments restés impayés.
            foreach ( $this->facture_repo->find_documents( $sejour_id ) as $d ) {
                if ( $d['type'] !== 'AVOIR' && $d['statut'] === 'EMISE' ) {
                    $this->facture_repo->update( (int) $d['id'], [ 'statut' => 'PAYEE' ] );
                }
            }
            $avoir    = $this->emettre_document( 'AVOIR', $sejour, $config, self::opposees( $en_vigueur ), $payee, $ecrits, solde: true );
            $nouvelle = $this->emettre_document( 'FACTURE', $sejour, $config, $lignes, null, $ecrits );
            return [ ...$nouvelle, $avoir ];
        }
        if ( $motif !== 'MONTANT' ) {
            throw new InvalidInputException( 'Précisez le motif de la correction : MONTANT ou ADMINISTRATIF.' );
        }
        $ecart = self::ecart( $en_vigueur, $lignes );
        $total = round( array_sum( array_column( $ecart, 'prix_total' ) ), 2 );
        if ( $total === 0.0 ) {
            throw new InvalidInputException( 'Les montants ne changent pas. Pour un nom ou une adresse, choisissez l\'erreur administrative.' );
        }
        return $this->emettre_document( $total < 0 ? 'AVOIR' : 'COMPLEMENT', $sejour, $config, $ecart, $payee, $ecrits );
    }

    /**
     * Enregistre un document et son PDF. Tout ce qu'il affiche est figé ici : il ne sera jamais
     * relu depuis le séjour ni la configuration.
     *
     * @param ?array $origine facture remplacée, soldée ou complétée
     * @param bool   $solde   avoir sans mouvement d'argent
     */
    private function emettre_document( string $type, array $sejour, array $config, array $lignes, ?array $origine, array &$ecrits, bool $solde = false ): array {
        $sejour_id = (int) $sejour['id'];
        $locataire = $sejour['locataire_id'] ? $this->locataire_repo->find_by_id( (int) $sejour['locataire_id'] ) : [];
        $montants  = self::montants( $lignes );
        $numero    = $this->facture_repo->next_numero_dans_transaction( $type === 'AVOIR' ? 'AV' : 'FAC' );

        $document = [
            'sejour_id'                    => $sejour_id,
            'numero'                       => $numero,
            'type'                         => $type,
            'statut'                       => 'EMISE',
            'facture_origine_id'           => $origine ? (int) $origine['id'] : null,
            // Repère : ce qui a été payé avant ce document ne le règle pas.
            'paiement_anterieur_id'        => (int) max( [ 0, ...array_column( $this->paiement_repo->find_by_sejour( $sejour_id ), 'id' ) ] ),
            'locataire_nom_snapshot'       => $locataire['nom']      ?? '',
            'locataire_email_snapshot'     => $locataire['email']    ?? '',
            'locataire_adresse_snapshot'   => Coordonnees::adresse_complete( $locataire['adresse'] ?? '', $locataire['code_postal'] ?? '', $locataire['ville'] ?? '' ),
            'iban_snapshot'                => $config['iban']                ?? '',
            'adresse_facturation_snapshot' => $config['adresse_facturation'] ?? '',
            'nom_association_snapshot'     => $config['nom_association']     ?? 'UCJG Salm',
            'siret_snapshot'               => $config['siret']               ?? '',
            'telephone_snapshot'           => $config['telephone_facturation'] ?? '',
            'mention_tva_snapshot'         => $config['mention_tva']         ?? '',
            'lignes_snapshot'              => json_encode( $lignes, JSON_UNESCAPED_UNICODE ),
            'periode_snapshot'             => json_encode( array_intersect_key( $sejour, array_flip( [ 'date_debut', 'date_fin', 'nb_nuits' ] ) ) ),
            // Personne n'est accueilli avant le séjour (acompte) ni après une annulation.
            'accueil_snapshot'             => in_array( $type, [ 'FACTURE', 'COMPLEMENT' ], true ) && ( $sejour['statut'] ?? '' ) !== 'ANNULE'
                ? $this->garde_service->prenoms( $sejour_id ) : '',
            'date_echeance'                => $this->echeance( $config ),
            'date_emission'                => current_time( 'Y-m-d' ),
        ] + $montants;
        // Un avoir porte le destinataire de la facture qu'il annule, même corrigé depuis.
        if ( $type === 'AVOIR' && $origine ) {
            $champs   = array_flip( [ 'locataire_nom_snapshot', 'locataire_email_snapshot', 'locataire_adresse_snapshot' ] );
            $document = array_intersect_key( $origine, $champs ) + $document;
        }
        $document['id'] = $this->facture_repo->create( $document );
        Transaction::verifier( $document['id'] ?: false );

        // Déjà couverte par les paiements reçus : la facture naît payée, sans rien à rembourser pour un avoir.
        $paiements = $this->paiement_repo->find_by_sejour( $sejour_id );
        if ( $type === 'AVOIR' ) {
            $reglee = $solde || $this->solde( $sejour_id ) >= 0;
        } else {
            $reglee = $paiements && $this->solde( $sejour_id ) <= 0;
        }
        if ( $reglee ) $document['statut'] = 'PAYEE';

        // Les paiements déjà reçus ne concernent que la facture entière, pas un avoir ni un complément.
        $pdf_content          = $this->pdf( $document, in_array( $type, [ 'FACTURE', 'ACOMPTE' ], true ) ? $paiements : [] );
        $document['pdf_path'] = $ecrits[] = $this->file_service->save_pdf( $pdf_content, $numero );
        $this->facture_repo->update( (int) $document['id'], [ 'pdf_path' => $document['pdf_path'], 'statut' => $document['statut'] ] );
        $this->compenser( $sejour_id );

        return [ $document, $pdf_content ];
    }

    /** Le PDF est produit à nouveau avec le règlement, à partir des données figées ; l'original est gardé. */
    private function acquitter( array $document, array $paiements, array &$ecrits ): array {
        $document['statut'] = 'PAYEE';
        $pdf_content        = $this->pdf( $document, $paiements );
        $chemin             = $ecrits[] = $this->file_service->save_pdf( $pdf_content, $document['numero'] . '-acquittee' );
        $this->facture_repo->update( (int) $document['id'], [
            'statut'           => 'PAYEE',
            'pdf_path'         => $chemin,
            'pdf_origine_path' => $document['pdf_path'],
        ] );
        $document['pdf_path'] = $chemin;
        return [ $document, $pdf_content ];
    }

    /** @return array [ dernière facture devenue payée, son PDF ] */
    private function marquer_reglees( int $sejour_id, array &$ecrits ): array {
        $paiements = array_values( array_filter(
            $this->paiement_repo->find_by_sejour( $sejour_id ),
            fn( $p ) => (float) $p['montant'] > 0
        ) );
        $derniere = [ null, '' ];
        if ( ! $paiements ) return $derniere;

        foreach ( $this->facture_repo->find_documents( $sejour_id ) as $document ) {
            if ( $document['type'] !== 'AVOIR' && $document['statut'] === 'EMISE' ) {
                // Un complément ne liste que ce qui l'a réglé, pas les paiements de la facture d'origine.
                $regles   = $document['type'] === 'COMPLEMENT'
                    ? array_values( array_filter( $paiements, fn( $p ) => (int) $p['id'] > (int) $document['paiement_anterieur_id'] ) )
                    : $paiements;
                $derniere = $this->acquitter( $document, $regles, $ecrits );
            }
        }
        $this->compenser( $sejour_id );
        return $derniere;
    }

    /**
     * Avoirs et factures se compensent : quand rien n'est plus dû, aucune facture ne reste « à
     * régler » ; quand rien n'est à rendre, aucun avoir ne reste « à rembourser ».
     */
    private function compenser( int $sejour_id ): void {
        $solde = $this->solde( $sejour_id );
        foreach ( $this->facture_repo->find_documents( $sejour_id ) as $d ) {
            $soldee = $d['type'] === 'AVOIR' ? $solde >= 0 : $solde <= 0;
            if ( $d['statut'] === 'EMISE' && $soldee ) {
                $this->facture_repo->update( (int) $d['id'], [ 'statut' => 'PAYEE' ] );
            }
        }
    }

    /** Les avoirs ont annulé tout ce qui avait été facturé. */
    private function annulee_par_avoir( int $sejour_id ): bool {
        $documents = $this->facture_repo->find_documents( $sejour_id );
        return in_array( 'AVOIR', array_column( $documents, 'type' ), true )
            && round( array_sum( array_column( $documents, 'montant_total' ) ), 2 ) === 0.0;
    }

    /** La facture à remplacer ou à corriger ; aucune si un avoir l'a déjà annulée en entier. */
    private function facture_en_vigueur( int $sejour_id ): ?array {
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        return $facture && $this->annulee_par_avoir( $sejour_id ) ? null : $facture;
    }

    private function corriger_locataire( array $sejour, array $saisie ): void {
        $champs = array_filter( array_map(
            fn( $valeur ) => trim( (string) $valeur ),
            array_intersect_key( $saisie, array_flip( [ 'nom', 'adresse' ] ) )
        ) );
        // L'adresse corrigée est saisie en entier : l'ancienne localité ne doit pas s'y ajouter.
        if ( isset( $champs['adresse'] ) ) $champs += [ 'code_postal' => '', 'ville' => '' ];
        if ( $champs && ! empty( $sejour['locataire_id'] ) ) {
            $this->locataire_repo->update( (int) $sejour['locataire_id'], $champs );
        }
    }

    /** Une correction garde les tarifs d'énergie et de taxe de la facture, même s'ils ont changé depuis. */
    private static function tarifs_figes( array $config, ?array $facture ): array {
        $periode = json_decode( (string) ( $facture['periode_snapshot'] ?? '' ), true );
        foreach ( self::lignes_figees( $facture ?? [] ) as $l ) {
            $cle = match ( true ) {
                $l['type_ligne'] === 'ENERGIE' => 'energie_prix_nuit',
                $l['type_ligne'] === 'TAXE'    => self::est_taxe_enfants( $l ) ? 'taxe_enfant_nuit' : 'taxe_adulte_nuit',
                default                        => null,
            };
            if ( $cle ) $config[ $cle ] = (float) $l['prix_unitaire'];
            // Forfait énergie plafonné à l'émission : le plafond est figé lui aussi.
            if ( $l['type_ligne'] === 'ENERGIE' && (float) $l['quantite'] < (int) ( $periode['nb_nuits'] ?? 0 ) ) {
                $config['energie_nb_nuits'] = (int) $l['quantite'];
            }
        }
        return $config;
    }

    private static function est_taxe_enfants( array $ligne ): bool {
        return $ligne['type_ligne'] === 'TAXE' && str_contains( mb_strtolower( $ligne['libelle'] ), 'enfant' );
    }

    private function encaisser( int $sejour_id, float $montant, string $mode, string $reference, array $photos, array &$ecrits ): void {
        if ( $mode === 'CHEQUE' && ! $photos ) {
            throw new InvalidInputException( 'La photo du chèque est obligatoire.' );
        }
        $id = $this->paiement_repo->create( [
            'sejour_id'     => $sejour_id,
            'montant'       => $montant,
            'mode'          => $mode,
            'reference'     => $reference,
            'date_paiement' => current_time( 'Y-m-d' ),
            'notes'         => '',
        ] );
        Transaction::verifier( $id ?: false );

        if ( $mode !== 'CHEQUE' ) return;
        $chemins = [];
        foreach ( $photos as $i => $photo ) {
            $chemins[] = $ecrits[] = $this->file_service->save_cheque( $id, $photo['content'], $photo['mime'], $i );
        }
        $this->paiement_repo->update( $id, [ 'photo_cheque_path' => json_encode( $chemins ) ] );
    }

    /** Ce que le locataire doit encore (négatif : à lui rembourser). */
    private function solde( int $sejour_id ): float {
        $du = array_sum( array_column( $this->facture_repo->find_documents( $sejour_id ), 'montant_total' ) );
        $recu = array_sum( array_column( $this->paiement_repo->find_by_sejour( $sejour_id ), 'montant' ) );
        return round( $du - $recu, 2 );
    }

    private function facture_a_corriger( int $sejour_id, bool $tresorier ): array {
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id )
            ?? throw new NotFoundException( "Aucune facture à corriger pour le séjour #$sejour_id." );
        if ( $facture['statut'] === 'PAYEE' && ! $tresorier ) {
            throw new ForbiddenException( 'La facture est payée : seul le trésorier peut la corriger.' );
        }
        return $facture;
    }

    private function exiger_mode( mixed $mode ): string {
        if ( ! in_array( $mode, self::MODES, true ) ) {
            throw new InvalidInputException( 'Mode de paiement attendu : CHEQUE, ESPECES ou VIREMENT.' );
        }
        return $mode;
    }

    /** Lignes dues aujourd'hui : la facture, ses compléments et ses avoirs additionnés. */
    private function lignes_en_vigueur( int $sejour_id ): array {
        $lignes = [];
        foreach ( $this->facture_repo->find_documents( $sejour_id ) as $document ) {
            if ( self::est_document_acompte( $document ) ) continue;
            $lignes = array_merge( $lignes, self::lignes_figees( $document ) );
        }
        $lignes = self::regrouper( $lignes );
        // Même ordre que sur une facture : hébergement, énergie, taxe, puis le reste.
        $rang = fn( $l ) => array_search( $l['type_ligne'], [ 'HEBERGEMENT', 'ENERGIE', 'TAXE' ], true );
        usort( $lignes, fn( $a, $b ) => ( $rang( $a ) === false ? 3 : $rang( $a ) ) <=> ( $rang( $b ) === false ? 3 : $rang( $b ) ) );
        return $lignes;
    }

    private static function lignes_figees( array $document ): array {
        return json_decode( (string) ( $document['lignes_snapshot'] ?? '' ), true ) ?: [];
    }

    /** Additionne les lignes de même nature, libellé et prix ; les lignes annulées disparaissent. */
    private static function regrouper( array $lignes ): array {
        $groupes = [];
        foreach ( $lignes as $l ) {
            // Une saisie libre validée (ancien fonctionnement) est devenue SUPPLEMENT : ce n'est pas un écart entre deux documents.
            $nature = $l['type_ligne'] === 'LIBRE' ? 'SUPPLEMENT' : $l['type_ligne'];
            $cle    = $nature . '|' . $l['libelle'] . '|' . number_format( abs( (float) $l['prix_unitaire'] ), 2, '.', '' );
            if ( ! isset( $groupes[ $cle ] ) ) {
                $groupes[ $cle ] = [ 'quantite' => 0.0, 'prix_total' => 0.0 ] + array_intersect_key( $l, array_flip( [ 'type_ligne', 'libelle', 'prix_unitaire' ] ) );
            }
            $groupes[ $cle ]['quantite']   += (float) $l['quantite'];
            $groupes[ $cle ]['prix_total'] = round( $groupes[ $cle ]['prix_total'] + (float) $l['prix_total'], 2 );
        }
        return array_values( array_filter( $groupes, fn( $g ) => round( $g['quantite'], 3 ) != 0.0 || $g['prix_total'] != 0.0 ) );
    }

    private static function opposees( array $lignes ): array {
        return array_map( fn( $l ) => [
            'quantite'   => -1 * (float) $l['quantite'],
            'prix_total' => -1 * (float) $l['prix_total'],
        ] + $l, $lignes );
    }

    private static function ecart( array $avant, array $apres ): array {
        return self::regrouper( array_merge( self::opposees( $avant ), $apres ) );
    }

    /** Totaux par nature, calculés sur les lignes du document. */
    private static function montants( array $lignes ): array {
        $total = fn( callable $filtre ) => round( array_sum( array_column( array_filter( $lignes, $filtre ), 'prix_total' ) ), 2 );
        $enfants = self::est_taxe_enfants( ... );

        return [
            'montant_hebergement'  => $total( fn( $l ) => $l['type_ligne'] === 'HEBERGEMENT' ),
            'montant_energie'      => $total( fn( $l ) => $l['type_ligne'] === 'ENERGIE' ),
            'montant_taxe'         => $total( fn( $l ) => $l['type_ligne'] === 'TAXE' && ! $enfants( $l ) ),
            'montant_taxe_enfants' => $total( $enfants ),
            'montant_supplements'  => $total( fn( $l ) => in_array( $l['type_ligne'], [ 'SUPPLEMENT', 'LIBRE' ], true ) ),
            'montant_total'        => $total( fn() => true ),
        ];
    }

    /**
     * Sans saisie pour chaque nuit (jamais faite, ou périmée après un changement de dates ou de
     * catégories), les nuits manquantes seraient facturées au forfait et sans taxe.
     */
    private function exiger_saisie_complete( array $sejour ): void {
        if ( FactureCalculService::est_a_la_journee( $sejour ) ) {
            if ( empty( $sejour['effectifs']['journees'] ) ) {
                throw new InvalidInputException( 'Saisissez les personnes présentes avant de facturer.' );
            }
            return;
        }
        $saisies = array_column( $sejour['effectifs']['nuits'] ?? [], 'date' );
        if ( array_diff( array_column( FactureCalculService::nuits( $sejour ), 'date' ), $saisies ) ) {
            throw new InvalidInputException(
                'Saisissez les personnes pour chaque nuit du séjour avant de facturer.'
            );
        }
    }

    /**
     * Écritures d'une facture en tout ou rien. Le verrou sur le séjour met à la file les demandes
     * simultanées ; un échec supprime aussi les fichiers déjà écrits.
     */
    private function tout_ou_rien( int $sejour_id, callable $ecritures ): mixed {
        $ecrits = [];
        try {
            return $this->transaction->executer( function () use ( $sejour_id, $ecritures, &$ecrits ) {
                $this->facture_repo->verrouiller_sejour( $sejour_id );
                return $ecritures( $ecrits );
            } );
        } catch ( \Throwable $e ) {
            array_map( $this->file_service->supprimer( ... ), $ecrits );
            throw $e;
        }
    }

    /** Remplace les lignes calculées du séjour. */
    private function enregistrer_lignes( int $sejour_id, array $lignes ): void {
        $this->ligne_repo->delete_calculated_lines( $sejour_id );
        foreach ( $lignes as $i => $entry ) {
            $this->ligne_repo->create( [
                'sejour_id'     => $sejour_id,
                'type_ligne'    => $entry['type'],
                'libelle'       => $entry['data']['libelle'],
                'quantite'      => $entry['data']['quantite'],
                'prix_unitaire' => $entry['data']['prix_unitaire'],
                'prix_total'    => $entry['data']['prix_total'],
                'statut'        => 'CONFIRME',
                'ordre'         => $i,
            ] );
        }
    }

    private function echeance( array $config ): string {
        $delai = (int) ( $config['delai_reglement_jours'] ?? 7 );
        return date( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " +{$delai} days" ) );
    }

    /** PDF d'un document à partir de ses seules données figées. */
    private function pdf( array $document, array $paiements, bool $avec_lien = true ): string {
        if ( ! empty( $document['facture_origine_id'] ) ) {
            $origine = $this->facture_repo->find_by_id( (int) $document['facture_origine_id'] );
            $document['origine_numero'] = $origine['numero'] ?? '';
            $document['origine_date']   = $origine['date_emission'] ?? '';
        }
        // La facture d'acompte ne montre que l'acompte ; une facture qui le déduit en ligne ne le reprend pas.
        $est_acompte = self::est_document_acompte( $document );
        if ( $est_acompte || in_array( 'ACOMPTE', array_column( self::lignes_figees( $document ), 'type_ligne' ), true ) ) {
            $paiements = array_values( array_filter( $paiements, fn( $p ) => ( ( $p['type'] ?? '' ) === 'ACOMPTE' ) === $est_acompte ) );
        }
        // Un document à régler porte le lien de paiement, figé avec lui ; le PDF réglé ne le porte plus.
        // Jamais ajouté après coup : un PDF reconstitué ne le reçoit pas.
        if ( $avec_lien && $this->a_regler( $document ) ) {
            $document['paiement_cb'] = $this->liens?->document( (int) $document['sejour_id'], 'SOLDE' );
        }
        return $this->pdf_service->generer(
            $document,
            json_decode( (string) ( $document['periode_snapshot'] ?? '' ), true ) ?: [],
            self::lignes_figees( $document ),
            $paiements
        );
    }

    /** Envoie le document si demandé ; `email_envoye` dit si l'envoi a abouti. */
    private function envoyer( array $facture, string $pdf_content, bool $envoyer_email ): array {
        $facture['email_envoye'] = false;
        if ( $envoyer_email && ! empty( $facture['locataire_email_snapshot'] ) ) {
            $lien = $this->a_regler( $facture ) ? $this->liens?->document( (int) $facture['sejour_id'], 'SOLDE' ) : null;
            $facture['email_envoye'] = $this->email_service->envoyer_facture(
                $lien ? $facture + [ 'lien_paiement' => $lien['url'] ] : $facture, $pdf_content, $facture['numero']
            );
        }
        return $facture;
    }

    private function a_regler( array $document ): bool {
        // Le lien paie le solde du séjour : jamais sur une facture d'acompte, d'un autre montant.
        return ( $document['statut'] ?? '' ) !== 'PAYEE' && ! in_array( $document['type'] ?? 'FACTURE', [ 'AVOIR', 'ACOMPTE' ], true )
            && ! empty( $document['sejour_id'] );
    }

    /**
     * Lignes d'un séjour : celles de la facture en vigueur, sinon un aperçu recalculé sur la saisie actuelle.
     */
    public function lignes( int $sejour_id ): array {
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        if ( StatutFacture::verrouillee( $facture ) ) {
            return $this->lignes_numerotees( $sejour_id );
        }
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        if ( ( $sejour['statut'] ?? '' ) === 'ANNULE' ) return $facture ? $this->lignes_numerotees( $sejour_id ) : [];
        $calculees = $this->calculer_lignes( $sejour, self::tarifs_figes( $this->config_repo->get_all(), $facture ) );
        $types     = [ 'hebergement' => 'HEBERGEMENT', 'energie' => 'ENERGIE', 'taxe' => 'TAXE', 'taxe_enfants' => 'TAXE' ];
        $apercu    = [];
        foreach ( $calculees as $cle => $valeur ) {
            if ( ! $valeur ) continue;
            foreach ( $cle === 'hebergement' ? $valeur : [ $valeur ] as $i => $ligne ) {
                if ( $cle === 'taxe_enfants' && $ligne['prix_total'] <= 0 ) continue;
                $apercu[] = [ 'id' => "apercu-$cle-$i", 'sejour_id' => $sejour_id, 'type_ligne' => $types[ $cle ], 'statut' => 'CONFIRME' ] + $ligne;
            }
        }
        $saisies = array_filter(
            $this->ligne_repo->find_by_sejour( $sejour_id ),
            fn( $l ) => in_array( $l['type_ligne'], [ 'SUPPLEMENT', 'LIBRE' ], true )
        );
        $acomptes = array_map(
            fn( $l ) => [ 'id' => 'apercu-acompte', 'sejour_id' => $sejour_id, 'statut' => 'CONFIRME' ] + $l,
            $this->deductions( $sejour_id )
        );
        return array_merge( $apercu, array_values( $saisies ), $acomptes );
    }

    /** Les lignes en vigueur, avec l'identifiant attendu par l'affichage. */
    private function lignes_numerotees( int $sejour_id ): array {
        return array_map(
            fn( $l, $i ) => [ 'id' => "facture-$i", 'sejour_id' => $sejour_id, 'statut' => 'CONFIRME' ] + $l,
            $lignes = $this->lignes_en_vigueur( $sejour_id ),
            array_keys( $lignes )
        );
    }

    private function calculer_lignes( array $sejour, array $config ): array {
        $sejour_id  = (int) ( $sejour['id'] ?? 0 );
        $categories = $sejour['categories'];

        // Calcul des lignes
        $min_personnes = FactureCalculService::min_personnes( $sejour, $config );
        if ( FactureCalculService::est_a_la_journee( $sejour ) ) {
            return [
                'hebergement'  => [ $this->calcul_service->calculer_journee( $categories, $sejour['effectifs']['journees'] ?? [], $min_personnes ) ],
                'energie'      => null,
                'taxe'         => null,
                'taxe_enfants' => null,
            ];
        }
        $forfait_id    = (int) ( $sejour['tarif_forfait_categorie_id'] ?? 0 );
        // Référence non définie ou absente du séjour : repli sur le tarif plein
        $reference = FactureCalculService::categorie_reference( $categories, $forfait_id );
        if ( $reference && (int) $reference['tarif_personne_id'] !== $forfait_id ) {
            error_log( "[LocaGest][WARN] Séjour #$sejour_id : référence forfait #$forfait_id absente, repli sur le tarif plein." );
            $forfait_id = (int) $reference['tarif_personne_id'];
        }

        $lignes_heberg = array_merge(
            $this->calcul_service->calculer_hebergement(
                $categories,
                FactureCalculService::nuits( $sejour ),
                $min_personnes,
                $forfait_id
            ),
            $this->calcul_service->calculer_presence_journee( $categories, $sejour['effectifs']['journees'] ?? [] )
        );
        $ligne_energie = $this->calcul_service->calculer_energie(
            (int) $sejour['nb_nuits'],
            (int) ( $config['energie_nb_nuits'] ?? 2 ),
            (float) ( $config['energie_prix_nuit'] ?? 80 )
        );
        $ligne_taxe = $this->calcul_service->calculer_taxe(
            (int) $sejour['nb_adultes'],
            (float) ( $config['taxe_adulte_nuit'] ?? 0.88 )
        );
        $ligne_taxe_enfants = $this->calcul_service->calculer_taxe_enfants(
            (int) ( $sejour['nb_enfants'] ?? 0 ),
            (float) ( $config['taxe_enfant_nuit'] ?? 0.00 )
        );

        return [
            'hebergement'  => $lignes_heberg,
            'energie'      => $ligne_energie,
            'taxe'         => $ligne_taxe,
            'taxe_enfants' => $ligne_taxe_enfants,
        ];
    }

    /** Renvoie par e-mail le dernier document établi, avec son PDF existant. */
    public function renvoyer( int $sejour_id ): void {
        $documents = $this->facture_repo->find_documents( $sejour_id );
        $facture   = end( $documents );
        if ( ! $facture ) throw new NotFoundException( "Aucune facture pour le séjour #$sejour_id." );
        if ( empty( $facture['locataire_email_snapshot'] ) ) throw new InvalidInputException( 'Aucun email locataire pour ce séjour.' );

        $pdf_content = $facture['pdf_path'] ? $this->file_service->lire( $facture['pdf_path'] ) : '';
        // Fichier disparu : reconstitué à l'identique depuis les données figées.
        if ( ! $pdf_content ) {
            $paiements = $this->paiement_repo->find_by_sejour( $sejour_id );
            // Facture à régler : seuls les paiements déjà reçus à son émission (acompte) y figurent.
            if ( $facture['statut'] !== 'PAYEE' ) {
                $paiements = $facture['type'] === 'FACTURE'
                    ? array_values( array_filter( $paiements, fn( $p ) => (int) $p['id'] <= (int) $facture['paiement_anterieur_id'] ) )
                    : [];
            }
            $pdf_content = $this->pdf( $facture, $paiements, avec_lien: false );
        }

        $this->envoyer( $facture, $pdf_content, true );
    }

    public function get_by_sejour( int $sejour_id ): array {
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        if ( ! $facture ) throw new NotFoundException( "Aucune facture pour le séjour #$sejour_id." );

        $facture['lignes']             = self::lignes_figees( $facture );
        $facture['solde']              = $this->solde( $sejour_id );
        $facture['annulee_par_avoir']  = $this->annulee_par_avoir( $sejour_id );
        $facture['correction_ouverte'] = ! empty( $facture['correction_ouverte_le'] );
        $facture['correction_tardive'] = $facture['statut'] === 'EMISE'
            && $this->facture_repo->premiere_emission_plus_ancienne_que( $sejour_id, self::HEURES_AVANT_AVERTISSEMENT );
        $facture['documents'] = array_map( function ( array $d ): array {
            return array_intersect_key( $d, array_flip( [ 'id', 'numero', 'type', 'statut', 'montant_total', 'date_emission' ] ) )
                + ( $d['pdf_path'] ? [ 'pdf_url' => $this->file_service->url_temporaire( $d['pdf_path'] ) ] : [] );
        }, $this->facture_repo->find_documents( $sejour_id ) );
        // Le chemin interne des photos ne sort pas de l'API.
        $facture['paiements'] = array_map(
            fn( $paiement ) => array_diff_key( $paiement, [ 'photo_cheque_path' => null ] ),
            $this->paiement_repo->find_by_sejour( $sejour_id )
        );
        if ( $facture['pdf_path'] ) {
            $facture['pdf_url'] = $this->file_service->url_temporaire( $facture['pdf_path'] );
        }
        unset( $facture['lignes_snapshot'], $facture['pdf_path'], $facture['pdf_origine_path'] );
        return $facture;
    }
}
