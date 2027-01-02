<?php

declare(strict_types=1);

namespace Locagest\Service;

use Dompdf\Dompdf;
use Dompdf\Options;

class PdfService {

    /** @param array $periode { date_debut, date_fin, nb_nuits } figée sur le document */
    public function generer( array $facture, array $periode, array $lignes, array $paiements ): string {
        $options = new Options();
        $options->set( 'isHtml5ParserEnabled', true );
        $options->set( 'isRemoteEnabled', false );
        $options->set( 'defaultFont', 'DejaVu Sans' );
        $dompdf = new Dompdf( $options );
        $dompdf->loadHtml( $this->render_html( $facture, $periode, $lignes, $paiements ), 'UTF-8' );
        $dompdf->setPaper( 'A4', 'portrait' );
        $dompdf->render();
        return $dompdf->output();
    }

    private function render_html( array $facture, array $periode_figee, array $lignes, array $paiements ): string {
        $assoc      = esc( $facture['nom_association_snapshot'] );
        $adresse    = nl2br( esc( $facture['adresse_facturation_snapshot'] ) );
        $iban       = esc( $facture['iban_snapshot'] );
        $siret      = esc( $facture['siret_snapshot'] ?? '' );
        $telephone  = esc( $facture['telephone_snapshot'] ?? '' );
        $numero     = esc( $facture['numero'] );
        $type       = $facture['type'] ?? 'FACTURE';
        $avoir      = $type === 'AVOIR';
        $titre      = match ( $type ) { 'AVOIR' => 'Avoir', 'ACOMPTE' => "Facture d'acompte", 'COMPLEMENT' => 'Facture complémentaire', default => 'Facture' };
        $reference  = $this->render_reference( $facture, $type );
        $tva        = esc( $facture['mention_tva_snapshot'] ?? '' );
        $date_em    = $facture['date_emission'] ? date( 'd/m/Y', strtotime( $facture['date_emission'] ) ) : date( 'd/m/Y' );
        $date_ech   = ! empty( $facture['date_echeance'] ) ? date( 'd/m/Y', strtotime( $facture['date_echeance'] ) ) : '';

        $loc_nom      = esc( $facture['locataire_nom_snapshot'] );
        $loc_email    = esc( $facture['locataire_email_snapshot'] );
        $loc_adresse  = nl2br( esc( $facture['locataire_adresse_snapshot'] ) );

        $accueil = empty( $facture['accueil_snapshot'] ) ? ''
            : '<p>Vous avez été accueilli par ' . esc( $facture['accueil_snapshot'] ) . '.</p>';

        $periode = '';
        if ( ! empty( $periode_figee['date_debut'] ) ) {
            $debut    = date( 'd/m/Y', strtotime( $periode_figee['date_debut'] ) );
            $fin      = date( 'd/m/Y', strtotime( $periode_figee['date_fin'] ) );
            $nb_nuits = (int) $periode_figee['nb_nuits'];
            $periode  = $nb_nuits === 0 ? "Le $debut (journée sans nuitée)" : "Du $debut au $fin ($nb_nuits nuit(s))";
        }

        $lignes_html = '';
        foreach ( $lignes as $ligne ) {
            $classe      = strtolower( $ligne['type_ligne'] );
            $libelle     = esc( $ligne['libelle'] );
            $quantite    = esc( (string) (float) $ligne['quantite'] );
            $prix_unit   = number_format( (float) $ligne['prix_unitaire'], 2, ',', ' ' );
            $prix_total  = number_format( (float) $ligne['prix_total'], 2, ',', ' ' );
            $lignes_html .= "<tr class=\"ligne-{$classe}\">
                <td>{$libelle}</td>
                <td class=\"right\">{$quantite}</td>
                <td class=\"right\">{$prix_unit} €</td>
                <td class=\"right\">{$prix_total} €</td>
            </tr>";
        }

        $total = number_format( (float) $facture['montant_total'], 2, ',', ' ' );

        $payee         = ( $facture['statut'] ?? '' ) === 'PAYEE';
        $libelle_total = $avoir ? 'Net à créditer' : ( $payee || $paiements ? 'Total' : 'Total à régler' );
        $reglements    = $this->render_reglements( $facture, $paiements, $iban, $date_ech )
            . LienPaiement::encadre( $facture['paiement_cb'] ?? null );
        // Plus d'échéance à afficher sur un avoir ni sur une facture réglée.
        if ( $avoir || $payee ) $date_ech = '';

        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>$titre $numero</title>
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1a1a1a; margin: 0; padding: 0; }
  .page { padding: 30px 40px; }
  .header { display: table; width: 100%; margin-bottom: 24px; }
  .header-left { display: table-cell; vertical-align: top; width: 55%; }
  .header-right { display: table-cell; vertical-align: top; text-align: right; }
  h1 { font-size: 22pt; color: #003366; margin: 0 0 4px 0; }
  .assoc-name { font-size: 13pt; font-weight: bold; color: #003366; }
  .adresse { font-size: 9pt; color: #555; }
  .facture-meta { background: #003366; color: white; padding: 10px 16px; border-radius: 4px; display: inline-block; margin-bottom: 20px; }
  .facture-meta .numero { font-size: 14pt; font-weight: bold; }
  .section-title { font-size: 10pt; font-weight: bold; color: #003366; border-bottom: 1px solid #003366; padding-bottom: 3px; margin: 18px 0 8px 0; text-transform: uppercase; letter-spacing: 0.05em; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
  th { background: #003366; color: white; padding: 6px 10px; text-align: left; font-size: 9pt; }
  td { padding: 5px 10px; border-bottom: 1px solid #e0e0e0; font-size: 9pt; }
  .right { text-align: right; }
  tr.ligne-hebergement td { background: #f0f4ff; }
  tr.total td { font-weight: bold; background: #e8f0fe; font-size: 11pt; border-top: 2px solid #003366; }
  .iban-box { background: #f9f9f9; border: 1px solid #ccc; padding: 10px 16px; border-radius: 4px; margin-top: 12px; font-size: 9pt; }
  .footer { margin-top: 30px; font-size: 8pt; color: #555; text-align: center; border-top: 1px solid #ddd; padding-top: 8px; }
</style>
</head>
<body>
<div class="page">
  <div class="header">
    <div class="header-left">
      <div class="assoc-name">$assoc</div>
      <div class="adresse">$adresse</div>
      {$this->render_coord_line( $siret, $telephone )}
    </div>
    <div class="header-right">
      <div class="facture-meta">
        <div class="numero">$titre $numero</div>
        <div style="font-size:9pt;">$reference</div>
        <div style="font-size:9pt;">Date d'émission : $date_em</div>
        {$this->render_echeance_line( $date_ech )}
      </div>
    </div>
  </div>

  <div class="section-title">Locataire</div>
  <table>
    <tr><td style="width:30%;color:#555;">Nom</td><td>$loc_nom</td></tr>
    <tr><td style="color:#555;">Email</td><td>$loc_email</td></tr>
    <tr><td style="color:#555;">Adresse</td><td>$loc_adresse</td></tr>
  </table>

  <div class="section-title">Séjour</div>
  <table>
    <tr><td style="width:30%;color:#555;">Période</td><td>$periode</td></tr>
  </table>
  $accueil

  <div class="section-title">Détail</div>
  <table>
    <thead>
      <tr>
        <th scope="col">Désignation</th>
        <th scope="col" class="right">Qté</th>
        <th scope="col" class="right">P.U.</th>
        <th scope="col" class="right">Total</th>
      </tr>
    </thead>
    <tbody>
      $lignes_html
    </tbody>
    <tfoot>
      <tr class="total">
        <td colspan="3">$libelle_total</td>
        <td class="right">$total €</td>
      </tr>
    </tfoot>
  </table>

  <p>$tva</p>
  $reglements

  <div class="footer">$assoc — Document généré automatiquement par LocaGest</div>
</div>
</body>
</html>
HTML;
    }

    private function render_coord_line( string $siret, string $telephone ): string {
        $parts = [];
        if ( $siret )     $parts[] = "SIRET : $siret";
        if ( $telephone ) $parts[] = "Tél : $telephone";
        if ( empty( $parts ) ) return '';
        $text = implode( ' · ', $parts );
        return "<div class=\"adresse\" style=\"margin-top:2px;\">$text</div>";
    }

    /** Lien obligatoire avec la facture d'origine. */
    private function render_reference( array $facture, string $type ): string {
        if ( empty( $facture['origine_numero'] ) ) return '';
        // Le numéro ne doit pas se couper à son trait d'union.
        $origine = '<span style="white-space:nowrap;">' . esc( $facture['origine_numero'] ) . '</span>';
        $date    = date( 'd/m/Y', strtotime( $facture['origine_date'] ) );
        return match ( $type ) {
            'AVOIR'      => "Avoir sur facture n° $origine du $date",
            'COMPLEMENT' => "Complément à la facture n° $origine du $date",
            default      => "Annule et remplace la facture $origine du $date",
        };
    }

    private function render_reglements( array $facture, array $paiements, string $iban, string $date_ech ): string {
        $avoir  = ( $facture['type'] ?? '' ) === 'AVOIR';
        $payee  = ( $facture['statut'] ?? '' ) === 'PAYEE';
        $lignes = '';
        $total  = 0.0;
        foreach ( $paiements as $p ) {
            $mode = match ( $p['mode'] ) { 'CHEQUE' => 'Chèque', 'VIREMENT' => 'Virement', 'CB' => 'Paiement CB', default => 'Espèces' };
            $date = date( 'd/m/Y', strtotime( $p['date_paiement'] ) );
            $ref  = esc( (string) ( $p['reference'] ?? '' ) );
            // Sur une facture, un remboursement se lit en négatif ; sur l'avoir, il est son objet.
            $rendu   = (float) $p['montant'] < 0;
            if ( $rendu && ! $avoir ) $mode = "Remboursement ($mode)";
            if ( ( $p['type'] ?? '' ) === 'ACOMPTE' ) $mode = "Acompte ($mode)";
            $montant = number_format( $avoir ? abs( (float) $p['montant'] ) : (float) $p['montant'], 2, ',', ' ' );
            $total  += (float) $p['montant'];
            $lignes .= "<tr><td>$mode</td><td>$date</td><td>$ref</td><td class=\"right\">$montant €</td></tr>";
        }
        $titre   = $avoir ? 'Remboursement' : ( $payee ? 'Facture acquittée' : 'Paiements reçus' );
        $tableau = $lignes === '' ? '' : "<div class=\"section-title\">$titre</div>
            <table><thead><tr><th scope=\"col\">Mode</th><th scope=\"col\">Date</th><th scope=\"col\">Référence</th><th scope=\"col\" class=\"right\">Montant</th></tr></thead>
            <tbody>$lignes</tbody></table>";
        if ( $avoir || $payee ) return $tableau;

        $reste   = number_format( max( 0, (float) $facture['montant_total'] - $total ), 2, ',', ' ' );
        $echeance = $this->render_echeance_box( $date_ech );
        // Un remplacement ou un complément se règle selon ce qui reste dû sur le séjour.
        $solde   = $lignes === '' || ( $facture['type'] ?? '' ) === 'COMPLEMENT' ? '' : "<p><strong>Solde restant : $reste €</strong></p>";
        return $tableau . $solde . "<div class=\"iban-box\"><strong>Règlement par virement :</strong> IBAN $iban $echeance</div>";
    }

    private function render_echeance_line( string $date_ech ): string {
        if ( ! $date_ech ) return '';
        return "<div style=\"font-size:8pt;margin-top:4px;\">Échéance : $date_ech</div>";
    }

    private function render_echeance_box( string $date_ech ): string {
        if ( ! $date_ech ) return '';
        return "<br><strong>Date d'échéance :</strong> $date_ech";
    }
}

function esc( string $s ): string {
    return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
