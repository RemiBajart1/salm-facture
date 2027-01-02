<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\PeriodeIndisponibleRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Utils\DateSaisie;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Locagest\Utils\Texte;

/** Disponibilités de la maison : séjours et périodes fermées à la location. */
class DisponibiliteService {

    public function __construct(
        private readonly PeriodeIndisponibleRepository $periodes,
        private readonly SejourRepository $sejours,
    ) {}

    /**
     * Ce que le calendrier public a le droit de savoir : des dates et un état, rien d'autre.
     *
     * @return array<int, array{debut: string, fin: string, etat: string}>
     */
    public function occupations_publiques(): array {
        $jour        = current_time( 'Y-m-d' );
        $occupations = [];
        foreach ( $this->sejours->find_occupations( $jour ) as $sejour ) {
            $occupations[] = [
                'debut' => $sejour['date_debut'],
                'fin'   => $sejour['date_fin'],
                'etat'  => $sejour['statut'] === 'NON_CONFIRME' ? 'ATTENTE' : 'RESERVE',
            ];
        }
        foreach ( $this->periodes->find_depuis( $jour ) as $periode ) {
            $occupations[] = [ 'debut' => $periode['date_debut'], 'fin' => $periode['date_fin'], 'etat' => 'INDISPONIBLE' ];
        }
        return $occupations;
    }

    /** Périodes à venir ou en cours, avec leur motif (gardiens et responsable location). */
    public function periodes(): array {
        return array_map(
            static fn( array $p ): array => [ 'id' => (int) $p['id'] ] + $p,
            $this->periodes->find_depuis( current_time( 'Y-m-d' ) )
        );
    }

    /**
     * @return array{id: int, sejours_concernes: int} Le chevauchement est signalé, jamais bloqué.
     * @throws InvalidInputException
     */
    public function creer( array $saisie ): array {
        $data = $this->lire( $saisie );
        return $this->resultat( $this->periodes->create( $data ), $data );
    }

    /**
     * @return array{id: int, sejours_concernes: int}
     * @throws InvalidInputException|NotFoundException
     */
    public function modifier( int $id, array $saisie ): array {
        $this->exiger( $id );
        $data = $this->lire( $saisie );
        $this->periodes->update( $id, $data );
        return $this->resultat( $id, $data );
    }

    /** @throws NotFoundException */
    public function supprimer( int $id ): void {
        $this->exiger( $id );
        $this->periodes->delete( $id );
    }

    private function exiger( int $id ): void {
        if ( ! $this->periodes->find_by_id( $id ) ) {
            throw new NotFoundException( 'Cette période n’existe plus.' );
        }
    }

    private function lire( array $saisie ): array {
        $debut = DateSaisie::obligatoire( $saisie['date_debut'] ?? null, 'de début' );
        $fin   = DateSaisie::obligatoire( $saisie['date_fin'] ?? null, 'de fin' );
        if ( $fin < $debut ) {
            throw new InvalidInputException( 'La date de fin doit suivre la date de début.' );
        }
        // Terminée, elle ne serait ni listée ni corrigeable : presque toujours une erreur d'année.
        if ( $fin < current_time( 'Y-m-d' ) ) {
            throw new InvalidInputException( 'La période est déjà passée : vérifiez les années.' );
        }
        $motif = Texte::nettoyer( str_replace( [ "\r", "\n" ], ' ', (string) ( $saisie['motif'] ?? '' ) ), 200, 'Le motif', true );
        return [ 'date_debut' => $debut, 'date_fin' => $fin, 'motif' => $motif ];
    }

    private function resultat( int $id, array $data ): array {
        // Bornes comprises : une période d'un seul jour touche aussi les séjours qui l'entourent.
        $concernes = $this->sejours->compter_entre( $data['date_debut'], $data['date_fin'] );
        return [ 'id' => $id, 'sejours_concernes' => $concernes ];
    }
}
