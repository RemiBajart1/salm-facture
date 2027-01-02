<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\BonReservationRepository;
use Locagest\Repository\ConfigItemRepository;
use Locagest\Repository\ConfigSiteRepository;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Utils\Exceptions\ConflictException;
use Locagest\Utils\Exceptions\InvalidInputException;

class BonReservationService {

    public function __construct(
        private readonly BonReservationRepository $bon_repo,
        private readonly SejourService            $sejour_service,
        private readonly ConfigSiteRepository     $config_repo,
        private readonly ConfigItemRepository     $item_repo,
        private readonly LigneSejourRepository    $ligne_repo,
        private readonly FactureCalculService     $calcul_service,
        private readonly BonPdfService            $pdf_service,
        private readonly FileService              $file_service,
        private readonly ?LienPaiement             $liens = null,
    ) {}

    /** Bons d'un séjour et montants d'acompte (proposé et retenu). */
    public function lister( int $sejour_id ): array {
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        $defaut = $this->acompte_defaut( $sejour );
        $bons   = $this->bon_repo->find_by_sejour( $sejour_id );

        return [
            'acompte_defaut' => $defaut,
            'acompte'        => isset( $sejour['montant_acompte'] ) ? (float) $sejour['montant_acompte'] : $defaut,
            'bons'           => array_map( fn( $bon, $i ) => [
                'numero'          => $bon['numero'],
                'date_generation' => $bon['date_generation'],
                'montant_acompte' => (float) $bon['montant_acompte'],
                'valide'          => $i === 0,
                'pdf_url'         => $this->file_service->url_temporaire( $bon['pdf_path'] ),
            ], $bons, array_keys( $bons ) ),
        ];
    }

    /**
     * Génère un nouveau bon, qui remplace les précédents.
     * @param ?float $acompte montant choisi par le responsable ; null = conserver le montant retenu
     */
    public function generer( int $sejour_id, ?float $acompte, int $user_id ): array {
        $sejour = $this->sejour_service->get_detail( $sejour_id );
        if ( $sejour['statut'] === 'ANNULE' ) {
            throw new ConflictException( 'Ce séjour est annulé.' );
        }
        if ( $acompte !== null ) {
            if ( $acompte < 0 ) throw new InvalidInputException( "L'acompte ne peut pas être négatif." );
            // Refus avant tout numéro ou PDF ; l'acompte n'est enregistré qu'une fois le bon établi.
            $this->sejour_service->check_facture_not_locked( $sejour_id );
            $sejour['montant_acompte'] = $acompte;
        }
        $montant = isset( $sejour['montant_acompte'] ) ? (float) $sejour['montant_acompte'] : $this->acompte_defaut( $sejour );

        $numero = $this->bon_repo->next_numero();
        $date   = current_time( 'mysql' );
        $contenu = $this->contenu( $sejour, $numero, $date, $montant );
        if ( $montant > 0 ) $contenu['paiement_cb'] = $this->liens?->document( $sejour_id, 'ACOMPTE' );
        $pdf    = $this->pdf_service->generer( $contenu );

        $this->bon_repo->create( [
            'sejour_id'       => $sejour_id,
            'numero'          => $numero,
            'date_generation' => $date,
            'montant_acompte' => $montant,
            'pdf_path'        => $this->file_service->save_bon( $pdf, $numero ),
            'user_id'         => $user_id,
        ] );
        if ( $acompte !== null ) $this->sejour_service->definir_acompte( $sejour_id, $acompte );

        return $this->lister( $sejour_id );
    }

    /** 50 % de l'hébergement au forfait du séjour, au tarif de la catégorie de référence. */
    private function acompte_defaut( array $sejour ): float {
        if ( FactureCalculService::est_a_la_journee( $sejour ) ) {
            $sejour['montant_chauffage'] = FactureCalculService::montant_chauffage( $this->ligne_repo->find_by_sejour( (int) $sejour['id'] ) );
        }
        return FactureCalculService::montant_acompte(
            [ 'montant_acompte' => null, 'min_personnes_total' => $this->min_personnes( $sejour ) ] + $sejour
        );
    }

    private function categorie_reference( array $sejour ): ?array {
        return FactureCalculService::categorie_reference( $sejour['categories'], (int) ( $sejour['tarif_forfait_categorie_id'] ?? 0 ) );
    }

    private function min_personnes( array $sejour ): int {
        if ( isset( $sejour['min_personnes_total'] ) ) return (int) $sejour['min_personnes_total'];

        $cle = FactureCalculService::est_a_la_journee( $sejour ) ? 'min_personnes_journee' : 'min_personnes_defaut';
        return FactureCalculService::min_personnes( $sejour, [ $cle => $this->config_repo->get( $cle ) ] );
    }

    /** Toutes les données imprimées sur le bon, estimées sur les effectifs prévisionnels. */
    private function contenu( array $sejour, string $numero, string $date, float $acompte ): array {
        $estimation = $this->estimer( $sejour );

        return [
            'numero'          => $numero,
            'date_generation' => $date,
            'sejour'          => $sejour,
            'config'          => $this->config_repo->get_all(),
            'lignes'          => $estimation['lignes'],
            'total_estime'    => array_sum( array_column( $estimation['lignes'], 'prix_total' ) ),
            'acompte'         => $acompte,
            'nb_personnes'    => $estimation['nb_personnes'],
        ];
    }

    /**
     * Montant estimé d'un séjour sur ses effectifs prévisionnels.
     *
     * @return array{lignes: array, nb_personnes: int}
     */
    public function estimer( array $sejour ): array {
        $config   = $this->config_repo->get_all();
        $nb_nuits = (int) $sejour['nb_nuits'];

        // Estimation : mêmes effectifs chaque nuit, et une seule journée pour les présences journée prévues.
        $prevus    = [ 'categories' => array_map( fn( $c ) => [ 'id' => (int) $c['id'], 'nb' => (int) $c['nb_previsionnel'] ], $sejour['categories'] ) ];
        $nuits     = array_map(
            fn( $n ) => [ 'date' => $n['date'], 'effectifs' => FactureCalculService::effectifs( $prevus ) ],
            FactureCalculService::nuits( $sejour )
        );
        $avec_nuitee  = array_filter( $sejour['categories'], fn( $c ) => ! FactureCalculService::est_journee( $c ) );
        $nb_personnes = (int) array_sum( array_column( $avec_nuitee, 'nb_previsionnel' ) );
        if ( FactureCalculService::est_a_la_journee( $sejour ) ) {
            // Une seule ligne au forfait journée : ni énergie ni taxe.
            $lignes = [ $this->calcul_service->calculer_journee(
                $sejour['categories'], [ $prevus ], $this->min_personnes( $sejour )
            ) ];
        } else {
            $reference = $this->categorie_reference( $sejour );
            $lignes    = array_merge(
                $this->calcul_service->calculer_hebergement(
                    $sejour['categories'], $nuits, $this->min_personnes( $sejour ), (int) ( $reference['tarif_personne_id'] ?? 0 )
                ),
                $this->calcul_service->calculer_presence_journee(
                    $sejour['categories'], [ [ 'date' => $sejour['date_debut'] ] + $prevus ]
                ),
                [ $this->calcul_service->calculer_energie(
                    $nb_nuits, (int) ( $config['energie_nb_nuits'] ?? 0 ), (float) ( $config['energie_prix_nuit'] ?? 0 )
                ) ]
            );
            // Effectifs prévus avec nuitée, tous considérés comme adultes (mentionné sur le bon).
            $lignes[] = $this->calcul_service->calculer_taxe( $nb_personnes * $nb_nuits, (float) ( $config['taxe_adulte_nuit'] ?? 0 ) );
        }

        $items_saisis = [];
        foreach ( $this->ligne_repo->find_by_sejour( (int) $sejour['id'] ) as $ligne ) {
            if ( $ligne['type_ligne'] === 'SUPPLEMENT' ) {
                $lignes[]       = $ligne;
                $items_saisis[] = (int) $ligne['config_item_id'];
            }
        }

        // Items obligatoires (carte de membre) non encore saisis : quantité 1 par défaut.
        // « Déjà membre » a déjà créé une ligne à 0.
        foreach ( $this->item_repo->find_all_actifs() as $item ) {
            if ( $item['obligatoire'] && ! in_array( (int) $item['id'], $items_saisis, true ) ) {
                $lignes[] = [ 'libelle' => $item['libelle'], 'prix_total' => (float) $item['prix_unitaire'] ];
            }
        }

        return [ 'lignes' => $lignes, 'nb_personnes' => $nb_personnes ];
    }
}
