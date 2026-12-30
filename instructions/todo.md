# TODO — LocaGest

## Bugs à corriger
- [ ] **Effectifs par nuit** (`facturation.md` §4.1) : le gardien ne peut saisir qu'un effectif pour tout le séjour, au lieu d'un par nuitée, avec adultes et enfants (hébergement et taxe)
- [ ] **Présence journée dans un séjour avec nuitées** (§4.1 bis) : elle compte aujourd'hui dans le minimum de 40 et elle est multipliée par le nombre de nuits


##  Charte graphique  
  - Revoie les couleurs du frontend pour s'adapter à la charte graphique 
  - La facture doit avoir même thème que le reste du site (logo, couleurs, typo... ) : 
  - [logo salm.svg](maquettes/charte_graphique/logo_salm.svg) : utiliser ce logo vectoriel pour la facture et le site (en remplacement du logo actuel en PNG)
  - [charte graphique YMCA.pdf](maquettes/charte_graphique/charte_graphique_YMCA.pdf) : se baser sur ce document pour les couleurs du thème du site et de la facture(bleu foncé, bleu clair, vert, orange)
  - [papier entête YMCA.docx](maquettes/charte_graphique/papier_entete_YMCA.docx) : se baser sur ce document pour la mise en page de la facture (logo, couleurs, typographie, format A4 portrait, pied de page avec coordonnées et mentions légales)
  - 

## Recette à faire par un humain
- [ ] **Bon de réservation** : confirmation d'un séjour, génération, relecture du PDF, textes du modèle (configuration trésorier), et modification d'un séjour (elle échouait en silence avant ce lot)
- [ ] **Checklist** : gestion des listes (rôle administrateur) et saisie par le gardien pendant le séjour
- [ ] **Taxe de séjour enfants** :  
  - Le total enfants + adultes doit être égal au total effectif saisi, sinon message d'erreur "Le nombre total de personnes (adultes + enfants) doit être égal au nombre total saisi."
- [ ] **Carte de membre (supplément obligatoire)** : ligne toujours présente sur chaque séjour, non-supprimable par le gardien.
  - DB : ajouter flag `obligatoire` (bool) sur `config_item` + initialisation du `ConfigItem` "Carte de membre" (15 €, unité, obligatoire)
  - Backend PHP : `SejourService::creer()` auto-ajoute les items obligatoires avec qty par défaut ; `FactureService` génère la ligne même à qty=0 avec libellé spécial
  - Resp. location : case "Groupe déjà membre pour l'année civile" à la création → qty=0
  - Gardien : champ quantité non-supprimable pour les items obligatoires
  - Config trésorier : flag `obligatoire` éditable sur les items du catalogue
  - Voir specs : `supplements_catalogue.md`, `facturation.md §4.4`, `sejours.md`
- [ ] **Coordonnées & mentions légales sur la facture** : IBAN, SIRET, téléphone facturation, date d'échéance.
  - DB : ajouter `config_site.iban`, `config_site.siret`, `config_site.telephone_facturation`, `config_site.delai_reglement_jours` (défaut 7)
  - DB : colonnes snapshot sur `facture` : `iban_snapshot`, `siret_snapshot`, `telephone_snapshot`, `adresse_snapshot`, `date_echeance`
  - Backend PHP : `FactureService::generer()` copie en snapshot + calcule `date_echeance = date_facture + delai_reglement_jours`
  - Config trésorier : UI d'édition de ces 4 nouveaux champs
  - PDF : afficher IBAN, SIRET, téléphone, date d'échéance sur la facture générée
  - Voir specs : `facturation.md §4.5`, `configuration.md`
- [ ] **Upload photo chèque** : ajouter `POST /sejours/{id}/paiements/{pid}/photo` qui reçoit un `multipart/form-data`. La version sur mobile/tablette doit permettre de prendre une photo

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
- [Demande de séjour depuis le calendrier public](spec_fonctionnelles/reservation_calendrier.md) *(TODO)* — spécifié ; développer la facturation à la journée (`facturation.md` §4.1 bis) ; obtenir les sources du plugin calendrier (hooks à valider)
- Site public ucjgsalm.org : corriger le tarif affiché (17 € → 18 €) et vérifier le montant d'acompte associé
_Cf détail par feature_
- [Adhésions](spec_fonctionnelles/adherents.md) *(TODO)* — gestion des adhérents, cotisations, suivi
- [Compte-rendu de séjour](spec_fonctionnelles/compte_rendu_sejour.md) *(TODO)* — saisie gardien, relevés, consultation
- [Travaux](spec_fonctionnelles/travaux.md) *(TODO)* — signalement, suivi, résolution
- [Planning des gardes](spec_fonctionnelles/planning_gardes.md) *(TODO)* — demandes, auto-attribution, validation
