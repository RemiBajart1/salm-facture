<?php

declare(strict_types=1);

namespace Locagest\Api;

use Locagest\Repository\HelloAssoConfigRepository;
use Locagest\Service\HelloAssoClient;
use Locagest\Utils\Crypto;
use Locagest\Utils\ExceptionHandler;
use Locagest\Utils\Exceptions\InvalidInputException;

class HelloAssoController {

    private const NS = 'locagest/v1';

    public function __construct(
        private readonly HelloAssoConfigRepository $config_repo,
        private readonly HelloAssoClient           $client,
    ) {}

    public function register_routes(): void {
        $acces = Auth::require_role( 'locagest_tresorier', 'locagest_administrateur' );

        register_rest_route( self::NS, '/admin/helloasso', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'lire' ],
                'permission_callback' => $acces,
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [ $this, 'enregistrer' ],
                'permission_callback' => $acces,
            ],
        ] );
    }

    public function lire(): \WP_REST_Response {
        return ExceptionHandler::handle( fn() => $this->etat() );
    }

    /** Un secret vide conserve celui déjà enregistré. */
    public function enregistrer( \WP_REST_Request $request ): \WP_REST_Response {
        return ExceptionHandler::handle( function () use ( $request ) {
            Crypto::exiger_cle();
            $corps        = (array) $request->get_json_params();
            $organisation = trim( (string) ( $corps['organisation'] ?? '' ) );
            $client_id    = trim( (string) ( $corps['client_id'] ?? '' ) );
            $secret       = trim( (string) ( $corps['client_secret'] ?? '' ) );

            // Le nom de l'association entre dans l'adresse des appels à HelloAsso.
            if ( ! preg_match( '/^[A-Za-z0-9_-]{1,100}$/', $organisation ) ) {
                throw new InvalidInputException( "Identifiant de l'association : lettres, chiffres et tirets uniquement." );
            }
            if ( $client_id === '' ) throw new InvalidInputException( 'Le client_id est obligatoire.' );
            if ( $secret === '' && $client_id === $this->config_repo->lire()['client_id'] ) {
                $secret = $this->config_repo->secret();
            }
            if ( $secret === '' ) throw new InvalidInputException( 'Le client_secret est obligatoire.' );

            $this->client->verifier_identifiants( $client_id, $secret );
            $this->config_repo->enregistrer( $organisation, $client_id, $secret );
            return $this->etat();
        } );
    }

    private function etat(): array {
        return $this->config_repo->lire() + [ 'bac_a_sable' => HelloAssoClient::est_bac_a_sable() ];
    }
}
