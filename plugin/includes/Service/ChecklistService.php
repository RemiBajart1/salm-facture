<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\ChecklistRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Locagest\Utils\Ordre;

class ChecklistService {

    private const TYPES = [ 'CASE', 'NOMBRE', 'TEXTE', 'LITRES', 'TEMPERATURE', 'POUBELLES', 'POUBELLES_ORDURES', 'POUBELLES_RECYCLABLE' ];
    private const BORNE_POUBELLES = [ 10, 'Un nombre de poubelles entre 0 et 10 est attendu.' ];
    /** Relevés entiers bornés (0 à max) et message de refus. */
    private const BORNES = [
        'LITRES'      => [ 40000, 'Un nombre de litres entre 0 et 40 000 est attendu.' ],
        'TEMPERATURE' => [ 99, 'Une température entière entre 0 et 99 °C est attendue.' ],
        'POUBELLES'            => self::BORNE_POUBELLES,
        'POUBELLES_ORDURES'    => self::BORNE_POUBELLES,
        'POUBELLES_RECYCLABLE' => self::BORNE_POUBELLES,
    ];

    public function __construct(
        private readonly ChecklistRepository $repo,
        private readonly SejourService       $sejour_service,
        private readonly GardeService        $garde_service,
    ) {}

    /** Toutes les listes avec leurs items (écran administrateur). */
    public function lister(): array {
        return $this->assembler( $this->repo->find_listes(), $this->repo->find_items() );
    }

    /**
     * Checklists d'un séjour avec les valeurs saisies. Pas de snapshot : les libellés sont
     * ceux du moment. Une liste créée après la fin du séjour ne lui est pas associée.
     */
    public function pour_sejour( int $sejour_id, bool $voit_annules = false, int $user_id = 0 ): array {
        $sejour  = $this->sejour_service->find_or_fail( $sejour_id );
        // Un gardien n'a pas accès aux séjours annulés.
        if ( ! $voit_annules && ( $sejour['statut'] ?? '' ) === 'ANNULE' ) {
            throw new ForbiddenException( 'Ce séjour est annulé.' );
        }
        $saisies = $this->repo->find_saisies( $sejour_id );
        $items   = array_map(
            fn( $item ) => $item + [ 'valeur' => $saisies[ (int) $item['id'] ] ?? '' ],
            $this->repo->find_items()
        );
        return $this->garde_service->droits_saisie( $sejour, $user_id ) + [
            // Un signalement de travaux ne se lie pas à un séjour annulé ou non confirmé.
            'liable'     => ! in_array( $sejour['statut'], [ 'ANNULE', 'NON_CONFIRME' ], true ),
            'checklists' => $this->assembler( $this->repo->find_listes( $sejour['date_fin'] ), $items ),
        ];
    }

    /** Enregistre la saisie d'un item ; une valeur vide efface la saisie. */
    public function saisir( int $sejour_id, int $item_id, string $valeur, int $user_id ): void {
        $sejour = $this->sejour_service->find_or_fail( $sejour_id );
        if ( ! $this->garde_service->saisie_ouverte( $sejour ) ) {
            throw new ConflictException( "La checklist se saisit à partir de l'arrivée et jusqu'au séjour suivant." );
        }
        $this->garde_service->exiger_de_garde( $sejour_id, $user_id );
        $item  = $this->find_item_or_fail( $item_id );
        $liste = $this->find_liste_or_fail( (int) $item['checklist_id'] );
        if ( substr( (string) $liste['created_at'], 0, 10 ) > $sejour['date_fin'] ) {
            throw new NotFoundException( "Item #$item_id non associé à ce séjour." );
        }

        $valeur = trim( $valeur );
        if ( $valeur === '' ) {
            $this->repo->delete_saisie( $sejour_id, $item_id );
            return;
        }
        if ( $item['type'] === 'CASE' && $valeur !== '1' ) {
            throw new InvalidInputException( 'Une case à cocher vaut « 1 » ou vide.' );
        }
        if ( $item['type'] === 'NOMBRE' ) {
            $valeur = str_replace( ',', '.', $valeur );
            if ( ! preg_match( '/^(\d+(\.\d*)?|\.\d+)$/', $valeur ) ) {
                throw new InvalidInputException( 'Un nombre positif est attendu.' );
            }
        }
        [ $max, $refus ] = self::BORNES[ $item['type'] ] ?? [ null, '' ];
        if ( $max !== null && ( ! ctype_digit( $valeur ) || (int) $valeur > $max ) ) {
            throw new InvalidInputException( $refus );
        }
        $this->repo->save_saisie( $sejour_id, $item_id, mb_substr( $valeur, 0, 500 ), $user_id );
    }

    public function creer_liste( string $nom ): int {
        return $this->repo->create_liste( $this->requis( $nom, 'Le nom', 200 ) );
    }

    public function renommer_liste( int $id, string $nom ): void {
        $this->find_liste_or_fail( $id );
        $this->repo->update_liste( $id, [ 'nom' => $this->requis( $nom, 'Le nom', 200 ) ] );
    }

    public function supprimer_liste( int $id, bool $force ): void {
        $this->find_liste_or_fail( $id );
        $this->confirmer_suppression( $this->repo->count_saisies_liste( $id ), $force );
        $this->repo->delete_liste( $id );
    }

    public function creer_item( int $checklist_id, string $libelle, string $type ): int {
        $this->find_liste_or_fail( $checklist_id );
        $this->valider_type( $type );
        return $this->repo->create_item( $checklist_id, $this->requis( $libelle, 'Le libellé', 500 ), $type );
    }

    /** @param ?string $aide null : aide inchangée ; vide : aide retirée */
    public function modifier_item( int $id, string $libelle, string $type, ?string $aide = null ): void {
        $item = $this->find_item_or_fail( $id );
        $this->valider_type( $type );
        if ( $type !== $item['type'] && $this->repo->count_saisies_item( $id ) > 0 ) {
            throw new ConflictException( 'Le type ne peut plus changer : des saisies existent pour cet item.' );
        }
        $champs = [ 'libelle' => $this->requis( $libelle, 'Le libellé', 500 ), 'type' => $type ];
        if ( $aide !== null ) {
            if ( mb_strlen( $aide ) > 500 ) throw new InvalidInputException( "L'aide dépasse 500 caractères." );
            $champs['aide'] = trim( $aide );
        }
        $this->repo->update_item( $id, $champs );
    }

    public function supprimer_item( int $id, bool $force ): void {
        $this->find_item_or_fail( $id );
        $this->confirmer_suppression( $this->repo->count_saisies_item( $id ), $force );
        $this->repo->delete_item( $id );
    }

    /** @param int[] $ids identifiants des listes dans le nouvel ordre */
    public function ordonner_listes( array $ids ): void {
        Ordre::verifier( $ids, array_column( $this->repo->find_listes(), 'id' ) );
        $this->repo->en_transaction( function () use ( $ids ) {
            foreach ( array_values( $ids ) as $i => $id ) {
                $this->repo->update_liste( (int) $id, [ 'ordre' => $i + 1 ] );
            }
        } );
    }

    /** @param int[] $ids identifiants des items d'une liste dans le nouvel ordre */
    public function ordonner_items( array $ids ): void {
        $items   = $this->repo->find_items();
        $listes  = array_column( $items, 'checklist_id', 'id' );
        $liste   = $listes[ (int) ( $ids[0] ?? 0 ) ] ?? null;
        $attendu = array_column( array_filter( $items, fn( $i ) => (int) $i['checklist_id'] === (int) $liste ), 'id' );
        Ordre::verifier( $ids, $attendu );
        $this->repo->en_transaction( function () use ( $ids ) {
            foreach ( array_values( $ids ) as $i => $id ) {
                $this->repo->update_item( (int) $id, [ 'ordre' => $i + 1 ] );
            }
        } );
    }

    private function assembler( array $listes, array $items ): array {
        return array_map(
            fn( $liste ) => $liste + [
                'items' => array_values( array_filter( $items, fn( $i ) => (int) $i['checklist_id'] === (int) $liste['id'] ) ),
            ],
            $listes
        );
    }

    private function confirmer_suppression( int $nb_saisies, bool $force ): void {
        if ( $nb_saisies > 0 && ! $force ) {
            throw new ConflictException( "Des données sont saisies ($nb_saisies) : confirmez la suppression." );
        }
    }

    private function valider_type( string $type ): void {
        if ( ! in_array( $type, self::TYPES, true ) ) {
            throw new InvalidInputException( "Type d'item invalide." );
        }
    }

    private function requis( string $texte, string $champ, int $max ): string {
        $texte = trim( $texte );
        if ( $texte === '' ) throw new InvalidInputException( "$champ est obligatoire." );
        if ( mb_strlen( $texte ) > $max ) throw new InvalidInputException( "$champ dépasse $max caractères." );
        return $texte;
    }

    private function find_liste_or_fail( int $id ): array {
        return $this->repo->find_liste( $id ) ?? throw new NotFoundException( "Checklist #$id introuvable." );
    }

    private function find_item_or_fail( int $id ): array {
        return $this->repo->find_item( $id ) ?? throw new NotFoundException( "Item #$id introuvable." );
    }
}
