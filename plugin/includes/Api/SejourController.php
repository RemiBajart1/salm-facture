<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Service\GardeService;
use Locagest\Service\SejourService;
use Locagest\Service\FactureService;
use Locagest\Service\PaiementService;
use Locagest\Service\SupplementService;
use Locagest\Repository\LigneSejourRepository;
use Locagest\Repository\SejourRepository;
use Locagest\Utils\AuditLog;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\NotFoundException;
use Locagest\Utils\Upload;

class SejourController {

    private const NS = 'locagest/v1';

    public function __construct(
        private readonly SejourRepository    $sejour_repo,
        private readonly SejourService       $sejour_service,
        private readonly FactureService      $facture_service,
        private readonly PaiementService     $paiement_service,
        private readonly SupplementService   $supplement_service,
        private readonly LigneSejourRepository $ligne_repo,
        private readonly GardeService        $garde_service,
    ) {}

    public function register_routes(): void {
        $any       = Auth::require_role( 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier', 'locagest_administrateur' );
        $resp      = Auth::require_role( 'locagest_resp_location', 'locagest_tresorier' );
        $tresorier = Auth::require_role( 'locagest_tresorier' );
        $gardien_resp = Auth::require_role( 'locagest_gardien', 'locagest_resp_location', 'locagest_tresorier' );

        register_rest_route( self::NS, '/sejours/current', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_current' ],
            'permission_callback' => $any,
        ] );

        register_rest_route( self::NS, '/sejours/minimums', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_minimums' ],
            'permission_callback' => $resp,
        ] );

        register_rest_route( self::NS, '/sejours', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'list' ],
                'permission_callback' => $any,
            ],
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'create' ],
                'permission_callback' => $resp,
            ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get' ],
                'permission_callback' => $any,
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [ $this, 'update' ],
                'permission_callback' => $resp,
            ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/horaires', [
            'methods'             => 'PATCH',
            'callback'            => [ $this, 'patch_horaires' ],
            'permission_callback' => $gardien_resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/coordonnees', [
            'methods'             => 'PATCH',
            'callback'            => [ $this, 'patch_coordonnees' ],
            'permission_callback' => $gardien_resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/personnes', [
            'methods'             => 'PATCH',
            'callback'            => [ $this, 'patch_personnes' ],
            'permission_callback' => $gardien_resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/supplements', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'add_supplement' ],
            'permission_callback' => $gardien_resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/supplements/(?P<lid>\d+)', [
            'methods'             => 'DELETE',
            'callback'            => [ $this, 'delete_supplement' ],
            'permission_callback' => $gardien_resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/lignes', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_lignes' ],
            'permission_callback' => $any,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/annuler', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'annuler' ],
            'permission_callback' => $resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture/correction', [
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'ouvrir_correction' ],
                'permission_callback' => $gardien_resp,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [ $this, 'abandonner_correction' ],
                'permission_callback' => $gardien_resp,
            ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture/avoirs/(?P<avoir>\d+)/rembourser', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'rembourser_avoir' ],
            'permission_callback' => $tresorier,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture/renvoyer', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'renvoyer_facture' ],
            'permission_callback' => $resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture/regler', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'regler_facture' ],
            'permission_callback' => $gardien_resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/factures', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_historique' ],
            'permission_callback' => $any,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture', [
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'generer_facture' ],
                'permission_callback' => $gardien_resp,
            ],
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_facture' ],
                'permission_callback' => $any,
            ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements', [
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'add_paiement' ],
                // Le gardien encaisse par le règlement de la facture, qui exige la photo du chèque.
                'permission_callback' => $resp,
            ],
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_paiements' ],
                'permission_callback' => $any,
            ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements/(?P<pid>\d+)/photo', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_photos_cheque' ],
                'permission_callback' => $gardien_resp,
            ],
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'upload_photo_cheque' ],
                'permission_callback' => $gardien_resp,
            ],
        ] );
    }

    public function get_current( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour = $this->sejour_repo->find_current();
            if ( ! $sejour ) {
                // Retourner le prochain séjour planifié
                $result = $this->sejour_repo->find_paginated( 'PLANIFIE', 0, 1, false, 'ASC' );
                $sejour = $result['items'][0] ?? null;
            }
            return $sejour ? $this->visible( $request, $this->sejour_service->get_detail( (int) $sejour['id'] ) ) : null;
        } );
    }

    public function get_minimums(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->sejour_service->minimums_defaut() );
    }

    public function list( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $statut      = $request->get_param( 'statut' ) ?: null;
            $page        = max( 0, (int) ( $request->get_param( 'page' ) ?? 0 ) );
            $size        = min( 100, max( 1, (int) ( $request->get_param( 'size' ) ?? 20 ) ) );
            $actif_only  = filter_var( $request->get_param( 'actif' ), FILTER_VALIDATE_BOOLEAN );
            $order       = strtoupper( $request->get_param( 'sort' ) ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';
            // Recherche réservée : elle révélerait l'identité de séjours masqués au gardien.
            $restreint  = $this->est_restreint( $request );
            $recherche  = $restreint ? null : ( trim( (string) $request->get_param( 'q' ) ) ?: null );
            $date       = $restreint ? null : ( (string) $request->get_param( 'date' ) ?: null );
            $result = $this->sejour_repo->find_paginated( $statut, $page, $size, $actif_only, $order, $recherche, $date, $restreint );
            $result = $this->sejour_service->enrich_list_with_categories( $result );
            $items  = $this->garde_service->enrichir( $result['items'], (int) $request->get_param( '_jwt_user_id' ) );
            $result['items'] = array_map( fn( $sejour ) => $this->visible( $request, $sejour ), $items );
            return $result;
        } );
    }

    /** La fiche porte les gardiens, les moments sans personne et les gardiens proposés, comme la liste. */
    private function avec_gardes( \WP_REST_Request $request, array $sejour ): array {
        return $this->garde_service->enrichir( [ $sejour ], (int) $request->get_param( '_jwt_user_id' ) )[0];
    }

    public function create( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour = $this->sejour_service->creer( (array) $request->get_json_params() );
            return new \WP_REST_Response( $sejour, 201 );
        } );
    }

    public function get( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_annule( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->visible( $request, $this->avec_gardes( $request, $this->sejour_service->get_detail( (int) $request->get_param( 'id' ) ) ) )
        );
    }

    public function update( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_correction( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $id     = (int) $request->get_param( 'id' );
            $avant  = $this->sejour_repo->find_by_id( $id );
            $sejour = $this->sejour_service->update_sejour( $id, (array) $request->get_json_params() );
            if ( $avant ) do_action( 'locagest_sejour_modifie', $avant );
            AuditLog::log( $request, 'sejour.modifier', [ 'sejour_id' => $id ] );
            return $this->avec_gardes( $request, $sejour );
        } );
    }

    public function patch_coordonnees( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;
        if ( $refus = $this->refus_correction( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $id     = (int) $request->get_param( 'id' );
            $sejour = $this->sejour_service->update_coordonnees( $id, (array) $request->get_json_params() );
            AuditLog::log( $request, 'sejour.coordonnees', [ 'sejour_id' => $id ] );
            return $this->visible( $request, $sejour );
        } );
    }

    public function patch_horaires( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;
        if ( $refus = $this->refus_correction( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $data = (array) $request->get_json_params();
            // Le gardien saisit les horaires, pas le statut du séjour.
            if ( $this->est_restreint( $request ) ) unset( $data['statut'] );
            return $this->sejour_service->update_horaires( (int) $request->get_param( 'id' ), $data );
        } );
    }

    public function patch_personnes( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;
        if ( $refus = $this->refus_correction( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->sejour_service->update_personnes( (int) $request->get_param( 'id' ), (array) $request->get_json_params() )
        );
    }

    public function add_supplement( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;
        if ( $refus = $this->refus_correction( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $ligne = $this->supplement_service->ajouter( (int) $request->get_param( 'id' ), (array) $request->get_json_params() );
            return new \WP_REST_Response( $ligne, 201 );
        } );
    }

    public function delete_supplement( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;
        if ( $refus = $this->refus_correction( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $id    = (int) $request->get_param( 'id' );
            $ligne = (int) $request->get_param( 'lid' );
            $this->supplement_service->retirer( $id, $ligne );
            AuditLog::log( $request, 'supplement.retirer', [ 'sejour_id' => $id, 'ligne_id' => $ligne ] );
            return [ 'message' => 'Supplément retiré.' ];
        } );
    }

    public function annuler( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id      = (int) $request->get_param( 'id' );
            $data    = (array) $request->get_json_params();
            $facture = $this->facture_service->annuler(
                $id,
                (string) ( $data['facturation'] ?? '' ),
                ! empty( $data['avec_energie'] ),
                ! empty( $data['envoyer_email'] )
            );
            do_action( 'locagest_sejour_annule', $id );
            AuditLog::log( $request, 'sejour.annuler', [ 'sejour_id' => $id, 'numero' => $facture['numero'] ?? null, 'facturation' => $data['facturation'] ] );
            return $facture;
        } );
    }

    public function get_historique( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() => $this->facture_service->historique( (int) $request->get_param( 'id' ) ) );
    }

    public function get_lignes( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->facture_service->lignes( (int) $request->get_param( 'id' ) )
        );
    }

    public function generer_facture( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $params        = (array) $request->get_json_params();
            $envoyer_email = (bool) ( $params['envoyer_email'] ?? true );
            $motif         = $params['motif'] ?? null;
            // Le gardien ne change ici ni le nom ni l'adresse : il passe par l'étape « Coordonnées ».
            $locataire     = $this->est_restreint( $request ) ? [] : (array) ( $params['locataire'] ?? [] );
            if ( ( $motif !== null && ! is_string( $motif ) ) || array_filter( $locataire, static fn( $v ) => $v !== null && ! is_string( $v ) ) ) {
                throw new InvalidInputException( 'Motif ou destinataire illisible.' );
            }
            $facture       = $this->facture_service->generer(
                (int) $request->get_param( 'id' ), $envoyer_email, $this->est_tresorier( $request ), $motif, $locataire
            );
            AuditLog::log( $request, 'facture.etablir', [ 'sejour_id' => (int) $request->get_param( 'id' ), 'numero' => $facture['numero'] ?? null ] );
            return new \WP_REST_Response( $facture, 201 );
        } );
    }

    public function regler_facture( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        $mode = (string) $request->get_param( 'mode' );
        if ( $mode === 'VIREMENT' && ! $this->est_tresorier( $request ) ) {
            return $this->refus( 'Seul le trésorier confirme la réception d\'un virement.' );
        }

        return ExceptionHandler::handle( function () use ( $request, $mode ) {
            $id      = (int) $request->get_param( 'id' );
            $facture = $this->facture_service->regler(
                $id,
                [ 'mode' => $mode, 'reference' => (string) $request->get_param( 'reference' ), 'montant' => $request->get_param( 'montant' ) ],
                $this->lire_photos( $request )
            );
            AuditLog::log( $request, 'facture.regler', [ 'sejour_id' => $id, 'numero' => $facture['numero'], 'mode' => $mode ] );
            return $facture;
        } );
    }

    public function get_facture( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->facture_service->get_by_sejour( (int) $request->get_param( 'id' ) )
        );
    }

    public function ouvrir_correction( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->corriger( $request, 'ouvrir_correction', 'facture.correction_ouverte' );
    }

    public function abandonner_correction( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->corriger( $request, 'abandonner_correction', 'facture.correction_abandonnee' );
    }

    private function corriger( \WP_REST_Request $request, string $action, string $trace ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request, $action, $trace ) {
            $sejour_id = (int) $request->get_param( 'id' );
            $resultat  = $this->facture_service->$action( $sejour_id, $this->est_tresorier( $request ) );
            AuditLog::log( $request, $trace, [ 'sejour_id' => $sejour_id, 'numero' => $resultat['numero'] ] );
            return $resultat;
        } );
    }

    public function rembourser_avoir( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour_id = (int) $request->get_param( 'id' );
            $resultat  = $this->facture_service->rembourser( $sejour_id, (int) $request->get_param( 'avoir' ), (array) $request->get_json_params() );
            AuditLog::log( $request, 'facture.rembourser', [ 'sejour_id' => $sejour_id, 'numero' => $resultat['numero'] ] );
            return $resultat;
        } );
    }

    public function renvoyer_facture( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->facture_service->renvoyer( (int) $request->get_param( 'id' ) );
            return new \WP_REST_Response( [ 'message' => 'Facture renvoyée.' ], 200 );
        } );
    }

    public function add_paiement( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        if ( $request->get_param( 'mode' ) === 'VIREMENT' && ! $this->est_tresorier( $request ) ) {
            return $this->refus( 'Seul le trésorier confirme la réception d\'un virement.' );
        }

        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour_id = (int) $request->get_param( 'id' );
            $paiements = $this->facture_service->enregistrer_paiement(
                $sejour_id,
                fn() => $this->paiement_service->enregistrer( $sejour_id, (array) $request->get_json_params() )
            );
            return new \WP_REST_Response( $paiements, 201 );
        } );
    }

    public function get_paiements( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->paiement_service->list_pour_consultation( (int) $request->get_param( 'id' ), $this->est_restreint( $request ) )
        );
    }

    public function get_photos_cheque( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() => [ 'photos' => $this->paiement_service->urls_photos(
            (int) $request->get_param( 'id' ), (int) $request->get_param( 'pid' ), $this->est_restreint( $request )
        ) ] );
    }

    public function upload_photo_cheque( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_masque( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $pid        = (int) $request->get_param( 'pid' );
            $paiements  = $this->paiement_service->list_by_sejour( (int) $request->get_param( 'id' ) );
            if ( ! in_array( $pid, array_map( 'intval', array_column( $paiements, 'id' ) ), true ) ) {
                throw new NotFoundException( "Paiement #$pid introuvable pour ce séjour." );
            }
            $this->paiement_service->exiger_non_reglee( (int) $request->get_param( 'id' ) );
            if ( $this->est_restreint( $request ) ) {
                $this->paiement_service->exiger_hors_acompte( (int) $request->get_param( 'id' ), $pid );
            }
            $files_data = $this->lire_photos( $request );
            if ( ! $files_data ) {
                throw new InvalidInputException( 'Aucun fichier reçu.' );
            }

            $this->paiement_service->attacher_photos( $pid, $files_data );
            return new \WP_REST_Response( [ 'message' => 'Photos enregistrées.' ], 200 );
        } );
    }

    /** Photos envoyées dans le champ `photo`, contrôlées ; tableau vide s'il n'y en a pas. */
    private function lire_photos( \WP_REST_Request $request ): array {
        $raw = $request->get_file_params()['photo'] ?? null;
        return $raw ? Upload::images( $raw ) : [];
    }

    private function est_tresorier( \WP_REST_Request $request ): bool {
        return in_array( 'locagest_tresorier', (array) $request->get_param( '_jwt_user_roles' ), true );
    }

    /** Ni resp. location ni trésorier : accès limité tant que la réservation n'est pas confirmée. */
    private function est_restreint( \WP_REST_Request $request ): bool {
        return ! Auth::est_gestionnaire( $request );
    }

    private function visible( \WP_REST_Request $request, array $sejour ): array {
        return $this->est_restreint( $request ) ? $this->sejour_service->masquer_non_confirme( $sejour ) : $sejour;
    }

    /** Un gardien n'a accès ni aux séjours annulés ni au détail d'une réservation non confirmée. */
    private function refus_masque( \WP_REST_Request $request ): ?\WP_REST_Response {
        if ( ! $this->est_restreint( $request ) ) return null;

        $sejour = $this->sejour_repo->find_by_id( (int) $request->get_param( 'id' ) ) ?? [];
        if ( SejourService::jamais_confirme( $sejour ) ) return $this->refus( "La réservation n'est pas encore confirmée." );

        return $this->refus_annule( $request, $sejour );
    }

    private function refus_annule( \WP_REST_Request $request, ?array $sejour = null ): ?\WP_REST_Response {
        if ( ! $this->est_restreint( $request ) ) return null;

        $sejour ??= $this->sejour_repo->find_by_id( (int) $request->get_param( 'id' ) ) ?? [];
        return ( $sejour['statut'] ?? '' ) === 'ANNULE' ? $this->refus( 'Ce séjour est annulé.' ) : null;
    }

    private function refus_correction( \WP_REST_Request $request ): ?\WP_REST_Response {
        if ( $this->est_tresorier( $request ) || ! $this->facture_service->correction_payee_ouverte( (int) $request->get_param( 'id' ) ) ) return null;

        return $this->refus( 'Le trésorier corrige cette facture payée : la saisie lui est réservée.' );
    }

    private function refus( string $message ): \WP_REST_Response {
        return new \WP_REST_Response( [ 'code' => 'locagest_error', 'message' => $message ], 403 );
    }
}
