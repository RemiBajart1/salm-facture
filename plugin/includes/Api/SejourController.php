<?php

declare(strict_types=1);

namespace Locagest\Api;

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

class SejourController {

    private const NS = 'locagest/v1';

    public function __construct(
        private readonly SejourRepository    $sejour_repo,
        private readonly SejourService       $sejour_service,
        private readonly FactureService      $facture_service,
        private readonly PaiementService     $paiement_service,
        private readonly SupplementService   $supplement_service,
        private readonly LigneSejourRepository $ligne_repo,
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

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/en-cours', [
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'marquer_en_cours' ],
                'permission_callback' => $gardien_resp,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [ $this, 'terminer_en_cours' ],
                'permission_callback' => $gardien_resp,
            ],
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

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture/invalider', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'invalider_facture' ],
            'permission_callback' => $gardien_resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture/renvoyer', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'renvoyer_facture' ],
            'permission_callback' => $resp,
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/facture/regenerer', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'regenerer_facture' ],
            'permission_callback' => $tresorier,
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
                'permission_callback' => $gardien_resp,
            ],
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_paiements' ],
                'permission_callback' => $any,
            ],
        ] );

        register_rest_route( self::NS, '/sejours/(?P<id>\d+)/paiements/(?P<pid>\d+)/photo', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'upload_photo_cheque' ],
            'permission_callback' => $gardien_resp,
        ] );
    }

    public function get_current( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour = $this->sejour_repo->find_current();
            if ( ! $sejour ) {
                // Retourner le prochain séjour planifié
                $result = $this->sejour_repo->find_paginated( 'PLANIFIE', 0, 1 );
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
            $result = $this->sejour_repo->find_paginated( $statut, $page, $size, $actif_only, $order, $recherche, $date );
            $result = $this->sejour_service->enrich_list_with_categories( $result );
            $marquables = $this->sejour_repo->find_ids_marquables();
            $result['items'] = array_map(
                fn( $sejour ) => $this->visible( $request, $sejour ) + [ 'marquable' => in_array( (int) $sejour['id'], $marquables, true ) ],
                $result['items']
            );
            return $result;
        } );
    }

    public function create( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour = $this->sejour_service->creer( (array) $request->get_json_params() );
            return new \WP_REST_Response( $sejour, 201 );
        } );
    }

    public function get( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( fn() =>
            $this->visible( $request, $this->sejour_service->get_detail( (int) $request->get_param( 'id' ) ) )
        );
    }

    public function update( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id     = (int) $request->get_param( 'id' );
            $sejour = $this->sejour_service->update_sejour( $id, (array) $request->get_json_params() );
            AuditLog::log( $request, 'sejour.modifier', [ 'sejour_id' => $id ] );
            return $sejour;
        } );
    }

    public function patch_horaires( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $data = (array) $request->get_json_params();
            // Le gardien saisit les horaires, pas le statut du séjour.
            if ( $this->est_restreint( $request ) ) unset( $data['statut'] );
            return $this->sejour_service->update_horaires( (int) $request->get_param( 'id' ), $data );
        } );
    }

    public function patch_personnes( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->sejour_service->update_personnes( (int) $request->get_param( 'id' ), (array) $request->get_json_params() )
        );
    }

    public function add_supplement( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $ligne = $this->supplement_service->ajouter( (int) $request->get_param( 'id' ), (array) $request->get_json_params() );
            return new \WP_REST_Response( $ligne, 201 );
        } );
    }

    public function delete_supplement( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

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
            AuditLog::log( $request, 'sejour.annuler', [ 'sejour_id' => $id, 'numero' => $facture['numero'] ?? null, 'facturation' => $data['facturation'] ] );
            return $facture;
        } );
    }

    public function marquer_en_cours( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id     = (int) $request->get_param( 'id' );
            $sejour = $this->sejour_service->marquer_en_cours( $id );
            AuditLog::log( $request, 'sejour.en_cours', [ 'sejour_id' => $id ] );
            return $this->visible( $request, $sejour );
        } );
    }

    public function terminer_en_cours( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $id     = (int) $request->get_param( 'id' );
            $sejour = $this->sejour_service->terminer_en_cours( $id );
            AuditLog::log( $request, 'sejour.terminer', [ 'sejour_id' => $id ] );
            return $this->visible( $request, $sejour );
        } );
    }

    public function get_lignes( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->facture_service->lignes( (int) $request->get_param( 'id' ) )
        );
    }

    public function generer_facture( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $params        = (array) $request->get_json_params();
            $envoyer_email = (bool) ( $params['envoyer_email'] ?? true );
            $facture       = $this->facture_service->generer( (int) $request->get_param( 'id' ), $envoyer_email );
            return new \WP_REST_Response( $facture, 201 );
        } );
    }

    public function get_facture( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->facture_service->get_by_sejour( (int) $request->get_param( 'id' ) )
        );
    }

    public function invalider_facture( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $sejour_id  = (int) $request->get_param( 'id' );
            // Resp. location et trésorier peuvent réouvrir n'importe quel séjour.
            if ( $this->est_restreint( $request ) ) {
                $sejour = $this->sejour_service->find_or_fail( $sejour_id );
                // Marquer un séjour passé « En cours » ouvre sa checklist, pas la réouverture de sa facture.
                if ( $sejour['statut'] !== 'EN_COURS' || $sejour['date_fin'] < current_time( 'Y-m-d' ) ) {
                    throw new InvalidInputException( "Le gardien ne peut invalider une facture que sur un séjour en cours." );
                }
            }

            $result = $this->facture_service->invalider( $sejour_id );
            AuditLog::log( $request, 'facture.invalider', [ 'sejour_id' => $sejour_id, 'numero' => $result['ancien_numero'] ] );
            return $result;
        } );
    }

    public function renvoyer_facture( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $this->facture_service->renvoyer( (int) $request->get_param( 'id' ) );
            return new \WP_REST_Response( [ 'message' => 'Facture renvoyée.' ], 200 );
        } );
    }

    public function regenerer_facture( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            $facture = $this->facture_service->regenerer( (int) $request->get_param( 'id' ) );
            return new \WP_REST_Response( $facture, 200 );
        } );
    }

    public function add_paiement( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $paiements = $this->paiement_service->enregistrer( (int) $request->get_param( 'id' ), (array) $request->get_json_params() );
            return new \WP_REST_Response( $paiements, 201 );
        } );
    }

    public function get_paiements( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( fn() =>
            $this->paiement_service->list_by_sejour( (int) $request->get_param( 'id' ) )
        );
    }

    public function upload_photo_cheque( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $refus = $this->refus_non_confirme( $request ) ) return $refus;

        return ExceptionHandler::handle( function () use ( $request ) {
            $pid        = (int) $request->get_param( 'pid' );
            $paiements  = $this->paiement_service->list_by_sejour( (int) $request->get_param( 'id' ) );
            if ( ! in_array( $pid, array_map( 'intval', array_column( $paiements, 'id' ) ), true ) ) {
                throw new NotFoundException( "Paiement #$pid introuvable pour ce séjour." );
            }
            $raw        = $request->get_file_params()['photo'] ?? null;
            $max_size   = 5 * 1024 * 1024;
            $valid_mimes = [ 'image/jpeg', 'image/png', 'image/webp' ];

            if ( ! $raw ) {
                throw new InvalidInputException( 'Aucun fichier reçu.' );
            }

            // PHP normalise différemment un seul fichier vs plusieurs (photo[])
            $list = isset( $raw['name'] ) && is_array( $raw['name'] )
                ? array_map( fn( $i ) => [
                    'tmp_name' => $raw['tmp_name'][ $i ],
                    'error'    => $raw['error'][ $i ],
                    'size'     => $raw['size'][ $i ],
                  ], array_keys( $raw['name'] ) )
                : [ $raw ];

            $finfo      = new \finfo( FILEINFO_MIME_TYPE );
            $files_data = [];
            foreach ( $list as $file ) {
                if ( ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
                    throw new InvalidInputException( "Erreur lors de l'envoi d'un fichier." );
                }
                if ( ( $file['size'] ?? 0 ) > $max_size ) {
                    throw new InvalidInputException( 'Fichier trop volumineux (5 Mo maximum).' );
                }
                $mime = $finfo->file( $file['tmp_name'] );
                if ( ! in_array( $mime, $valid_mimes, true ) ) {
                    throw new InvalidInputException( 'Type de fichier invalide. JPG, PNG ou WebP uniquement.' );
                }
                $files_data[] = [
                    'content' => file_get_contents( $file['tmp_name'] ),
                    'mime'    => $mime,
                ];
            }

            $this->paiement_service->attacher_photos( $pid, $files_data );
            return new \WP_REST_Response( [ 'message' => 'Photos enregistrées.' ], 200 );
        } );
    }

    /** Ni resp. location ni trésorier : accès limité tant que la réservation n'est pas confirmée. */
    private function est_restreint( \WP_REST_Request $request ): bool {
        $roles = (array) $request->get_param( '_jwt_user_roles' );
        return ! array_intersect( $roles, [ 'locagest_resp_location', 'locagest_tresorier' ] );
    }

    private function visible( \WP_REST_Request $request, array $sejour ): array {
        return $this->est_restreint( $request ) ? $this->sejour_service->masquer_non_confirme( $sejour ) : $sejour;
    }

    private function refus_non_confirme( \WP_REST_Request $request ): ?\WP_REST_Response {
        if ( ! $this->est_restreint( $request ) ) return null;

        $sejour = $this->sejour_repo->find_by_id( (int) $request->get_param( 'id' ) );
        if ( ! SejourService::jamais_confirme( $sejour ?? [] ) ) return null;

        return new \WP_REST_Response( [ 'code' => 'locagest_error', 'message' => "La réservation n'est pas encore confirmée." ], 403 );
    }
}
