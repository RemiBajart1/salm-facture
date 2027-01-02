<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\GardeRepository;
use Locagest\Repository\ReservationGardeRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;

/** Planning des gardes : prise de garde, désistement, rappels et droits de saisie. */
class GardeService {

    public const ROLE = 'locagest_gardien';
    /** Délai avant l'arrivée où une garde incomplète ou un désistement deviennent urgents. */
    private const JOURS_ALERTE = 14;

    public function __construct(
        private readonly GardeRepository      $repo,
        private readonly SejourRepository     $sejour_repo,
        private readonly ConfigSiteRepository $config_repo,
        private readonly EmailService         $email_service,
        private readonly ReservationGardeRepository $reservation_repo,
    ) {}

    /**
     * Le gardien prend le séjour, sans validation ; le resp. location est prévenu.
     *
     * @param array{arrivee:string,depart:string}|null $presence absente : tout le séjour
     */
    public function prendre( int $sejour_id, int $user_id, ?array $presence = null ): void {
        $sejour = $this->sejour_confirme( $sejour_id );
        if ( $this->est_de_garde( $sejour_id, $user_id ) ) {
            throw new ConflictException( 'Vous êtes déjà de garde pour ce séjour.' );
        }
        if ( ! $this->prenable( $sejour ) ) {
            throw new ConflictException( 'Ce séjour est terminé.' );
        }
        if ( $presence && ! Presence::touche( $presence, $sejour ) ) {
            throw new InvalidInputException( "Vos horaires doivent inclure le jour d'arrivée ou de départ du groupe." );
        }
        $this->repo->ajouter( $sejour_id, $user_id, $presence );
        $this->ecrire_au_responsable(
            'Nouvelle garde',
            sprintf( '%s assurera la garde du séjour %s.', $this->nom( $user_id ), self::periode( $sejour ) )
        );
    }

    /** Le gardien se désiste, tant que le séjour n'est pas commencé. */
    public function se_desister( int $sejour_id, int $user_id ): void {
        $sejour = $this->sejour_non_annule( $sejour_id );
        if ( ! $this->est_de_garde( $sejour_id, $user_id ) ) {
            throw new NotFoundException( "Vous n'êtes pas de garde pour ce séjour." );
        }
        if ( $sejour['date_debut'] <= $this->aujourdhui() ) {
            throw new ConflictException( 'Le séjour est commencé : voyez avec le responsable location.' );
        }
        $this->repo->supprimer( $sejour_id, $user_id );
        // Son créneau réservé l'affecterait de nouveau.
        foreach ( $this->reservation_repo->find_depuis( $sejour['date_debut'] ) as $r ) {
            if ( (int) $r['user_id'] === $user_id && Presence::chevauche( $r, $sejour ) ) {
                $this->reservation_repo->supprimer( (int) $r['id'] );
            }
        }

        $message = sprintf( "%s s'est désisté de la garde du séjour %s.", $this->nom( $user_id ), self::periode( $sejour ) );
        $this->ecrire_au_responsable( 'Désistement de garde', $message );
        // Départ tardif : tous les gardiens sont prévenus pour trouver un remplaçant.
        if ( $this->jours_avant( $sejour ) < self::JOURS_ALERTE ) {
            foreach ( $this->comptes_gardiens() as $compte ) {
                if ( (int) $compte->ID === $user_id ) continue;
                $this->email_service->envoyer_message(
                    $compte->user_email,
                    'Un gardien se désiste',
                    $message . ' Vous pouvez prendre ce séjour dans LocaGest.'
                );
            }
        }
    }

    /** Le responsable location affecte un gardien. */
    public function affecter( int $sejour_id, int $user_id ): void {
        // Non confirmé, le séjour est masqué aux gardiens : ils ne verraient pas leur garde.
        $sejour = $this->sejour_confirme( $sejour_id );
        if ( ! $this->est_gardien( $user_id ) ) {
            throw new InvalidInputException( "Ce compte n'est pas un gardien." );
        }
        if ( $this->est_de_garde( $sejour_id, $user_id ) ) return;

        $this->repo->ajouter( $sejour_id, $user_id );
        $this->ecrire_au_gardien( $user_id, 'Vous êtes de garde', sprintf( 'Vous êtes de garde pour le séjour %s.', self::periode( $sejour ) ) );
    }

    /** Le responsable location retire une affectation. */
    public function retirer( int $sejour_id, int $user_id ): void {
        $sejour = $this->find_sejour( $sejour_id );
        if ( ! $this->est_de_garde( $sejour_id, $user_id ) ) {
            throw new NotFoundException( "Ce gardien n'est pas affecté à ce séjour." );
        }
        $this->repo->supprimer( $sejour_id, $user_id );
        if ( $sejour['date_fin'] >= $this->aujourdhui() ) {
            $this->ecrire_au_gardien( $user_id, 'Garde retirée', sprintf( "Vous n'êtes plus de garde pour le séjour %s.", self::periode( $sejour ) ) );
        }
    }

    /** @return list<array{id:int,nom:string}> */
    public function gardiens(): array {
        return array_map(
            fn( $compte ) => [ 'id' => (int) $compte->ID, 'nom' => $this->nom( (int) $compte->ID ) ],
            array_values( $this->comptes_gardiens() )
        );
    }

    /**
     * Ajoute à chaque séjour ses gardiens et leur présence, si le lecteur en est et s'il peut le
     * prendre, les moments sans personne et les gardiens proposés sur ses dates.
     */
    public function enrichir( array $sejours, int $user_id ): array {
        if ( ! $sejours ) return [];
        $gardes   = $this->gardes_actives( array_map( fn( $s ) => (int) $s['id'], $sejours ) );
        $today    = $this->aujourdhui();
        $creneaux = array_filter( $this->reservation_repo->find_depuis( $today ), fn( $r ) => $this->est_gardien( (int) $r['user_id'] ) );

        return array_map( function ( array $sejour ) use ( $gardes, $creneaux, $user_id, $today ): array {
            $siennes = array_values( array_filter( $gardes, fn( $g ) => (int) $g['sejour_id'] === (int) $sejour['id'] ) );
            $a_venir = $sejour['date_fin'] >= $today && $sejour['statut'] !== 'ANNULE';

            $sejour['gardiens'] = array_map( fn( $g ) => [
                'id'      => (int) $g['user_id'],
                'nom'     => $this->nom( (int) $g['user_id'] ),
                'arrivee' => empty( $g['arrivee'] ) ? null : substr( $g['arrivee'], 0, 16 ),
                'depart'  => empty( $g['depart'] ) ? null : substr( $g['depart'], 0, 16 ),
            ], $siennes );
            $affectes = array_column( $sejour['gardiens'], 'id' );
            $sejour['de_garde'] = in_array( $user_id, $affectes, true );
            $sejour['prenable'] = ! $sejour['de_garde'] && $this->prenable( $sejour );
            $sejour['manques']  = $a_venir && $sejour['statut'] === 'PLANIFIE' && $siennes
                ? Presence::manques( $sejour, $siennes )
                : [ 'arrivee' => false, 'depart' => false ];
            $sejour['propositions'] = [];
            foreach ( $a_venir ? $creneaux : [] as $r ) {
                if ( in_array( (int) $r['user_id'], $affectes, true ) || ! Presence::chevauche( $r, $sejour ) ) continue;
                $sejour['propositions'][] = [
                    'nom'            => $this->nom( (int) $r['user_id'] ),
                    'couvre_arrivee' => Presence::couvre( $r, $sejour, 'arrivee' ),
                    'couvre_depart'  => Presence::couvre( $r, $sejour, 'depart' ),
                ];
            }
            return $sejour;
        }, $sejours );
    }

    /** Tâche quotidienne : alerte le resp. location si l'arrivée ou le départ proche n'a personne. */
    public function envoyer_alertes(): void {
        $today = $this->aujourdhui();
        foreach ( $this->repo->find_arrivant( $today, self::decaler( $today, self::JOURS_ALERTE ) ) as $sejour ) {
            if ( ( $sejour['alerte_garde_pour'] ?? null ) === $sejour['date_debut'] ) continue;

            $manques = Presence::manques( $sejour, $this->gardes_actives( [ (int) $sejour['id'] ] ) );
            $moments = array_keys( array_filter( [ "à l'arrivée" => $manques['arrivee'], 'au départ' => $manques['depart'] ] ) );
            if ( ! $moments ) continue;

            $envoye = $this->email_service->envoyer_message(
                (string) $this->config_repo->get( 'email_resp_location' ),
                'Garde incomplète',
                sprintf( 'Pas de gardien %s pour le séjour %s.', implode( ' ni ', $moments ), self::periode( $sejour ) )
            );
            if ( $envoye ) $this->repo->marquer_alerte( (int) $sejour['id'], $sejour['date_debut'] );
        }
    }

    /** Prénoms des gardiens du séjour, pour la facture ; chaîne vide sans gardien. */
    public function prenoms( int $sejour_id ): string {
        $prenoms = [];
        foreach ( $this->repo->find_par_sejours( [ $sejour_id ] ) as $g ) {
            $compte = get_userdata( (int) $g['user_id'] );
            // Sans prénom renseigné, le nom affiché pourrait être le nom de famille : on ne cite personne.
            $prenom = $compte ? trim( (string) $compte->first_name ) : '';
            if ( $prenom !== '' ) $prenoms[] = $prenom;
        }
        $dernier = array_pop( $prenoms );
        return $prenoms ? implode( ', ', $prenoms ) . ' et ' . $dernier : (string) $dernier;
    }

    /**
     * Le compte-rendu et la checklist se saisissent de l'arrivée jusqu'à l'arrivée du séjour
     * suivant, et au moins jusqu'au départ.
     */
    public function saisie_ouverte( array $sejour ): bool {
        if ( in_array( $sejour['statut'], [ 'ANNULE', 'NON_CONFIRME' ], true ) ) return false;

        $today = $this->aujourdhui();
        if ( $today < $sejour['date_debut'] ) return false;

        return $today <= $sejour['date_fin']
            || ! $this->sejour_repo->existe_arrivee_entre( (int) $sejour['id'], $sejour['date_fin'], $today );
    }

    public function est_de_garde( int $sejour_id, int $user_id ): bool {
        return $this->repo->find( $sejour_id, $user_id ) !== null;
    }

    public function exiger_de_garde( int $sejour_id, int $user_id ): void {
        if ( ! $this->est_de_garde( $sejour_id, $user_id ) ) {
            throw new ForbiddenException( 'Seuls les gardiens de ce séjour peuvent le remplir.' );
        }
    }

    /** Droits de saisie du lecteur : { modifiable, peut_prendre }. */
    public function droits_saisie( array $sejour, int $user_id ): array {
        $ouverte = $this->saisie_ouverte( $sejour );
        $affecte = $this->est_de_garde( (int) $sejour['id'], $user_id );
        return [
            'modifiable'   => $ouverte && $affecte,
            'peut_prendre' => ! $affecte && $this->prenable( $sejour ),
        ];
    }

    /** Séjour confirmé en cours ou à venir, ou terminé resté sans gardien tant que son compte-rendu est ouvert. */
    public function prenable( array $sejour ): bool {
        if ( in_array( $sejour['statut'], [ 'ANNULE', 'NON_CONFIRME' ], true ) ) return false;

        return $this->aujourdhui() <= $sejour['date_fin']
            || ( $this->saisie_ouverte( $sejour ) && ! $this->gardes_actives( [ (int) $sejour['id'] ] ) );
    }

    /** Tâche quotidienne : deux rappels par e-mail avant l'arrivée, aux délais réglés par le trésorier. */
    public function envoyer_rappels(): void {
        $delais = [
            'rappel_1_pour' => (int) ( $this->config_repo->get( 'garde_rappel_1_jours' ) ?? 8 ),
            'rappel_2_pour' => (int) ( $this->config_repo->get( 'garde_rappel_2_jours' ) ?? 1 ),
        ];
        $today = $this->aujourdhui();

        foreach ( $this->repo->find_a_rappeler( $today, self::decaler( $today, max( $delais ) ) ) as $g ) {
            if ( ! $this->est_gardien( (int) $g['user_id'] ) ) continue;
            $jours = $this->jours_avant( $g );
            // Un seul message, même si la tâche a manqué un jour ou si la garde est prise tard.
            $dus = array_filter(
                $delais,
                fn( $delai, $colonne ) => $jours <= $delai && ( $g[ $colonne ] ?? null ) !== $g['date_debut'],
                ARRAY_FILTER_USE_BOTH
            );
            if ( ! $dus ) continue;

            $envoye = $this->ecrire_au_gardien(
                (int) $g['user_id'],
                'Rappel de garde',
                sprintf( 'Vous êtes de garde pour le séjour %s, pensez à vérifier les comptes-rendus du séjour précédent.', self::periode( $g ) )
            );
            if ( $envoye ) {
                $this->repo->marquer_rappel( (int) $g['sejour_id'], (int) $g['user_id'], array_fill_keys( array_keys( $dus ), $g['date_debut'] ) );
            }
        }
    }

    public function est_gardien( int $user_id ): bool {
        $compte = get_userdata( $user_id );
        return $compte && in_array( self::ROLE, (array) $compte->roles, true );
    }

    /** Gardes des comptes qui ont toujours le rôle : un compte désactivé ne bloque pas un séjour. */
    private function gardes_actives( array $sejour_ids ): array {
        return array_values( array_filter(
            $this->repo->find_par_sejours( $sejour_ids ),
            fn( $g ) => $this->est_gardien( (int) $g['user_id'] )
        ) );
    }

    /** « Prénom I. », ou le nom affiché si le prénom n'est pas renseigné. */
    public function nom( int $user_id ): string {
        $compte = get_userdata( $user_id );
        if ( ! $compte ) return 'Compte supprimé';
        $prenom = trim( (string) $compte->first_name );
        if ( $prenom === '' ) return (string) $compte->display_name;
        $initiale = mb_substr( trim( (string) $compte->last_name ), 0, 1 );
        return $initiale === '' ? $prenom : $prenom . ' ' . mb_strtoupper( $initiale ) . '.';
    }

    private function comptes_gardiens(): array {
        return get_users( [ 'role' => self::ROLE, 'orderby' => 'display_name' ] );
    }

    private function ecrire_au_gardien( int $user_id, string $sujet, string $message ): bool {
        $compte = get_userdata( $user_id );
        return $compte && $this->email_service->envoyer_message( $compte->user_email, $sujet, $message );
    }

    private function ecrire_au_responsable( string $sujet, string $message ): void {
        $this->email_service->envoyer_message( (string) $this->config_repo->get( 'email_resp_location' ), $sujet, $message );
    }

    private function find_sejour( int $sejour_id ): array {
        return $this->sejour_repo->find_by_id( $sejour_id ) ?? throw new NotFoundException( "Séjour #$sejour_id introuvable." );
    }

    private function sejour_non_annule( int $sejour_id ): array {
        $sejour = $this->find_sejour( $sejour_id );
        if ( $sejour['statut'] === 'ANNULE' ) throw new ConflictException( 'Ce séjour est annulé.' );
        return $sejour;
    }

    private function sejour_confirme( int $sejour_id ): array {
        $sejour = $this->sejour_non_annule( $sejour_id );
        if ( $sejour['statut'] === 'NON_CONFIRME' ) throw new ForbiddenException( "La réservation n'est pas encore confirmée." );
        return $sejour;
    }

    private function aujourdhui(): string {
        return current_time( 'Y-m-d' );
    }

    private function jours_avant( array $sejour ): int {
        return (int) ( new \DateTimeImmutable( $this->aujourdhui() ) )->diff( new \DateTimeImmutable( $sejour['date_debut'] ) )->format( '%r%a' );
    }

    private static function decaler( string $date, int $jours ): string {
        return ( new \DateTimeImmutable( $date ) )->modify( sprintf( '%+d days', $jours ) )->format( 'Y-m-d' );
    }

    private static function periode( array $sejour ): string {
        $debut = date( 'd/m/Y', strtotime( $sejour['date_debut'] ) );
        return $sejour['date_debut'] === $sejour['date_fin']
            ? "du $debut"
            : "du $debut au " . date( 'd/m/Y', strtotime( $sejour['date_fin'] ) );
    }
}
