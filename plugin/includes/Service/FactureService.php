<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Domain\Enums\StatutFacture;
use Locagest\Utils\Crypto;
use Locagest\Utils\Transaction;
use Locagest\Utils\Exceptions\ConflictException;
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
    ) {}

    /**
     * Génère la facture proforma d'un séjour : elle ne devient définitive qu'à son règlement.
     * Lance 409 si une proforma ou une facture est déjà établie.
     */
    public function generer( int $sejour_id, bool $envoyer_email = true ): array {
        Crypto::exiger_cle();
        $sejour     = $this->sejour_service->get_detail( $sejour_id );
        $config     = $this->config_repo->get_all();

        [ $facture, $pdf_content ] = $this->tout_ou_rien(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour, $config ) {
                return $this->etablir_proforma( $sejour, $config, $ecrits );
            }
        );
        return $this->envoyer( $facture, $pdf_content, $envoyer_email );
    }

    private function etablir_proforma( array $sejour, array $config, array &$ecrits ): array {
        $sejour_id = (int) $sejour['id'];
        $existing  = $this->facture_modifiable( $sejour_id );
        if ( $existing && $existing['statut'] === 'PROFORMA' ) {
            throw new ImmuabiliteFactureException( $existing['numero'] );
        }
        if ( ( $sejour['statut'] ?? '' ) === 'ANNULE' ) {
            throw new InvalidInputException( "Séjour annulé : seule la facture d'annulation peut être établie." );
        }

        $this->exiger_saisie_complete( $sejour );

        [
            'hebergement'  => $lignes_heberg,
            'energie'      => $ligne_energie,
            'taxe'         => $ligne_taxe,
            'taxe_enfants' => $ligne_taxe_enfants,
        ] = $this->calculer_lignes( $sejour, $config );

        // Journée sans nuitée : ni énergie ni taxe, donc pas de ligne.
        $lignes_calculees = array_map( fn( $l ) => [ 'type' => 'HEBERGEMENT', 'data' => $l ], $lignes_heberg );
        if ( $ligne_energie ) $lignes_calculees[] = [ 'type' => 'ENERGIE', 'data' => $ligne_energie ];
        if ( $ligne_taxe )    $lignes_calculees[] = [ 'type' => 'TAXE', 'data' => $ligne_taxe ];
        // N'ajouter la ligne enfants que si > 0 personnes ou tarif > 0
        if ( $ligne_taxe_enfants && ( $ligne_taxe_enfants['prix_total'] > 0 || (int) ( $sejour['nb_enfants'] ?? 0 ) > 0 ) ) {
            $lignes_calculees[] = [ 'type' => 'TAXE', 'data' => $ligne_taxe_enfants ];
        }
        $this->enregistrer_lignes( $sejour_id, $lignes_calculees );

        // Montant suppléments (lignes déjà en base)
        $all_lignes       = $this->ligne_repo->find_by_sejour( $sejour_id );
        $montant_suppl    = 0.0;
        foreach ( $all_lignes as $l ) {
            if ( in_array( $l['type_ligne'], [ 'SUPPLEMENT', 'LIBRE' ], true ) ) {
                $montant_suppl += (float) $l['prix_total'];
            }
        }

        return $this->emettre( $sejour, $config, $existing, [
            'montant_hebergement'  => round( array_sum( array_column( $lignes_heberg, 'prix_total' ) ), 2 ),
            'montant_energie'      => $ligne_energie['prix_total'] ?? 0.0,
            'montant_taxe'         => $ligne_taxe['prix_total'] ?? 0.0,
            'montant_taxe_enfants' => $ligne_taxe_enfants['prix_total'] ?? 0.0,
            'montant_supplements'  => $montant_suppl,
        ], $ecrits, proforma: true );
    }

    /**
     * Transforme la proforma en facture définitive réglée, aux montants identiques.
     * Le solde est enregistré comme paiement ; la photo est exigée pour un chèque.
     *
     * @param array $data   { mode: CHEQUE|ESPECES|VIREMENT, reference?: string }
     * @param array $photos [ ['content' => string, 'mime' => string] ]
     */
    public function regler( int $sejour_id, array $data, array $photos = [], bool $envoyer_email = true ): array {
        Crypto::exiger_cle();
        $mode = (string) ( $data['mode'] ?? '' );
        if ( ! in_array( $mode, [ 'CHEQUE', 'ESPECES', 'VIREMENT' ], true ) ) {
            throw new InvalidInputException( 'Mode de paiement attendu : CHEQUE, ESPECES ou VIREMENT.' );
        }
        $sejour = $this->sejour_service->get_detail( $sejour_id );

        [ $facture, $pdf_content, $pdf_proforma ] = $this->tout_ou_rien(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour, $mode, $data, $photos ) {
                return $this->convertir( $sejour, $mode, (string) ( $data['reference'] ?? '' ), $photos, $ecrits );
            }
        );
        // Après validation seulement : un fichier supprimé ne se restaure pas.
        if ( $pdf_proforma ) $this->file_service->supprimer( $pdf_proforma );

        return $this->envoyer( $facture, $pdf_content, $envoyer_email );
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

    private function convertir( array $sejour, string $mode, string $reference, array $photos, array &$ecrits ): array {
        $sejour_id = (int) $sejour['id'];
        // Le numéro d'abord : il verrouille la séquence, deux validations simultanées se suivent.
        $numero   = $this->facture_repo->next_numero_dans_transaction();
        $proforma = $this->facture_repo->find_active_by_sejour( $sejour_id );
        if ( ! $proforma || $proforma['statut'] !== 'PROFORMA' ) {
            throw new ConflictException( 'Aucune proforma à régler pour ce séjour.' );
        }
        $this->encaisser_solde( $sejour_id, (float) $proforma['montant_total'], $mode, $reference, $photos, $ecrits );

        $config = $this->config_repo->get_all();
        $facture = array_diff_key( $proforma, array_flip( [ 'id', 'created_at', 'updated_at', 'pdf_path' ] ) );
        $facture = [
            'numero'        => $numero,
            'statut'        => 'PAYEE',
            'date_emission' => current_time( 'Y-m-d' ),
            'date_echeance' => $this->echeance( $config ),
        ] + $facture;
        $facture['id'] = $this->facture_repo->create( $facture );
        Transaction::verifier( $facture['id'] ?: false );

        $pdf_content         = $this->pdf( $facture, $sejour );
        $facture['pdf_path'] = $this->file_service->save_pdf( $pdf_content, $numero );
        $ecrits[]            = $facture['pdf_path'];
        $this->facture_repo->update( (int) $facture['id'], [ 'pdf_path' => $facture['pdf_path'] ] );
        $this->facture_repo->supprimer_proforma( (int) $proforma['id'] );

        return [ $facture, $pdf_content, (string) ( $proforma['pdf_path'] ?? '' ) ];
    }

    private function encaisser_solde( int $sejour_id, float $total, string $mode, string $reference, array $photos, array &$ecrits ): void {
        $solde = round( $total - array_sum( array_column( $this->paiement_repo->find_by_sejour( $sejour_id ), 'montant' ) ), 2 );
        // Déjà couverte par des paiements repris d'une ancienne facture : rien à encaisser.
        if ( $solde <= 0 ) return;
        if ( $mode === 'CHEQUE' && ! $photos ) {
            throw new InvalidInputException( 'La photo du chèque est obligatoire.' );
        }

        $id = $this->paiement_repo->create( [
            'sejour_id'     => $sejour_id,
            'montant'       => $solde,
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

    /**
     * Annule une réservation confirmée : sans frais, ou avec sa facture (acompte seul, ou base
     * forfaitaire avec ou sans énergie). Ni suppléments ni taxe de séjour.
     * Permet aussi de refaire la facture d'un séjour annulé, après réouverture.
     */
    public function annuler( int $sejour_id, string $facturation, bool $avec_energie, bool $envoyer_email ): array {
        if ( ! in_array( $facturation, [ 'SANS_FRAIS', 'ACOMPTE', 'BASE' ], true ) ) {
            throw new InvalidInputException( 'Facturation attendue : SANS_FRAIS, ACOMPTE ou BASE.' );
        }
        // Sinon le séjour passerait à ANNULE sans facture.
        Crypto::exiger_cle();
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        if ( SejourService::jamais_confirme( $sejour ) ) {
            throw new InvalidInputException( "Réservation jamais confirmée : rien n'est à facturer." );
        }
        $config = $this->config_repo->get_all();

        [ $resultat, $pdf_content, $pdf_proforma ] = $this->tout_ou_rien(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour, $config, $facturation, $avec_energie ) {
                return $this->etablir_annulation( $sejour, $config, $facturation, $avec_energie, $ecrits );
            }
        );
        if ( $pdf_proforma ) $this->file_service->supprimer( $pdf_proforma );

        return $pdf_content === null ? $resultat : $this->envoyer( $resultat, $pdf_content, $envoyer_email );
    }

    /** @return array [ facture ou message, PDF à envoyer ou null, PDF de proforma à supprimer ou null ] */
    private function etablir_annulation( array $sejour, array $config, string $facturation, bool $avec_energie, array &$ecrits ): array {
        $sejour_id = (int) $sejour['id'];
        $existing  = $this->facture_modifiable( $sejour_id );

        if ( $facturation === 'SANS_FRAIS' ) {
            // Aucune facture : un brouillon resté d'un essai précédent n'a plus lieu d'être.
            if ( $existing ) $this->facture_repo->update( (int) $existing['id'], [ 'statut' => 'INVALIDE' ] );
            $this->enregistrer_lignes( $sejour_id, [] );
            $this->sejour_service->marquer_annule( $sejour_id );
            return [ [ 'message' => 'Réservation annulée sans frais.' ], null, null ];
        }
        if ( $facturation === 'BASE' && FactureCalculService::est_a_la_journee( $sejour ) ) {
            throw new InvalidInputException( "Journée sans nuitée : seul l'acompte est facturable." );
        }
        // La facture d'annulation ne reprend pas le numéro d'une proforma : celle-ci est annulée.
        $proforma = null;
        if ( $existing && $existing['statut'] === 'PROFORMA' ) {
            $this->facture_repo->update( (int) $existing['id'], [ 'statut' => 'INVALIDE' ] );
            $proforma = $existing;
            $existing = null;
        }
        $sejour['min_personnes_total'] = FactureCalculService::min_personnes( $sejour, $config );
        if ( FactureCalculService::est_a_la_journee( $sejour ) ) {
            $sejour['montant_chauffage'] = FactureCalculService::montant_chauffage( $this->ligne_repo->find_by_sejour( $sejour_id ) );
        }
        if ( $facturation === 'ACOMPTE' ) {
            $montant = FactureCalculService::montant_acompte( $sejour );
            $libelle = 'Annulation – acompte de réservation';
        } else {
            $montant = FactureCalculService::montant_forfait( $sejour );
            $libelle = 'Annulation – forfait hébergement';
        }
        $lignes  = [ [ 'type' => 'HEBERGEMENT', 'data' => [ 'libelle' => $libelle, 'quantite' => 1, 'prix_unitaire' => $montant, 'prix_total' => $montant ] ] ];
        $energie = 0.0;
        if ( $facturation === 'BASE' && $avec_energie ) {
            $ligne    = $this->calcul_service->calculer_energie(
                (int) $sejour['nb_nuits'],
                (int) ( $config['energie_nb_nuits'] ?? 2 ),
                (float) ( $config['energie_prix_nuit'] ?? 80 )
            );
            $energie  = $ligne['prix_total'];
            $lignes[] = [ 'type' => 'ENERGIE', 'data' => $ligne ];
        }
        $this->enregistrer_lignes( $sejour_id, $lignes );
        $this->sejour_service->marquer_annule( $sejour_id );

        [ $facture, $pdf_content ] = $this->emettre( [ 'statut' => 'ANNULE' ] + $sejour, $config, $existing, [
            'montant_hebergement'  => $montant,
            'montant_energie'      => $energie,
            'montant_taxe'         => 0.0,
            'montant_taxe_enfants' => 0.0,
            'montant_supplements'  => 0.0,
        ], $ecrits );

        if ( $proforma ) $this->facture_repo->supprimer_proforma( (int) $proforma['id'] );
        return [ $facture, $pdf_content, $proforma['pdf_path'] ?? null ];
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

    /** La facture en cours d'un séjour, refusée si elle est déjà émise ou payée. */
    private function facture_modifiable( int $sejour_id ): ?array {
        $existing = $this->facture_repo->find_by_sejour( $sejour_id );
        if ( $existing && in_array( $existing['statut'], [ 'EMISE', 'PAYEE' ], true ) ) {
            throw new ImmuabiliteFactureException( $existing['numero'] );
        }
        return $existing;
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

    /** Les lignes portées par la facture : une annulation ne facture pas les suppléments. */
    private function lignes_facturees( array $sejour, int $sejour_id ): array {
        $lignes = $this->ligne_repo->find_by_sejour( $sejour_id );
        if ( ( $sejour['statut'] ?? '' ) !== 'ANNULE' ) return $lignes;
        return array_values( array_filter( $lignes, fn( $l ) => in_array( $l['type_ligne'], [ 'HEBERGEMENT', 'ENERGIE' ], true ) ) );
    }

    /** Crée la facture et son PDF, en déduisant les paiements déjà encaissés sur le séjour. */
    private function emettre( array $sejour, array $config, ?array $existing, array $montants, array &$ecrits, bool $proforma = false ): array {
        $sejour_id     = (int) $sejour['id'];
        $montant_total = array_sum( $montants );

        // Snapshots locataire + config
        $locataire = $sejour['locataire_id'] ? $this->locataire_repo->find_by_id( (int) $sejour['locataire_id'] ) : [];

        $date_emission = current_time( 'Y-m-d' );
        $date_echeance = $this->echeance( $config );

        $facture_data = [
            'sejour_id'                    => $sejour_id,
            'statut'                       => 'BROUILLON',  // Passera à EMISE après succès du PDF
            'locataire_nom_snapshot'       => $locataire['nom']      ?? '',
            'locataire_email_snapshot'     => $locataire['email']    ?? '',
            'locataire_adresse_snapshot'   => $locataire['adresse']  ?? '',
            'iban_snapshot'                => $config['iban']                ?? '',
            'adresse_facturation_snapshot' => $config['adresse_facturation'] ?? '',
            'nom_association_snapshot'     => $config['nom_association']     ?? 'UCJG Salm',
            'siret_snapshot'               => $config['siret']               ?? '',
            'telephone_snapshot'           => $config['telephone_facturation'] ?? '',
            'date_echeance'                => $date_echeance,
            'montant_total'                => $montant_total,
            'date_emission'                => $date_emission,
        ] + $montants;

        // Créer la facture, ou reprendre un brouillon de même nature (proforma ou facture)
        $reprise = $existing && str_starts_with( (string) $existing['numero'], 'PF-' ) === $proforma;
        $facture_data['numero'] = $reprise ? $existing['numero'] : ( $proforma
            ? sprintf( 'PF-%d-%d-%d', (int) current_time( 'Y' ), $sejour_id, $this->facture_repo->count_by_sejour( $sejour_id ) + 1 )
            : $this->facture_repo->next_numero_dans_transaction() );
        // Un brouillon de l'autre nature est écarté, pas écrasé : son numéro reste tracé.
        if ( $existing && ! $reprise ) $this->facture_repo->update( (int) $existing['id'], [ 'statut' => 'INVALIDE' ] );
        if ( $reprise ) {
            $this->facture_repo->update( (int) $existing['id'], $facture_data );
        } else {
            Transaction::verifier( $this->facture_repo->create( $facture_data ) ?: false );
        }

        $facture     = $this->facture_repo->find_by_sejour( $sejour_id );
        $pdf_content = $this->pdf( [ 'statut' => $proforma ? 'PROFORMA' : 'BROUILLON' ] + $facture, $sejour );
        $pdf_path    = $this->file_service->save_pdf( $pdf_content, $facture['numero'] );
        // Un brouillon repris avait déjà son fichier : ne pas le supprimer en cas d'échec.
        if ( ! $reprise ) $ecrits[] = $pdf_path;
        // Une facture est PAYEE si les paiements déjà encaissés la couvrent ; une proforma attend son règlement.
        $paiements = $this->paiement_repo->find_by_sejour( $sejour_id );
        $encaisse  = array_sum( array_column( $paiements, 'montant' ) );
        $statut    = match ( true ) {
            $proforma => 'PROFORMA',
            $paiements && round( $encaisse, 2 ) >= round( $montant_total, 2 ) => 'PAYEE',
            default   => 'EMISE',
        };
        $this->facture_repo->update( (int) $facture['id'], [ 'pdf_path' => $pdf_path, 'statut' => $statut ] );
        $facture['pdf_path'] = $pdf_path;
        $facture['statut']   = $statut;

        return [ $facture, $pdf_content ];
    }

    private function echeance( array $config ): string {
        $delai = (int) ( $config['delai_reglement_jours'] ?? 7 );
        return date( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " +{$delai} days" ) );
    }

    /** PDF d'une facture à partir du séjour, de ses lignes et des paiements encaissés. */
    private function pdf( array $facture, array $sejour ): string {
        $sejour_id = (int) $sejour['id'];
        $locataire = $sejour['locataire_id'] ? $this->locataire_repo->find_by_id( (int) $sejour['locataire_id'] ) : [];

        return $this->pdf_service->generer(
            $facture,
            $sejour,
            $locataire ?? [],
            $this->lignes_facturees( $sejour, $sejour_id ),
            $this->paiement_repo->find_by_sejour( $sejour_id )
        );
    }

    /** Envoie la facture si demandé ; `email_envoye` dit si l'envoi a abouti. */
    private function envoyer( array $facture, string $pdf_content, bool $envoyer_email ): array {
        $facture['email_envoye'] = $envoyer_email
            && ! empty( $facture['locataire_email_snapshot'] )
            && $this->email_service->envoyer_facture( $facture, $pdf_content, $facture['numero'] );
        return $facture;
    }

    /**
     * Lignes d'un séjour : celles de la facture émise, sinon un aperçu recalculé sur la saisie actuelle.
     */
    public function lignes( int $sejour_id ): array {
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        if ( $facture && StatutFacture::verrouille( $facture['statut'] ) ) {
            return $this->lignes_facturees( $this->sejour_service->get_detail( $sejour_id ), $sejour_id );
        }
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        if ( ( $sejour['statut'] ?? '' ) === 'ANNULE' ) return [];
        $calculees = $this->calculer_lignes( $sejour, $this->config_repo->get_all() );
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
        return array_merge( $apercu, array_values( $saisies ) );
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

    /** Renvoie la facture par email en réutilisant le PDF existant. */
    public function renvoyer( int $sejour_id ): void {
        $facture = $this->facture_repo->find_by_sejour( $sejour_id );
        if ( ! $facture ) throw new NotFoundException( "Aucune facture pour le séjour #$sejour_id." );
        if ( empty( $facture['locataire_email_snapshot'] ) ) throw new InvalidInputException( 'Aucun email locataire pour ce séjour.' );

        // Lire le PDF existant depuis le disque
        $pdf_content = $facture['pdf_path'] ? $this->file_service->lire( $facture['pdf_path'] ) : '';

        // Si le PDF a disparu, le regénérer
        if ( ! $pdf_content ) {
            $sejour    = $this->sejour_service->get_detail( $sejour_id );
            $locataire = $sejour['locataire_id'] ? $this->locataire_repo->find_by_id( (int) $sejour['locataire_id'] ) : [];
            $lignes    = $this->lignes_facturees( $sejour, $sejour_id );
            $paiements = $this->paiement_repo->find_by_sejour( $sejour_id );
            $pdf_content = $this->pdf_service->generer( $facture, $sejour, $locataire ?? [], $lignes, $paiements );
        }

        $this->email_service->envoyer_facture( $facture, $pdf_content, $facture['numero'] );
    }

    /**
     * Regénère uniquement le PDF d'une facture EMISE ou PAYEE sans recalculer les données.
     * Réservé au trésorier (ex: mise à jour du template).
     */
    public function regenerer( int $sejour_id ): array {
        $facture = $this->facture_repo->find_by_sejour( $sejour_id );
        if ( ! $facture ) throw new NotFoundException( "Aucune facture pour le séjour #$sejour_id." );

        $sejour    = $this->sejour_service->get_detail( $sejour_id );
        $locataire = $sejour['locataire_id'] ? $this->locataire_repo->find_by_id( (int) $sejour['locataire_id'] ) : [];
        $lignes    = $this->lignes_facturees( $sejour, $sejour_id );
        $paiements = $this->paiement_repo->find_by_sejour( $sejour_id );

        $pdf_content = $this->pdf_service->generer( $facture, $sejour, $locataire ?? [], $lignes, $paiements );
        $pdf_path    = $this->file_service->save_pdf( $pdf_content, $facture['numero'] );
        $this->facture_repo->update( (int) $facture['id'], [ 'pdf_path' => $pdf_path ] );
        $facture['pdf_path'] = $pdf_path;

        if ( $facture['pdf_path'] ) {
            $facture['pdf_url'] = $this->file_service->url_temporaire( $facture['pdf_path'] );
        }
        return $facture;
    }

    /**
     * Invalide la facture active d'un séjour (PROFORMA, EMISE ou PAYEE → INVALIDE).
     * Une nouvelle facture pourra être générée ensuite avec un nouveau numéro.
     */
    public function invalider( int $sejour_id, bool $proforma_seule = false ): array {
        // Sous le même verrou que le règlement : on n'annule pas une proforma en train d'être réglée.
        return $this->tout_ou_rien( $sejour_id, fn() => $this->ecarter_facture( $sejour_id, $proforma_seule ) );
    }

    private function ecarter_facture( int $sejour_id, bool $proforma_seule ): array {
        $facture = $this->facture_repo->find_active_by_sejour( $sejour_id );
        if ( ! $facture ) {
            throw new NotFoundException( "Aucune facture active pour le séjour #$sejour_id." );
        }
        if ( $facture['statut'] === 'BROUILLON' ) {
            throw new InvalidInputException( "Impossible d'invalider un brouillon — supprimez-le ou regénérez la facture." );
        }
        if ( $proforma_seule && $facture['statut'] !== 'PROFORMA' ) {
            throw new ImmuabiliteFactureException( $facture['numero'] );
        }
        $this->facture_repo->update( (int) $facture['id'], [ 'statut' => 'INVALIDE' ] );
        return [ 'message' => 'Facture invalidée.', 'ancien_numero' => $facture['numero'] ];
    }

    public function get_by_sejour( int $sejour_id ): array {
        $facture = $this->facture_repo->find_by_sejour( $sejour_id );
        if ( ! $facture ) throw new NotFoundException( "Aucune facture pour le séjour #$sejour_id." );
        $facture['lignes']    = $this->lignes_facturees( $this->sejour_service->get_detail( $sejour_id ), $sejour_id );
        $facture['proforma_ancienne'] = $facture['statut'] === 'PROFORMA'
            && $this->facture_repo->proforma_plus_ancienne_que( $sejour_id, 4 );
        // Le chemin interne des photos ne sort pas de l'API.
        $facture['paiements'] = array_map(
            fn( $paiement ) => array_diff_key( $paiement, [ 'photo_cheque_path' => null ] ),
            $this->paiement_repo->find_by_sejour( $sejour_id )
        );
        if ( $facture['pdf_path'] ) {
            $facture['pdf_url'] = $this->file_service->url_temporaire( $facture['pdf_path'] );
        }
        return $facture;
    }
}
