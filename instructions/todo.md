# TODO — LocaGest

## Bugs à corriger


##  Charte graphique  
  - Revoie les couleurs du frontend pour s'adapter à la charte graphique 
  - La facture doit avoir même thème que le reste du site (logo, couleurs, typo... ) : 
  - [logo salm.svg](maquettes/charte_graphique/logo_salm.svg) : utiliser ce logo vectoriel pour la facture et le site (en remplacement du logo actuel en PNG)
  - [charte graphique YMCA.pdf](maquettes/charte_graphique/charte_graphique_YMCA.pdf) : se baser sur ce document pour les couleurs du thème du site et de la facture(bleu foncé, bleu clair, vert, orange)
  - [papier entête YMCA.docx](maquettes/charte_graphique/papier_entete_YMCA.docx) : se baser sur ce document pour la mise en page de la facture (logo, couleurs, typographie, format A4 portrait, pied de page avec coordonnées et mentions légales)
  - 

## Sécurité / audit
- [ ] Les PDF de factures ont un nom devinable (`FAC-AAAA-NNN.pdf`) dans `uploads/locagest/factures/` : interdire l'accès direct côté serveur web
- [ ] Tracer dans les logs les connexions et les modifications des modules antérieurs à la checklist (`spec_techniques/audit.md`)

## Nice to have
- [ ] **Template PDF** : améliorer la mise en page `PdfService` (logo SVG vectoriel, tableau aligné, numérotation de page)
- [ ] **Dashboard trésorier** : 
  - agrégats par catégorie de tarif, 
  - enfants/Adulte, stat par mois, 
  - comparer avec années précédentes

## Grosses Features futures
- Paiement CB HelloAsso : voir [spec](spec_fonctionnelles/paiement_cb_helloasso.md)
- [Réservation en ligne](spec_fonctionnelles/reservation_calendrier.md) remplaçant WP Booking Calendar, avec [reprise des données](spec_fonctionnelles/reprise_reservations.md) — spécifié ; restent les points *(proposé)* de la reprise
- Site public ucjgsalm.org : corriger le tarif affiché (17 € → 18 €) et vérifier le montant d'acompte associé
_Cf détail par feature_
- [Adhésions](spec_fonctionnelles/adherents.md) *(TODO)* — gestion des adhérents, cotisations, suivi
- [Planning des gardes](spec_fonctionnelles/planning_gardes.md) *(TODO)* — demandes, auto-attribution, validation
