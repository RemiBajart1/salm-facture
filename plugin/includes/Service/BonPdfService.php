<?php

declare(strict_types=1);

namespace Locagest\Service;

use Locagest\Utils\Coordonnees;
use Dompdf\Dompdf;
use Dompdf\Options;

/** Mise en page du bon de réservation ; les textes libres viennent de la configuration. */
class BonPdfService {

    public function generer( array $contenu ): string {
        $options = new Options();
        $options->set( 'isHtml5ParserEnabled', true );
        $options->set( 'isRemoteEnabled', false );
        $options->set( 'defaultFont', 'DejaVu Sans' );
        $dompdf = new Dompdf( $options );
        $dompdf->loadHtml( $this->render_html( $contenu ), 'UTF-8' );
        $dompdf->setPaper( 'A4', 'portrait' );
        $dompdf->render();
        return $dompdf->output();
    }

    public function render_html( array $contenu ): string {
        $sejour = $contenu['sejour'];
        $config = $contenu['config'];

        $assoc        = $this->texte( $config['nom_association'] ?? '' );
        $adresse      = $this->texte( $config['adresse_facturation'] ?? '' );
        $iban         = $this->texte( $config['iban'] ?? '' );
        $introduction = $this->texte( $config['bon_introduction'] ?? '' );
        $conditions   = $this->texte( $config['bon_conditions'] ?? '' );
        $pied         = $this->texte( $config['bon_pied'] ?? '' );
        $numero       = $this->texte( $contenu['numero'] );
        $genere_le    = date( 'd/m/Y à H:i', strtotime( $contenu['date_generation'] ) );
        $arrivee      = $this->date_heure( $sejour['date_debut'], $sejour['heure_arrivee_prevue'] ?? null );
        $depart       = $this->date_heure( $sejour['date_fin'], $sejour['heure_depart_prevu'] ?? null );
        $nb_nuits     = (int) $sejour['nb_nuits'];
        $duree        = $nb_nuits === 0 ? 'Journée, sans nuitée' : "$nb_nuits nuit(s)";
        $unite        = $nb_nuits === 0 ? 'jour' : 'nuit';
        // Journée : ni énergie ni taxe de séjour
        $libelle_total = $nb_nuits === 0 ? 'Total estimé' : 'Total estimé (taxe de séjour comprise)';
        $mention       = $nb_nuits === 0
            ? 'La facture finale tient compte des effectifs réels.'
            : "Estimation établie en considérant les {$contenu['nb_personnes']} personnes prévues avec nuitée comme des adultes pour la taxe de séjour. La facture finale tient compte des effectifs réels.";

        $locataire = '';
        foreach ( [
            'Groupe'    => $sejour['nom_groupe'] ?? '',
            'Nom'       => $sejour['locataire_nom_snapshot'] ?? '',
            'Email'     => $sejour['locataire_email_snapshot'] ?? '',
            'Téléphone' => $sejour['locataire_telephone_snapshot'] ?? '',
            'Adresse'   => Coordonnees::adresse_complete( $sejour['locataire_adresse_snapshot'] ?? '', $sejour['locataire_code_postal_snapshot'] ?? '', $sejour['locataire_ville_snapshot'] ?? '' ),
            'Objet'     => $sejour['objet_sejour'] ?? '',
        ] as $label => $valeur ) {
            if ( (string) $valeur !== '' ) {
                $locataire .= "<tr><td class=\"label\">$label</td><td>{$this->texte( (string) $valeur )}</td></tr>";
            }
        }

        $tarifs = '';
        foreach ( $sejour['categories'] as $cat ) {
            $tarifs .= "<tr><td>{$this->texte( $cat['nom_snapshot'] )}</td>"
                . "<td class=\"right\">{$this->euros( $cat['prix_nuit_snapshot'] )} / $unite</td>"
                . '<td class="right">' . (int) $cat['nb_previsionnel'] . ' prévu(s)</td></tr>';
        }

        $lignes = '';
        foreach ( $contenu['lignes'] as $ligne ) {
            $lignes .= "<tr><td>{$this->texte( $ligne['libelle'] )}</td><td class=\"right\">{$this->euros( $ligne['prix_total'] )}</td></tr>";
        }

        $particularites = ( $sejour['options_presaisies'] ?? '' ) !== ''
            ? '<div class="titre">Particularités</div><p>' . $this->texte( (string) $sejour['options_presaisies'] ) . '</p>'
            : '';

        $virement   = ( $iban !== '' ? "<p>IBAN pour le virement : $iban</p>" : '' )
            . LienPaiement::encadre( $contenu['paiement_cb'] ?? null );
        $conditions = $conditions !== '' ? "<div class=\"titre\">Conditions</div><p>$conditions</p>" : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Bon de réservation $numero</title>
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1a1a1a; }
  h1 { font-size: 18pt; color: #003366; margin: 14px 0 2px 0; }
  .titre { font-weight: bold; color: #003366; border-bottom: 1px solid #003366; margin: 16px 0 6px 0; text-transform: uppercase; }
  table { width: 100%; border-collapse: collapse; }
  td { padding: 4px 8px; border-bottom: 1px solid #e0e0e0; font-size: 9pt; }
  .label { width: 30%; color: #555; }
  .right { text-align: right; }
  .total td { font-weight: bold; background: #e8f0fe; }
  .pied { margin-top: 24px; font-size: 8pt; color: #666; text-align: center; }
</style>
</head>
<body>
  <div><strong>$assoc</strong><br>$adresse</div>
  <h1>Bon de réservation $numero</h1>
  <div>Établi le $genere_le</div>
  <p>$introduction</p>

  <div class="titre">Séjour</div>
  <table>
    <tr><td class="label">Arrivée</td><td>$arrivee</td></tr>
    <tr><td class="label">Départ</td><td>$depart</td></tr>
    <tr><td class="label">Durée</td><td>$duree</td></tr>
  </table>

  <div class="titre">Locataire</div>
  <table>$locataire</table>

  <div class="titre">Tarifs appliqués</div>
  <table>$tarifs</table>
  $particularites

  <div class="titre">Estimation</div>
  <table>
    $lignes
    <tr class="total"><td>$libelle_total</td><td class="right">{$this->euros( $contenu['total_estime'] )}</td></tr>
    <tr class="total"><td>Acompte à verser</td><td class="right">{$this->euros( $contenu['acompte'] )}</td></tr>
  </table>
  <p>$mention</p>
  $virement
  $conditions
  <div class="pied">$pied</div>
</body>
</html>
HTML;
    }

    private function texte( string $valeur ): string {
        return nl2br( htmlspecialchars( $valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
    }

    private function euros( float|string $montant ): string {
        return number_format( (float) $montant, 2, ',', ' ' ) . ' €';
    }

    private function date_heure( string $date, ?string $heure ): string {
        $texte = date( 'd/m/Y', strtotime( $date ) );
        return $heure ? $texte . ' à ' . substr( $heure, 0, 5 ) : $texte;
    }
}
