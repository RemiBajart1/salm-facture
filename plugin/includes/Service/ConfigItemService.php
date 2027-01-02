<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Domain\Enums\StatutFacture;
use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\FactureRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\ForbiddenException;
use Locagest\Utils\Exceptions\ImmuabiliteFactureException;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Locagest\Utils\Transaction;

class ConfigItemService {

    public function __construct(
        private readonly ConfigItemRepository  $item_repo,
        private readonly LigneSejourRepository $ligne_repo,
        private readonly ?FactureRepository    $facture_repo = null,
        private readonly ?Transaction          $transaction = null,
    ) {}

    public function list_actifs(): array {
        return $this->item_repo->find_all_actifs();
    }

    public function create( array $data ): array {
        $this->validate( $data );
        $max_ordre = 0;
        foreach ( $this->item_repo->find_all_actifs() as $item ) {
            $max_ordre = max( $max_ordre, (int) $item['ordre'] );
        }
        $id = $this->item_repo->create( [
            'libelle'       => $data['libelle'],
            'categorie'     => $data['categorie'],
            'prix_unitaire' => $data['prix_unitaire'],
            'unite'         => $data['unite'] ?? 'UNITE',
            'ordre'         => $max_ordre + 1,
        ] );
        return $this->find_or_fail( $id );
    }

    public function update( int $id, array $data ): array {
        $this->find_or_fail( $id );
        $this->validate( $data, partial: true );
        $this->item_repo->update( $id, array_filter( [
            'libelle'       => $data['libelle']       ?? null,
            'categorie'     => $data['categorie']     ?? null,
            'prix_unitaire' => $data['prix_unitaire'] ?? null,
            'unite'         => $data['unite']         ?? null,
        ], fn( $v ) => $v !== null ) );
        return $this->find_or_fail( $id );
    }

    public function deactivate( int $id ): void {
        $this->find_or_fail( $id );
        $this->item_repo->deactivate( $id );
    }

    public function delete( int $id ): void {
        $this->find_or_fail( $id );
        if ( $this->item_repo->is_used( $id ) ) {
            throw new ConflictException( "Cet item est utilisé par des séjours existants. Vous pouvez uniquement le désactiver." );
        }
        $this->item_repo->hard_delete( $id );
    }

    /** Saisies libres en attente ; `montant_verrouille` : la facture du séjour interdit de changer le montant. */
    public function lignes_en_attente( bool $tresorier = false ): array {
        return array_map(
            fn( $l ) => $l + [ 'montant_verrouille' => $this->montant_fige( $this->facture_du_sejour( $l ), $tresorier ) ],
            $this->ligne_repo->find_lignes_libres_en_attente()
        );
    }

    /**
     * Promeut une saisie libre en item catalogue (effet atomique).
     * @param array $data { categorieItem: string, unite: string, nomCatalogue?: string, montant?: float }
     */
    public function promouvoir( int $ligne_id, array $data, bool $tresorier = false ): array {
        $ligne = $this->ligne_repo->find_by_id( $ligne_id );
        if ( ! $ligne ) throw new NotFoundException( "Ligne #$ligne_id introuvable." );
        if ( $ligne['type_ligne'] !== 'LIBRE' ) throw new InvalidInputException( "Seules les lignes LIBRE peuvent être promues." );

        if ( $ligne['prix_unitaire'] < 0 && ! isset( $data['montant'] ) ) {
            throw new InvalidInputException( 'Montant négatif : cette ligne ne peut pas être ajoutée au catalogue.' );
        }

        // La ligne est lue avant la transaction : le verrou du séjour doit en être la première lecture.
        $ecritures = fn() => $this->appliquer_promotion( $ligne, $data, $tresorier );
        return $this->transaction ? $this->transaction->executer( $ecritures ) : $ecritures();
    }

    private function appliquer_promotion( array $ligne, array $data, bool $tresorier ): array {
        // Aucune facture ne doit être émise entre le contrôle et l'écriture.
        $this->facture_repo?->verrouiller_sejour( (int) $ligne['sejour_id'] );
        // Relue sous le verrou : un autre onglet a pu la valider entre-temps.
        if ( ( $this->ligne_repo->find_by_id( (int) $ligne['id'] )['type_ligne'] ?? '' ) !== 'LIBRE' ) {
            throw new ConflictException( 'Cette saisie a déjà été validée.' );
        }
        $montants = $this->montant_valide( $ligne, $data['montant'] ?? null, $tresorier );

        // Noms de l'API : voir supplements_catalogue.md, « Promotion d'une saisie libre ».
        $item = [
            'libelle'       => $data['nomCatalogue'] ?? $ligne['libelle'],
            'categorie'     => $data['categorieItem'] ?? '',
            'prix_unitaire' => $montants['prix_unitaire'] ?? $ligne['prix_unitaire'],
            'unite'         => $data['unite'] ?? 'UNITE',
        ];
        // Vérifié avant d'écrire : une création refusée par la base rattacherait la ligne à un article inexistant.
        $this->validate( $item );
        $item_id = $this->item_repo->create( $item );
        Transaction::verifier( $item_id ?: false );

        $this->ligne_repo->promouvoir( (int) $ligne['id'], $item_id, $montants );

        return $this->find_or_fail( $item_id );
    }

    /**
     * Colonnes à réécrire quand le montant validé diffère de celui du gardien.
     * Refusé dès que la facture du séjour est émise ou payée ; pendant la correction d'une
     * facture payée, réservé au trésorier.
     */
    private function montant_valide( array $ligne, mixed $montant, bool $tresorier ): array {
        if ( $montant === null ) return [];
        if ( ! is_numeric( $montant ) || $montant < 0 ) {
            throw new InvalidInputException( 'Le montant validé doit être un nombre positif ou nul.' );
        }
        if ( round( (float) $montant, 2 ) === round( (float) $ligne['prix_total'], 2 ) ) return [];

        $facture = $this->facture_du_sejour( $ligne );
        if ( StatutFacture::verrouillee( $facture ) ) {
            throw new ImmuabiliteFactureException( $facture['numero'] );
        }
        if ( $this->montant_fige( $facture, $tresorier ) ) {
            throw new ForbiddenException( 'Le trésorier corrige cette facture payée : la saisie lui est réservée.' );
        }
        // Le total reste quantité × prix unitaire.
        $quantite = (float) $ligne['quantite'];
        $prix     = round( (float) $montant / $quantite, 2 );
        if ( round( $quantite * $prix, 2 ) !== round( (float) $montant, 2 ) ) {
            throw new InvalidInputException( "Ce montant ne se divise pas par la quantité ($quantite)." );
        }
        return [ 'prix_unitaire' => $prix, 'prix_total' => round( (float) $montant, 2 ) ];
    }

    /** Facture verrouillée, ou facture payée en correction pour qui n'est pas trésorier. */
    private function montant_fige( ?array $facture, bool $tresorier ): bool {
        return StatutFacture::verrouillee( $facture )
            || ( ! $tresorier && $facture !== null && $facture['statut'] === 'PAYEE' );
    }

    private function facture_du_sejour( array $ligne ): ?array {
        return $this->facture_repo?->find_active_by_sejour( (int) $ligne['sejour_id'] );
    }

    private function find_or_fail( int $id ): array {
        $item = $this->item_repo->find_by_id( $id );
        if ( ! $item ) throw new NotFoundException( "Item catalogue #$id introuvable." );
        return $item;
    }

    private function validate( array $data, bool $partial = false ): void {
        $valid_categories = [ 'LOCATION', 'CASSE', 'INTERVENTION' ];
        $valid_unites     = [ 'UNITE', 'SEJOUR' ];

        if ( ! $partial || isset( $data['libelle'] ) ) {
            if ( empty( $data['libelle'] ) ) throw new InvalidInputException( 'Le libellé est obligatoire.' );
        }
        if ( ! $partial || isset( $data['categorie'] ) ) {
            if ( ! in_array( $data['categorie'] ?? '', $valid_categories, true ) ) {
                throw new InvalidInputException( 'Catégorie invalide. Valeurs acceptées : ' . implode( ', ', $valid_categories ) );
            }
        }
        if ( ! $partial || isset( $data['prix_unitaire'] ) ) {
            if ( ! is_numeric( $data['prix_unitaire'] ?? null ) || $data['prix_unitaire'] < 0 ) {
                throw new InvalidInputException( 'Le prix unitaire doit être ≥ 0.' );
            }
        }
        if ( isset( $data['unite'] ) && ! in_array( $data['unite'], $valid_unites, true ) ) {
            throw new InvalidInputException( 'Unité invalide. Valeurs acceptées : ' . implode( ', ', $valid_unites ) );
        }
    }
}
