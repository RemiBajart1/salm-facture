<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Exceptions\LocagestException;
use Locagest\Utils\Texte;

/**
 * Signalement d'un bug depuis l'application : l'issue GitHub est créée par un compte technique,
 * l'utilisateur n'a pas besoin de compte GitHub. Le dépôt pouvant être public, rien
 * d'identifiant n'est envoyé (ni nom, ni login, ni e-mail).
 */
class SignalementService {

    private const MAX_TEXTE    = 2000;
    private const MAX_PAR_HEURE = 5;

    private const PROFILS = [
        'locagest_gardien'        => 'Gardien',
        'locagest_resp_location'  => 'Responsable location',
        'locagest_tresorier'      => 'Trésorier',
        'locagest_administrateur' => 'Administrateur',
    ];

    /** Motifs refusés : ce sont les données personnelles reconnaissables. Un nom ne l'est pas. */
    private const DONNEES_PERSONNELLES = [
        'une adresse e-mail'   => '/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u',
        'un numéro de téléphone' => '/(?<!\d)(?:(?:\+|00)33[ .-]?|0)[1-9](?:[ .-]?\d{2}){4}(?!\d)/',
        'un IBAN'              => '/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){3,7}(?: ?[A-Z0-9]{1,3})?\b/i',
    ];

    public function __construct(
        private readonly string $jeton,
        private readonly string $depot,
    ) {}

    /** Instance réglée par wp-config.php ; sans réglage, le signalement est désactivé. */
    public static function depuis_config(): self {
        return new self(
            defined( 'LOCAGEST_GITHUB_TOKEN' ) ? (string) LOCAGEST_GITHUB_TOKEN : '',
            defined( 'LOCAGEST_GITHUB_REPO' ) ? (string) LOCAGEST_GITHUB_REPO : '',
        );
    }

    public function est_configure(): bool {
        return $this->jeton !== '' && $this->depot !== '';
    }

    /**
     * @param array<string, mixed> $saisie
     * @param string[]             $roles
     * @return array{numero: int}
     */
    public function creer( array $saisie, int $user_id, array $roles, string $navigateur ): array {
        if ( ! $this->est_configure() ) {
            throw new LocagestException( "Le signalement n'est pas activé sur ce site.", 503 );
        }
        if ( ( $saisie['confirmation'] ?? null ) !== true ) {
            throw new InvalidInputException( "Confirmez que votre texte ne contient aucune donnée personnelle." );
        }
        $etapes  = $this->texte( $saisie['etapes'] ?? null, 'Ce que vous faisiez' );
        $constate = $this->texte( $saisie['constate'] ?? null, "Ce qui s'est passé" );
        $attendu = $this->texte( $saisie['attendu'] ?? null, 'Ce qui aurait dû se passer' );
        $page    = $this->page( $saisie['page'] ?? null );

        $compteur = 'locagest_signalement_' . $user_id;
        $envois   = (int) get_transient( $compteur );
        if ( $envois >= self::MAX_PAR_HEURE ) {
            throw new LocagestException( 'Trop de signalements en peu de temps. Réessayez dans une heure.', 429 );
        }
        $profils = implode( ', ', array_values( array_intersect_key( self::PROFILS, array_flip( $roles ) ) ) );
        $corps   = implode( "\n\n", [
            "_Signalement envoyé depuis l'application._",
            '### Environnement' . "\n" . $this->bloc( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
            '### Profil' . "\n" . $profils,
            '### Compte' . "\n" . "Utilisateur n° $user_id",
            '### Page' . "\n" . $this->bloc( $page ),
            '### Date et heure' . "\n" . wp_date( 'd/m/Y H:i' ),
            '### Navigateur' . "\n" . $this->bloc( mb_substr( $navigateur, 0, 300 ) ),
            '### Étapes' . "\n" . $this->bloc( $etapes ),
            '### Comportement constaté' . "\n" . $this->bloc( $constate ),
            '### Comportement attendu' . "\n" . $this->bloc( $attendu ),
        ] );
        $resume = $this->neutraliser( (string) preg_replace( '/\s+/u', ' ', $constate ) );

        // Place réservée avant l'appel, qui peut durer : des envois simultanés ne passent pas tous.
        set_transient( $compteur, $envois + 1, HOUR_IN_SECONDS );
        try {
            $numero = $this->publier( '[Bug] ' . mb_strimwidth( $resume, 0, 70, '…' ), $corps );
        } catch ( LocagestException $e ) {
            // Une panne de GitHub ne consomme pas le quota.
            set_transient( $compteur, $envois, HOUR_IN_SECONDS );
            throw $e;
        }

        return [ 'numero' => $numero ];
    }

    private function texte( mixed $valeur, string $champ ): string {
        $texte = Texte::nettoyer( $valeur, self::MAX_TEXTE, $champ, true );
        foreach ( self::DONNEES_PERSONNELLES as $nature => $motif ) {
            if ( preg_match( $motif, $texte ) ) {
                throw new InvalidInputException( "$champ : retirez $nature. Aucune donnée personnelle ne doit être envoyée." );
            }
        }
        return $texte;
    }

    /** Ajoutée par l'application : l'utilisateur ne peut pas la corriger, elle n'est donc jamais un motif de refus. */
    private function page( mixed $valeur ): string {
        // Détection sur la valeur entière et décodée : ni « %40 » ni la coupe ne doivent masquer une adresse.
        $page = is_string( $valeur ) ? $valeur : '';
        foreach ( self::DONNEES_PERSONNELLES as $motif ) {
            if ( preg_match( $motif, urldecode( $page ) ) ) return 'non transmise';
        }
        return Texte::nettoyer( mb_substr( $page, 0, 200 ), 200, 'Page' );
    }

    /**
     * « @ » mentionnerait un compte, et « @claude » lancerait l'automate du dépôt
     * (.github/workflows/claude.yml) avec un texte saisi par un utilisateur.
     */
    private function neutraliser( string $texte ): string {
        return str_replace( [ '@', '`' ], [ '(at)', "'" ], $texte );
    }

    /** Bloc de code : ni liens, ni images, ni HTML interprétés par GitHub. */
    private function bloc( string $texte ): string {
        return "```text\n" . $this->neutraliser( $texte ) . "\n```";
    }

    private function publier( string $titre, string $corps ): int {
        $reponse = wp_remote_post( "https://api.github.com/repos/{$this->depot}/issues", [
            'timeout' => 15,
            'headers' => [
                'Authorization'        => 'Bearer ' . $this->jeton,
                'Accept'               => 'application/vnd.github+json',
                'Content-Type'         => 'application/json',
                'User-Agent'           => 'LocaGest',
                'X-GitHub-Api-Version' => '2022-11-28',
            ],
            'body'    => wp_json_encode( [ 'title' => $titre, 'body' => $corps, 'labels' => [ 'bug' ] ] ),
        ] );

        $statut = is_wp_error( $reponse ) ? 0 : (int) wp_remote_retrieve_response_code( $reponse );
        $numero = $statut === 201 ? (int) ( json_decode( wp_remote_retrieve_body( $reponse ), true )['number'] ?? 0 ) : 0;
        if ( ! $numero ) {
            // Le jeton expiré ou révoqué se voit ici (401) ; il n'est jamais écrit dans le journal.
            error_log( "[LocaGest][ERROR] Signalement refusé par GitHub, statut $statut" );
            throw new LocagestException( "Le signalement n'a pas pu être envoyé. Prévenez le responsable du site.", 502 );
        }
        return $numero;
    }
}
