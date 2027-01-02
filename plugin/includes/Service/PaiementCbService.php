<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\PaiementCbRepository;
use Locagest\Repository\PaiementRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\LocagestException;
use Locagest\Utils\Transaction;

/**
 * Paiement par carte : une demande porte le lien envoyé au locataire, chaque clic peut créer un
 * checkout HelloAsso, et seul HelloAsso confirme un paiement. Les montants sont en centimes.
 */
class PaiementCbService {

    /** L'adresse HelloAsso vit 15 minutes : au-delà de 14, on en redemande une. */
    private const SECONDES_REUTILISATION = 840;

    /** Au-delà, la page publique ne revérifie plus un checkout non payé. */
    private const SECONDES_VERIFICATION = 604800;

    public function __construct(
        private readonly PaiementCbRepository  $repo,
        private readonly PaiementRepository    $paiement_repo,
        private readonly FactureService        $factures,
        private readonly SejourService         $sejours,
        private readonly BonReservationService $bons,
        private readonly HelloAssoClient       $client,
        private readonly LienPaiement          $liens,
        private readonly EmailService          $emails,
    ) {}

    /**
     * Crée le lien de paiement, ou rend celui qui attend déjà pour le même montant.
     *
     * @return array { jeton, objet, montant, url, qr }
     */
    public function demander( int $sejour_id, string $objet, mixed $montant, int $auteur_id ): array {
        if ( ! $this->client->est_configure() ) throw new ConflictException( "Le paiement par carte n'est pas configuré." );
        if ( ! in_array( $objet, [ 'ACOMPTE', 'SOLDE' ], true ) ) throw new InvalidInputException( 'Objet attendu : ACOMPTE ou SOLDE.' );
        $montant = str_replace( ',', '.', (string) $montant );
        if ( ! is_numeric( $montant ) || round( (float) $montant, 2 ) <= 0 ) {
            throw new InvalidInputException( 'Le montant doit être supérieur à 0.' );
        }
        $centimes = (int) round( (float) $montant * 100 );
        $sejour   = $this->sejours->find_or_fail( $sejour_id );

        $reste = $this->reste_du( $sejour, $objet );
        if ( $reste <= 0 ) throw new ConflictException( 'Il ne reste rien à payer par carte.' );
        if ( $centimes > $reste ) throw new InvalidInputException( 'Le montant dépasse ce qui reste à payer.' );

        foreach ( $this->repo->demandes( $sejour_id ) as $d ) {
            if ( $d['objet'] === $objet && (int) $d['montant_centimes'] === $centimes && $this->paye_par( $d ) === 0 ) {
                return $this->resume( $d );
            }
        }
        $demande = [
            'sejour_id'        => $sejour_id,
            'objet'            => $objet,
            'montant_centimes' => $centimes,
            'jeton'            => bin2hex( random_bytes( 32 ) ),
            'auteur_id'        => $auteur_id,
        ];
        $this->repo->creer_demande( $demande );
        return $this->resume( $demande );
    }

    /** Comme sur les autres écrans, un gardien ne voit ni une demande non confirmée ni un séjour annulé. */
    public function exiger_visible_au_gardien( int $sejour_id ): void {
        $sejour = $this->sejours->find_or_fail( $sejour_id );
        if ( SejourService::jamais_confirme( $sejour ) || $sejour['statut'] === 'ANNULE' ) {
            throw new ForbiddenException( "Ce séjour n'est pas accessible." );
        }
    }

    /** @return array { disponible, reste_acompte, reste_solde } en euros */
    public function etat( int $sejour_id ): array {
        $sejour = $this->sejours->find_or_fail( $sejour_id );
        return [
            'disponible'    => $this->client->est_configure(),
            'reste_acompte' => $this->reste_du( $sejour, 'ACOMPTE' ) / 100,
            'reste_solde'   => $this->reste_du( $sejour, 'SOLDE' ) / 100,
        ];
    }

    /** Envoie le lien au locataire. */
    public function envoyer( int $sejour_id, string $objet, mixed $montant, int $auteur_id ): void {
        $sejour = $this->sejours->get_detail( $sejour_id );
        $email  = (string) ( $sejour['locataire_email_snapshot'] ?? '' );
        if ( ! is_email( $email ) ) throw new ConflictException( "Le locataire n'a pas d'adresse e-mail : montrez-lui le QR code." );

        $demande = $this->demander( $sejour_id, $objet, $montant, $auteur_id );
        if ( ! $this->emails->envoyer_lien_paiement( $email, $this->libelle( $objet, $sejour ), $demande['montant'], $demande['url'] ) ) {
            throw new LocagestException( "L'e-mail n'a pas pu être envoyé.", 502 );
        }
    }

    /**
     * Établit la facture d'acompte si la somme demandée est déjà reçue par carte : le resp.
     * location peut avoir abaissé le montant après les paiements.
     */
    public function completer_acompte( int $sejour_id ): void {
        $recu = $this->acompte_recu( $sejour_id );
        // Seulement pour un acompte versé par carte : la saisie manuelle établit déjà sa facture.
        if ( ! in_array( 'CB', array_column( $this->acomptes( $sejour_id ), 'mode' ), true ) ) return;
        $sejour = $this->sejours->find_or_fail( $sejour_id );
        if ( $sejour['statut'] === 'ANNULE' || $recu < $this->acompte_demande( $sejour_id ) ) return;

        $facture = $this->factures->enregistrer_paiement( $sejour_id, function ( array &$ecrits ) use ( $sejour_id ) {
            if ( $this->factures->est_facture( $sejour_id ) || $this->factures->acompte_en_vigueur( $sejour_id ) ) return null;
            return $this->factures->etablir_acompte( $sejour_id, $this->acompte_recu( $sejour_id ) / 100, $ecrits );
        } );
        if ( $facture ) $this->factures->envoyer_document( $facture[0], $facture[1], true );
    }

    /**
     * Ce que montre la page publique : l'objet, le montant et l'état, rien d'autre.
     *
     * @return ?array { libelle, montant, etat: A_PAYER|REGLE|INDISPONIBLE|SANS_OBJET }, null si le lien est inconnu
     */
    public function consulter( string $jeton, bool $verifier = false ): ?array {
        $demande = $this->repo->demande_par_jeton( $jeton );
        if ( ! $demande ) return null;
        if ( $verifier ) $this->verifier( (int) $demande['sejour_id'], recents: true );

        $sejour  = $this->sejours->find_or_fail( (int) $demande['sejour_id'] );
        $montant = $this->montant_a_payer( $demande, $sejour );
        $etat    = match ( true ) {
            $montant > 0 && $this->factures->correction_ouverte( (int) $sejour['id'] ) => 'INDISPONIBLE',
            $montant > 0                                                             => 'A_PAYER',
            $this->est_regle( $demande, $sejour )                                    => 'REGLE',
            default                                                                  => 'SANS_OBJET',
        };
        return [
            'libelle' => $this->libelle( $demande['objet'], $sejour ),
            'montant' => ( $montant > 0 ? $montant : ( (int) $demande['montant_centimes'] ?: $this->paye_par( $demande ) ) ) / 100,
            'etat'    => $etat,
        ];
    }

    /** @return ?string l'adresse HelloAsso où payer, null s'il n'y a rien à payer maintenant */
    public function payer( string $jeton, string $adresse_page ): ?string {
        $page = $this->consulter( $jeton, verifier: true );
        if ( ! $page || $page['etat'] !== 'A_PAYER' ) return null;

        $demande  = $this->repo->demande_par_jeton( $jeton );
        $centimes = (int) round( $page['montant'] * 100 );
        foreach ( $this->repo->checkouts( (int) $demande['sejour_id'] ) as $c ) {
            if ( (int) $c['demande_id'] === (int) $demande['id'] && $c['etat'] === 'EN_ATTENTE'
                && (int) $c['montant_centimes'] === $centimes && $this->age( $c ) < self::SECONDES_REUTILISATION ) {
                return $c['redirect_url'];
            }
        }

        $checkout = $this->client->creer_checkout( [
            'totalAmount'      => $centimes,
            'initialAmount'    => $centimes,
            'itemName'         => $this->reference( $demande, $page['libelle'] ),
            'backUrl'          => $adresse_page,
            'errorUrl'         => add_query_arg( 'retour', '1', $adresse_page ),
            'returnUrl'        => add_query_arg( 'retour', '1', $adresse_page ),
            'containsDonation' => false,
            // Renvoyé par HelloAsso dans ses notifications.
            'metadata'         => [ 'jeton' => $jeton ],
        ] );
        $this->repo->creer_checkout( [
            'demande_id'       => (int) $demande['id'],
            'checkout_id'      => (int) $checkout['id'],
            'montant_centimes' => $centimes,
            'redirect_url'     => $checkout['redirectUrl'],
            'etat'             => 'EN_ATTENTE',
            'created_at'       => gmdate( 'Y-m-d H:i:s' ),
        ] );
        return $checkout['redirectUrl'];
    }

    /** Une notification HelloAsso n'est qu'un signal : le paiement est revérifié par l'API. */
    public function notifier( string $jeton ): void {
        $demande = $this->repo->demande_par_jeton( $jeton );
        if ( $demande ) $this->verifier( (int) $demande['sejour_id'] );
    }

    /**
     * Enregistre les paiements que HelloAsso déclare autorisés. Un checkout en erreur n'empêche pas
     * de traiter les suivants ; l'erreur est remontée ensuite.
     *
     * @param bool $recents se limiter aux checkouts récents (page publique)
     * @return int le nombre de paiements enregistrés
     */
    public function verifier( int $sejour_id, bool $recents = false ): int {
        $nouveaux = 0;
        $erreur   = null;
        foreach ( $this->repo->checkouts( $sejour_id ) as $checkout ) {
            if ( $checkout['etat'] !== 'EN_ATTENTE' || ( $recents && $this->age( $checkout ) > self::SECONDES_VERIFICATION ) ) continue;

            try {
                $commande = $this->client->lire_checkout( (int) $checkout['checkout_id'] )['order'] ?? [];
            } catch ( LocagestException $e ) {
                $erreur = $e;
                continue;
            }
            foreach ( $commande['payments'] ?? [] as $paiement ) {
                if ( ( $paiement['state'] ?? '' ) !== 'Authorized' ) continue;
                // Le montant d'un paiement exclut la contribution volontaire à HelloAsso.
                if ( $this->enregistrer( $sejour_id, $checkout, (int) $paiement['amount'], (string) $paiement['id'] ) ) $nouveaux++;
                break;
            }
        }
        if ( $erreur ) throw $erreur;
        $this->completer_acompte( $sejour_id );
        return $nouveaux;
    }

    /** Rien à payer ne veut pas dire payé : séjour annulé, acompte dépassé par la facture… */
    private function est_regle( array $demande, array $sejour ): bool {
        if ( $this->paye_par( $demande ) > 0 ) return true;
        if ( $sejour['statut'] === 'ANNULE' ) return false;

        $id = (int) $sejour['id'];
        return $demande['objet'] === 'ACOMPTE' ? (bool) $this->factures->acompte_en_vigueur( $id ) : $this->factures->est_reglee( $id );
    }

    /** L'argent est arrivé : le paiement est enregistré même pendant une correction ou après une annulation. */
    private function enregistrer( int $sejour_id, array $checkout, int $centimes, string $reference ): bool {
        $sejour  = $this->sejours->find_or_fail( $sejour_id );
        $demande = $checkout['objet'] === 'ACOMPTE' ? $this->acompte_demande( $sejour_id ) : 0;

        $alerte = null;

        [ $nouveau, $facture ] = $this->factures->enregistrer_paiement(
            $sejour_id,
            function ( array &$ecrits ) use ( $sejour, $sejour_id, $checkout, $centimes, $reference, $demande, &$alerte ) {
                if ( ! $this->repo->marquer_paye( (int) $checkout['id'], $centimes, $reference ) ) return [ false, null ];

                // Lu sous verrou, avant d'écrire le paiement.
                $alerte = $this->motif_alerte( $this->sejours->find_or_fail( $sejour_id ), $checkout['objet'], $centimes );

                $acompte = $checkout['objet'] === 'ACOMPTE'
                    && ! $this->factures->est_facture( $sejour_id )
                    && ! $this->factures->acompte_en_vigueur( $sejour_id );
                Transaction::verifier( $this->paiement_repo->create( [
                    'sejour_id'     => $sejour_id,
                    'type'          => $acompte ? 'ACOMPTE' : 'REGLEMENT',
                    'montant'       => $centimes / 100,
                    'mode'          => 'CB',
                    'reference'     => $reference,
                    'date_paiement' => current_time( 'Y-m-d' ),
                    'notes'         => '',
                ] ) ?: false );

                // La facture d'acompte attend que la somme demandée soit atteinte.
                if ( ! $acompte || $sejour['statut'] === 'ANNULE' ) return [ true, null ];
                $recu = $this->acompte_recu( $sejour_id );
                if ( $recu < $demande ) return [ true, null ];
                return [ true, $this->factures->etablir_acompte( $sejour_id, $recu / 100, $ecrits ) ];
            }
        );
        // Seulement une fois l'enregistrement validé.
        if ( $facture ) $this->factures->envoyer_document( $facture[0], $facture[1], true );
        if ( $nouveau ) {
            error_log( sprintf( '[LocaGest][AUDIT] action=paiement_cb.confirme sejour=%d paiement=%s centimes=%d', $sejour_id, wp_json_encode( $reference ), $centimes ) );
        }
        if ( $nouveau && $alerte ) $this->emails->alerter_tresorier( $this->libelle( $checkout['objet'], $sejour ), $centimes / 100, $alerte );
        return $nouveau;
    }

    /** Paiement à signaler au trésorier : il est enregistré, mais demande un contrôle. */
    private function motif_alerte( array $sejour, string $objet, int $centimes ): ?string {
        if ( $sejour['statut'] === 'ANNULE' ) return 'sur un séjour annulé';
        if ( $this->factures->correction_ouverte( (int) $sejour['id'] ) ) return 'pendant la correction de sa facture';
        return $centimes > $this->reste_du( $sejour, $objet ) ? 'supérieur au reste à payer' : null;
    }

    /** Ce que ce lien doit encore faire payer : son montant, dans la limite du reste dû. */
    private function montant_a_payer( array $demande, array $sejour ): int {
        if ( (int) $demande['montant_centimes'] === LienPaiement::RESTE_DU ) return $this->reste_du( $sejour, $demande['objet'] );

        return max( 0, min(
            (int) $demande['montant_centimes'] - $this->paye_par( $demande ),
            $this->reste_du( $sejour, $demande['objet'] )
        ) );
    }

    private function reste_du( array $sejour, string $objet ): int {
        $id = (int) $sejour['id'];
        if ( $objet === 'SOLDE' ) return max( 0, (int) round( $this->factures->reste_du( $id ) * 100 ) );

        if ( $sejour['statut'] === 'ANNULE' || $this->factures->est_facture( $id ) || $this->factures->acompte_en_vigueur( $id ) ) return 0;
        return max( 0, $this->acompte_demande( $id ) - $this->acompte_recu( $id ) );
    }

    private function acompte_demande( int $sejour_id ): int {
        return (int) round( (float) $this->bons->lister( $sejour_id )['acompte'] * 100 );
    }

    private function acompte_recu( int $sejour_id ): int {
        return (int) round( array_sum( array_column( $this->acomptes( $sejour_id ), 'montant' ) ) * 100 );
    }

    private function acomptes( int $sejour_id ): array {
        return array_filter( $this->paiement_repo->find_by_sejour( $sejour_id ), fn( $p ) => ( $p['type'] ?? '' ) === 'ACOMPTE' );
    }

    private function paye_par( array $demande ): int {
        $payes = array_filter(
            $this->repo->checkouts( (int) $demande['sejour_id'] ),
            fn( $c ) => (int) $c['demande_id'] === (int) ( $demande['id'] ?? 0 ) && $c['etat'] === 'PAYE'
        );
        return (int) array_sum( array_column( $payes, 'montant_centimes' ) );
    }

    private function age( array $checkout ): int {
        return time() - (int) strtotime( $checkout['created_at'] . ' UTC' );
    }

    private function libelle( string $objet, array $sejour ): string {
        return sprintf(
            '%s - séjour du %s au %s',
            $objet === 'ACOMPTE' ? 'Acompte' : 'Solde',
            date( 'd/m/Y', strtotime( $sejour['date_debut'] ) ),
            date( 'd/m/Y', strtotime( $sejour['date_fin'] ) )
        );
    }

    /** Ce que HelloAsso affiche. Un acompte se paie avant que sa facture existe : pas de numéro. */
    private function reference( array $demande, string $libelle ): string {
        $numero = $demande['objet'] === 'SOLDE' ? $this->factures->numero_facture( (int) $demande['sejour_id'] ) : null;
        return $numero ? $numero . ' - ' . $libelle : $libelle;
    }

    private function resume( array $demande ): array {
        return [ 'jeton' => $demande['jeton'], 'objet' => $demande['objet'], 'montant' => (int) $demande['montant_centimes'] / 100 ]
            + $this->liens->pour( $demande['jeton'] );
    }
}
