# Recette — à tester par un humain

## Paiement CB (bac à sable HelloAsso)
- [ ] Identifiants et `LOCAGEST_HELLOASSO_SANDBOX` dans `wp-config.php` ; URL de notification déclarée chez HelloAsso.
- [ ] Payer un lien avec une carte de test : un checkout est créé (l'adresse `/v5` du bac à sable est à vérifier), le paiement apparaît « Paiement CB » sur la facture.
- [ ] Ouvrir la même adresse HelloAsso après paiement : peut-on payer deux fois ?
- [ ] Page de paiement sur téléphone : lisible à 320 px, utilisable au clavier.
- [ ] Gardien : montant partiel, QR code scanné par un autre téléphone, envoi par e-mail, « Vérifier le paiement ».
- [ ] Gardien : encaisser une partie en chèque ou espèces, vérifier le reste affiché, puis solder.
- [ ] Trésorier : e-mail reçu pour un paiement CB sur un séjour annulé ; remboursement d'un avoir « Carte » avec la référence HelloAsso.
- [ ] Resp. location : acompte par carte ; QR code et lien lisibles sur le bon de réservation et la facture PDF imprimés.

Ce que les tests automatiques ne couvrent pas. Les nouvelles fonctionnalités vont dans [todo.md](todo.md).

## Vue gardien sur mobile
- [ ] **Pleine largeur** sur le site de test avec son thème : ni marge latérale, ni contenu coupé, ni défilement horizontal, y compris après rotation de l'écran
- [ ] **Menu « Actions »** sur iPhone et Android : ouverture, fermeture, ouverture de la facture

## Compte-rendu de séjour
- [ ] **Photo depuis un téléphone** (iPhone et Android) : appareil photo puis galerie, plusieurs photos d'un coup ; vérifier l'orientation, la netteté et le temps d'envoi en 4G
- [ ] **Photo du chèque sur téléphone** (iPhone et Android) : « Prendre une photo » ouvre directement l'appareil photo ; en prendre deux, en ajouter une de la galerie, en retirer une, puis encaisser
- [ ] **Photo depuis un ordinateur** : JPG et PNG acceptés, message compréhensible pour un HEIC, boutons remplacés par un message à la 20ᵉ photo
- [ ] **Consultation d'une photo** : clic sur la vignette, puis lien devenu expiré après 15 minutes
- [ ] **Accès direct aux fichiers** : l'adresse d'une photo sous `uploads/locagest/photos/` est refusée par le serveur de production
- [ ] **Réseau coupé ou session de plus de 24 h** : le texte saisi est retrouvé en revenant sur le compte-rendu
- [ ] **Deux gardiens en même temps** : le second est prévenu et voit le texte du premier, rien n'est écrasé
- [ ] **Période de saisie** : après le départ, le dernier séjour est proposé à l'accueil ; il disparaît à l'arrivée du séjour suivant
- [ ] **Responsable location** : lecture seule depuis « Séjours & factures »
- [ ] **Accessibilité** sur mobile et ordinateur : clavier, zoom 200 %, largeur 320 px, contrastes (voir [accessibilite.md](spec_techniques/accessibilite.md))
- [ ] **Mise à jour d'une installation existante** : les tables sont créées au premier chargement

## Travaux
- [ ] **Signalement sur téléphone** (iPhone et Android) : saisie complète avec photos dès la création ; « Prendre une photo » ouvre l'appareil, « Choisir dans la galerie » permet plusieurs photos
- [ ] **Liste des pièces sur téléphone** : écrire pour filtrer (avec et sans accents), faire défiler, choisir au doigt ; le clavier ne masque pas la liste
- [ ] **20 photos** sur un signalement et sur un compte-rendu, en 4G : toutes sont envoyées ; au-delà, message compréhensible
- [ ] **Liste** : un signalement commenté remonte en tête ; nombre de réponses ; pagination 10 / 25 / 100
- [ ] **Suivi** : réponse, changement de statut, modification d'une réponse ; le signalement n'est plus modifiable après la première réponse
- [ ] **Filtres** : statut, lieu, urgents ; les résolus sont masqués par défaut
- [ ] **Depuis un compte-rendu** : « Ajouter un travail à prévoir » reprend le commentaire et le séjour
- [ ] **Saisie interrompue** : revenir à la liste puis rouvrir le formulaire, le texte est retrouvé
- [ ] **Pièces par défaut** après mise à jour : catégories, chambres et ordre conformes à la maison
- [ ] **Configuration des pièces** (administrateur) : ajout, renommage, retrait, ordre ; une pièce retirée reste visible sur les anciens signalements
- [ ] **Accessibilité** sur mobile et ordinateur : clavier, zoom 200 %, largeur 320 px, contrastes
- [ ] Sur téléphone, depuis la checklist : « Signaler une intervention nécessaire », enregistrer, puis retrouver le signalement dans Travaux avec le séjour lié ; les cases déjà cochées sont conservées.

## Relevé de la cuve à fioul
- [ ] **Saisie sur téléphone** : boutons − / + et saisie directe au clavier ; bornes 0 et 40 000 L
- [ ] **Mise à jour d'une base existante** : le relevé apparaît dans les listes d'ouverture et de fermeture, une seule fois

## Checklist : températures, poubelles, aide, repliage
- [ ] **Mise à jour d'une base existante** : les deux températures de chauffe-eau et les compteurs de poubelles apparaissent ; les anciennes saisies sont conservées
- [ ] Aide (?) : saisie par l'administrateur, dépliée par le gardien sur téléphone
- [ ] Listes repliables : au doigt et au clavier, à 320 px

## Rôles cumulés
- [ ] **Compte avec plusieurs rôles LocaGest** dans WordPress : un menu unique propose les écrans de ses droits, sans doublon ; l'accueil est la première entrée
- [ ] **Trésorier aussi responsable location** : confirmation et bons de réservation disponibles depuis « Séjours & factures »
- [ ] **Gardien seul** : aucun menu
- [ ] **Accessibilité** de la barre sur mobile et ordinateur : clavier, focus visible, zoom 200 %, largeur 320 px

## Barre du haut
- [ ] **Sur le site public** (barre WordPress affichée) : le lien LocaGest et son icône apparaissent, le menu déroulant ouvre les bonnes pages ; rien pour un compte sans rôle LocaGest

## Saisie des nombres

- [ ] Sur ordinateur **et** sur téléphone : taper « -5 », « 1e3 », des lettres dans un effectif, un supplément libre, un acompte, un prix du catalogue ; vérifier que le caractère est ignoré et que le message est lisible.
- [ ] Le message sous un sélecteur − / + ne décale pas la ligne de façon gênante (zoom 200 %, écran de 320 px).
- [ ] Le clavier numérique s'affiche sur téléphone.
- [ ] Saisie libre (gardien) : elle apparaît au récapitulatif sans mention « À confirmer » ; l'administrateur et le trésorier reçoivent l'e-mail « Un item facturable a été ajouté ». Un item du catalogue n'en envoie pas.
- [ ] Supplément libre avec montant sans description : le message bloque le passage au récapitulatif.

## Autres modules
- [ ] **Acompte reçu** : saisie par le resp. location (chèque, sans et avec photo) puis le trésorier (virement), correction, suppression ; récapitulatif gardien, facture PDF (acompte déduit, reste à payer), facture d'acompte (PDF, e-mail), annule et remplace, avoir, annulation par le resp. location (sans frais, avec frais inférieurs à l'acompte, demande non confirmée), remboursement par le trésorier, historique des trois rôles, saisie figée après facture
- [ ] **Journée sans nuitée** : création (10 €, minimum proposé à 40, option chauffage), bon de réservation, saisie gardien, facture PDF, annulation à l'acompte
- [ ] **Effectifs par nuit** : saisie gardien sur mobile, aperçu, facture PDF (une ligne par nuit), bon de réservation, puis changement de dates d'un séjour déjà saisi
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


## Calendrier des disponibilités et dates indisponibles

- [ ] Créer une page avec le shortcode `[locagest_disponibilites]`, l'ouvrir **sans être connecté** : le calendrier s'affiche, le thème du site n'est pas modifié.
- [ ] Les dates d'un séjour confirmé, d'une demande non confirmée et d'une période indisponible ont chacune leur affichage ; un séjour annulé libère ses dates.
- [ ] Aucun nom ni motif n'apparaît, y compris dans la réponse de `/wp-json/locagest/v1/disponibilites`.
- [ ] Sur un téléphone, puis dans une colonne étroite : un mois par ligne, sans défilement horizontal.
- [ ] Au clavier seul : changer de mois. Avec un lecteur d'écran : chaque date annonce son état.
- [ ] Resp. location : bloquer des dates, modifier, supprimer ; bloquer des dates déjà réservées affiche l'avertissement.
- [ ] Gardien : la période et son motif apparaissent sous la liste des séjours.

## Vue gardien dans une page du site

- [ ] Créer une page contenant `[locagest_gardien]` : en gardien, saisir un séjour complet sur téléphone et ordinateur.
- [ ] Vérifier que l'en-tête, le menu et le pied de page du thème sont inchangés, et que l'application reste lisible.
- [ ] Vérifier que la page LocaGest de l'administration reste correcte (marges et fond).
- [ ] Sur téléphone, avec le thème réel : dans Travaux, le texte choisi dans les listes (statut, lieu, pièce) est entièrement lisible.
- [ ] Les listes compactes, désormais hautes de 44 px, restent bien alignées (responsable : « Séjours par page » ; trésorier : suppléments).
- [ ] Avec le thème réel : boutons, champs et titres gardent leurs marges et dimensions (le thème peut l'emporter sur la réinitialisation).
- [ ] Pas de grand défilement vide sous l'en-tête du thème (la vue occupe au moins la hauteur de l'écran).
- [ ] Visiteur non connecté : le lien de connexion ramène sur la page.

## Planning des gardes

- [ ] Chaque compte gardien a un prénom et un nom renseignés dans WordPress.
- [ ] Gardien : prendre un séjour, se désister ; vérifier les e-mails reçus (resp. location, autres gardiens à moins de 14 jours).
- [ ] Resp. location : ajouter et retirer un gardien.
- [ ] Gardien : réserver un week-end (sur mobile), le modifier, l'annuler ; préciser des horaires partiels.
- [ ] Resp. location : confirmer une demande sur un week-end réservé ; vérifier le message, l'affectation, les e-mails et les alertes d'arrivée et de départ.
- [ ] Gardien non affecté : compte-rendu et checklist en lecture seule.
- [ ] Facture : « Vous avez été accueilli par … » avec les prénoms.
- [ ] Rappels 8 jours et 1 jour avant : vérifier leur arrivée en pré-production (planificateur WordPress).
- [ ] Nouvel écran et liste gardien à 320 px, zoom 200 % et au clavier.

## Notes de version
- [ ] Après un déploiement en test : le lien « Nouveautés (version X.Y.Z) » apparaît pour chaque rôle et la page liste la version.
- [ ] Vérifier le retour à l'accueil et le lien « Notes complètes » sur mobile (320 px) et sur ordinateur, y compris dans une page du site.

## Bouton « précédent » du navigateur
- [ ] Dans une page du site, sur téléphone (bouton ou geste retour) : remonter les étapes d'un séjour une à une, puis quitter la page seulement depuis « Mes séjours ».
- [ ] Après un encaissement, « précédent » revient à la liste des séjours.
- [ ] Travaux, « Nouveautés », « Signaler un problème » : « précédent » revient ou ferme la fenêtre.
- [ ] Administration : « précédent » change d'écran ou de sous-onglet et ferme le détail d'un séjour.

## Navigation, configuration et tableau de bord
- [ ] Pour chaque rôle : menu et sous-onglets de « Configuration » conformes aux droits, aussi depuis la barre WordPress.
- [ ] Resp. location : modifier un texte du bon de réservation.
- [ ] Après mise à jour : les items poubelles sont séparés (ordures / recyclable) et les anciennes saisies conservées.
- [ ] Trésorier : vérifier les factures, les poubelles du mois dernier et le graphe fioul avec les données réelles.
- [ ] Menu et tableau de bord sur mobile (320 px), zoom 200 % et au clavier.
