<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Repository\ConfigSiteRepository;

class EmailService {

    public function __construct( private readonly ConfigSiteRepository $config_repo ) {}

    /**
     * Envoie la facture par email au locataire + copie au resp. location.
     */
    public function envoyer_facture( array $facture, string $pdf_content, string $numero ): bool {
        $to      = $facture['locataire_email_snapshot'];
        $cc      = $this->config_repo->get( 'email_resp_location' ) ?? '';
        $type    = match ( $facture['type'] ?? 'FACTURE' ) { 'AVOIR' => 'Avoir', 'ACOMPTE' => "Facture d'acompte", 'COMPLEMENT' => 'Facture complémentaire', default => 'Facture' };
        $subject = "[UCJG Salm] {$type} {$numero}";
        $message = $this->build_message( $facture, $numero );

        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
        if ( is_email( $cc ) ) $headers[] = "Cc: $cc";

        // PDF joint depuis la mémoire : aucune copie en clair sur le disque.
        $joindre = static function ( $mailer ) use ( $pdf_content, $numero ): void {
            $mailer->addStringAttachment( $pdf_content, "Facture-{$numero}.pdf", 'base64', 'application/pdf' );
        };
        add_action( 'phpmailer_init', $joindre );
        $envoye = (bool) wp_mail( $to, $subject, $message, $headers );
        // Sinon la pièce jointe suivrait les e-mails envoyés ensuite.
        remove_action( 'phpmailer_init', $joindre );
        return $envoye;
    }

    /** Message simple (planning des gardes) ; sans adresse valable, rien n'est envoyé. */
    public function envoyer_message( string $to, string $sujet, string $texte ): bool {
        if ( ! is_email( $to ) ) return false;
        $titre = htmlspecialchars( $sujet );
        $corps = htmlspecialchars( $texte );
        $html  = "<!DOCTYPE html><html lang=\"fr\"><head><meta charset=\"UTF-8\"><title>$titre</title></head>"
            . "<body><p>Bonjour,</p><p>$corps</p><p>UCJG Salm – LocaGest</p></body></html>";
        return (bool) wp_mail( $to, "[UCJG Salm] $sujet", $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
    }

    /** Lien de paiement par carte proposé au locataire. */
    public function envoyer_lien_paiement( string $to, string $libelle, float $montant, string $url ): bool {
        $libelle = htmlspecialchars( $libelle, ENT_QUOTES, 'UTF-8' );
        $url     = htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
        $somme   = number_format( $montant, 2, ',', ' ' );
        $assoc   = htmlspecialchars( (string) ( $this->config_repo->get( 'nom_association' ) ?? 'UCJG Salm' ), ENT_QUOTES, 'UTF-8' );
        $message = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Paiement par carte</title></head><body>'
            . "<p>Bonjour,</p><p>Vous pouvez payer par carte bancaire <strong>$somme €</strong> ($libelle) :</p>"
            . "<p><a href=\"$url\">Payer par carte bancaire</a></p><p>Cordialement,<br>$assoc</p></body></html>";
        return (bool) wp_mail( $to, '[UCJG Salm] Paiement par carte', $message, [ 'Content-Type: text/html; charset=UTF-8' ] );
    }

    /** Paiement par carte à contrôler : reçu sur un séjour annulé, en correction, ou en trop. */
    public function alerter_tresorier( string $libelle, float $montant, string $motif ): void {
        $adresses = get_users( [ 'role' => 'locagest_tresorier', 'fields' => 'user_email' ] );
        if ( ! $adresses ) {
            error_log( '[LocaGest][WARN] Paiement par carte à vérifier, mais aucun trésorier à prévenir : ' . $motif . ' (' . $libelle . ')' );
            return;
        }

        $libelle = htmlspecialchars( $libelle, ENT_QUOTES, 'UTF-8' );
        $somme   = number_format( $montant, 2, ',', ' ' );
        $envoye = wp_mail(
            $adresses,
            '[UCJG Salm] Paiement par carte à vérifier',
            '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Paiement à vérifier</title></head><body>'
            . "<p>Un paiement par carte de <strong>$somme €</strong> a été reçu $motif ($libelle).</p>"
            . '<p>Il est enregistré dans LocaGest. Vérifiez s\'il faut le rembourser.</p></body></html>',
            [ 'Content-Type: text/html; charset=UTF-8' ]
        );
        if ( ! $envoye ) error_log( '[LocaGest][WARN] Alerte au trésorier non envoyée : ' . $motif . ' (' . $libelle . ')' );
    }

    /** Un gardien a saisi un item hors catalogue : l'administrateur et le trésorier en sont informés. */
    public function alerter_item_ajoute( array $sejour, string $libelle, float $montant ): void {
        $adresses = get_users( [ 'role__in' => [ 'locagest_administrateur', 'locagest_tresorier' ], 'fields' => 'user_email' ] );
        if ( ! $adresses ) {
            error_log( '[LocaGest][WARN] Item facturable ajouté, mais aucun administrateur ni trésorier à prévenir.' );
            return;
        }

        $libelle = htmlspecialchars( $libelle, ENT_QUOTES, 'UTF-8' );
        $somme   = number_format( $montant, 2, ',', ' ' );
        $debut   = date( 'd/m/Y', strtotime( $sejour['date_debut'] ) );
        $fin     = date( 'd/m/Y', strtotime( $sejour['date_fin'] ) );
        $envoye  = wp_mail(
            $adresses,
            '[UCJG Salm] Un item facturable a été ajouté',
            '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Item facturable ajouté</title></head><body>'
            . "<p>Bonjour,</p><p>Un item facturable a été ajouté au séjour du $debut au $fin :</p>"
            . "<p><strong>$libelle</strong> : $somme €</p><p>UCJG Salm – LocaGest</p></body></html>",
            [ 'Content-Type: text/html; charset=UTF-8' ]
        );
        if ( ! $envoye ) error_log( '[LocaGest][WARN] Alerte « item facturable ajouté » non envoyée.' );
    }

    private function build_message( array $facture, string $numero ): string {
        $numero = htmlspecialchars( $numero );
        $assoc = htmlspecialchars( $facture['nom_association_snapshot'] );
        $nom   = htmlspecialchars( $facture['locataire_nom_snapshot'] );
        $total = number_format( (float) $facture['montant_total'], 2, ',', ' ' );
        $iban  = htmlspecialchars( $facture['iban_snapshot'] );
        $statut  = $facture['statut'] ?? '';
        $type    = match ( $facture['type'] ?? 'FACTURE' ) { 'AVOIR' => 'avoir', 'ACOMPTE' => "facture d'acompte", 'COMPLEMENT' => 'facture complémentaire', default => 'facture' };
        $solde   = $statut === 'PAYEE' && ( $facture['type'] ?? '' ) !== 'AVOIR' ? ' Elle est réglée, merci.' : '';
        $virement = $statut === 'PAYEE' || ( $facture['type'] ?? '' ) === 'AVOIR' ? '' : "<p>Pour le règlement par virement, l'IBAN est : <strong>$iban</strong></p>";
        if ( ! empty( $facture['lien_paiement'] ) ) {
            $lien      = htmlspecialchars( $facture['lien_paiement'], ENT_QUOTES, 'UTF-8' );
            $virement .= "<p><a href=\"$lien\">Payer par carte bancaire</a></p>";
        }
        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Facture $numero</title>
</head>
<body>
<p>Bonjour $nom,</p>
<p>Veuillez trouver ci-joint votre $type <strong>$numero</strong> d'un montant de <strong>$total €</strong>.$solde</p>
$virement
<p>Cordialement,<br>$assoc</p>
</body>
</html>
HTML;
    }
}
