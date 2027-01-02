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

/**
 * Créneaux de garde réservés à l'avance : le gardien est affecté sans validation à la location
 * confirmée dont son créneau couvre le jour d'arrivée ou de départ.
 */
class ReservationGardeService {

    public function __construct(
        private readonly ReservationGardeRepository $repo,
        private readonly GardeRepository            $garde_repo,
        private readonly SejourRepository           $sejour_repo,
        private readonly ConfigSiteRepository       $config_repo,
        private readonly EmailService               $email_service,
        private readonly GardeService               $garde_service,
    ) {}

    /** Créneaux à venir, visibles des gardiens et du resp. location. */
    public function a_venir( int $user_id ): array {
        return array_map( fn( $r ) => [
            'id'         => (int) $r['id'],
            'nom'        => $this->garde_service->nom( (int) $r['user_id'] ),
            'arrivee'    => substr( $r['arrivee'], 0, 16 ),
            'depart'     => substr( $r['depart'], 0, 16 ),
            'a_moi'      => (int) $r['user_id'] === $user_id,
            'modifiable' => (int) $r['user_id'] === $user_id && ! $this->est_devenu_une_garde( $r ),
        ], array_values( array_filter(
            $this->repo->find_depuis( $this->aujourdhui() ),
            fn( $r ) => $this->garde_service->est_gardien( (int) $r['user_id'] )
        ) ) );
    }

    public function reserver( int $user_id, mixed $arrivee, mixed $depart ): void {
        $creneau = $this->creneau_a_venir( $arrivee, $depart );
        $this->repo->creer( $user_id, $creneau );
        $this->sans_bloquer( fn() => $this->rapprocher( $user_id, $creneau ) );
    }

    public function modifier( int $id, int $user_id, mixed $arrivee, mixed $depart ): void {
        $this->exiger_libre( $id, $user_id );
        $creneau = $this->creneau_a_venir( $arrivee, $depart );
        $this->repo->modifier( $id, $creneau );
        $this->sans_bloquer( fn() => $this->rapprocher( $user_id, $creneau ) );
    }

    public function annuler( int $id, int $user_id ): void {
        $this->exiger_libre( $id, $user_id );
        $this->repo->supprimer( $id );
    }

    /** La location vient d'être confirmée : les gardiens proposés sur ses dates sont affectés. */
    public function sejour_confirme( int $sejour_id ): void {
        $this->sans_bloquer( fn() => $this->affecter_les_proposes( $sejour_id, null ) );
    }

    /**
     * Dates ou horaires modifiés : les gardiens restent affectés et sont prévenus ; ceux dont le
     * créneau ne tombait pas sur les anciennes dates, mais tombe sur les nouvelles, sont affectés.
     */
    public function sejour_modifie( array $avant ): void {
        $this->sans_bloquer( function () use ( $avant ): void {
            $apres  = $this->sejour_repo->find_by_id( (int) $avant['id'] );
            $champs = [ 'date_debut', 'date_fin', 'heure_arrivee_prevue', 'heure_depart_prevu' ];
            // La correction d'un séjour terminé ne concerne plus les gardiens.
            if ( ! $apres || $apres['statut'] !== 'PLANIFIE' || $apres['date_fin'] < $this->aujourdhui() ) return;
            if ( ! array_filter( $champs, fn( $c ) => ( $avant[ $c ] ?? null ) !== ( $apres[ $c ] ?? null ) ) ) return;

            $this->prevenir_les_gardiens( $apres, 'Location modifiée', sprintf(
                'La location dont vous êtes de garde a changé : %s. Vérifiez vos horaires dans LocaGest.', self::periode( $apres )
            ) );
            $this->affecter_les_proposes( (int) $avant['id'], $avant );
        } );
    }

    public function sejour_annule( int $sejour_id ): void {
        $this->sans_bloquer( function () use ( $sejour_id ): void {
            $sejour = $this->sejour_repo->find_by_id( $sejour_id );
            if ( ! $sejour || $sejour['date_fin'] < $this->aujourdhui() ) return;

            $this->prevenir_les_gardiens( $sejour, 'Location annulée', sprintf(
                'La location dont vous étiez de garde est annulée : %s.', self::periode( $sejour )
            ) );
        } );
    }

    /** Affecte tout de suite aux locations confirmées ; signale les demandes au resp. location. */
    private function rapprocher( int $user_id, array $creneau ): void {
        $demandes = [];
        foreach ( $this->sejour_repo->find_entre( Presence::jour( $creneau['arrivee'] ), Presence::jour( $creneau['depart'] ) ) as $sejour ) {
            if ( $sejour['statut'] === 'NON_CONFIRME' ) {
                $demandes[] = self::periode( $sejour );
            } elseif ( $sejour['statut'] === 'PLANIFIE' && Presence::touche( $creneau, $sejour ) && $sejour['date_fin'] >= $this->aujourdhui() ) {
                $this->affecter( $sejour, $user_id, $creneau );
            }
        }
        if ( $demandes ) {
            $this->ecrire_au_responsable( 'Un gardien s\'est proposé', sprintf(
                '%s s\'est proposé sur les dates d\'une réservation à confirmer : %s.',
                $this->garde_service->nom( $user_id ), implode( ', ', $demandes )
            ) );
        }
    }

    private function affecter_les_proposes( int $sejour_id, ?array $avant ): void {
        $sejour = $this->sejour_repo->find_by_id( $sejour_id );
        if ( ! $sejour || $sejour['statut'] !== 'PLANIFIE' || $sejour['date_fin'] < $this->aujourdhui() ) return;

        foreach ( $this->repo->find_depuis( $sejour['date_debut'] ) as $r ) {
            // Déjà sur les anciennes dates : un gardien retiré depuis ne doit pas revenir.
            if ( ! Presence::touche( $r, $sejour ) || ( $avant && Presence::touche( $r, $avant ) ) ) continue;
            $this->affecter( $sejour, (int) $r['user_id'], $r );
        }
    }

    private function affecter( array $sejour, int $user_id, array $creneau ): void {
        if ( ! $this->garde_service->est_gardien( $user_id ) || $this->garde_service->est_de_garde( (int) $sejour['id'], $user_id ) ) return;

        $this->garde_repo->ajouter( (int) $sejour['id'], $user_id, $creneau );
        $rappels = '';
        foreach ( [ 'arrivee' => "l'arrivée", 'depart' => 'le départ' ] as $moment => $libelle ) {
            if ( ! Presence::couvre( $creneau, $sejour, $moment ) ) {
                $rappels .= " Attention : vos horaires ne couvrent pas $libelle du groupe.";
            }
        }
        $compte = get_userdata( $user_id );
        if ( $compte ) {
            $this->email_service->envoyer_message( $compte->user_email, 'Vous êtes de garde',
                sprintf( 'Vous aviez réservé ce créneau : vous êtes de garde pour le séjour %s.', self::periode( $sejour ) ) . $rappels );
        }
        $this->ecrire_au_responsable( 'Nouvelle garde', sprintf(
            '%s est de garde pour le séjour %s, sur son créneau réservé.', $this->garde_service->nom( $user_id ), self::periode( $sejour )
        ) . str_replace( 'vos horaires', 'ses horaires', $rappels ) );
    }

    private function prevenir_les_gardiens( array $sejour, string $sujet, string $message ): void {
        foreach ( $this->garde_repo->find_par_sejours( [ (int) $sejour['id'] ] ) as $g ) {
            $compte = get_userdata( (int) $g['user_id'] );
            if ( $compte ) $this->email_service->envoyer_message( $compte->user_email, $sujet, $message );
        }
    }

    /** La saisie d'origine est déjà enregistrée : une erreur d'affectation ne doit pas la démentir. */
    private function sans_bloquer( callable $action ): void {
        try {
            $action();
        } catch ( \Throwable $e ) {
            error_log( '[LocaGest] Affectation des gardes impossible : ' . $e->getMessage() );
        }
    }

    private function est_devenu_une_garde( array $reservation ): bool {
        foreach ( $this->sejour_repo->find_entre( Presence::jour( $reservation['arrivee'] ), Presence::jour( $reservation['depart'] ) ) as $sejour ) {
            if ( $sejour['statut'] === 'PLANIFIE' && $this->garde_service->est_de_garde( (int) $sejour['id'], (int) $reservation['user_id'] ) ) return true;
        }
        return false;
    }

    private function exiger_libre( int $id, int $user_id ): void {
        $reservation = $this->repo->find( $id ) ?? throw new NotFoundException( 'Réservation introuvable.' );
        if ( (int) $reservation['user_id'] !== $user_id ) {
            throw new ForbiddenException( "Ce créneau n'est pas le vôtre." );
        }
        if ( $this->est_devenu_une_garde( $reservation ) ) {
            throw new ConflictException( 'Ce créneau vous a affecté à une location : désistez-vous de celle-ci.' );
        }
    }

    private function creneau_a_venir( mixed $arrivee, mixed $depart ): array {
        $creneau = Presence::creneau( $arrivee, $depart );
        // Un créneau commencé mais pas terminé reste modifiable.
        if ( Presence::jour( $creneau['depart'] ) < $this->aujourdhui() ) {
            throw new InvalidInputException( 'Ce créneau est déjà passé.' );
        }
        return $creneau;
    }

    private function ecrire_au_responsable( string $sujet, string $message ): void {
        $this->email_service->envoyer_message( (string) $this->config_repo->get( 'email_resp_location' ), $sujet, $message );
    }

    private function aujourdhui(): string {
        return current_time( 'Y-m-d' );
    }

    private static function periode( array $sejour ): string {
        $debut = date( 'd/m/Y', strtotime( $sejour['date_debut'] ) );
        return $sejour['date_debut'] === $sejour['date_fin']
            ? "du $debut"
            : "du $debut au " . date( 'd/m/Y', strtotime( $sejour['date_fin'] ) );
    }
}
