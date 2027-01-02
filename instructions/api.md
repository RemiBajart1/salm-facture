# API Reference — LocaGest

## Routes API

### Séjours (`/api/v1/sejours`)

| Méthode | Route | Rôles | Description |
|---|---|---|---|
| `GET` | `/api/v1/sejours/current` | tous | Séjour dont les dates incluent le jour, sinon le prochain — accueil gardien |
| `GET` | `/api/v1/sejours/statistiques` | trésorier | Totaux annuels (nombre de séjours, planifiés, CA facturé et prévisionnel) |
| `GET` | `/api/v1/sejours/chevauchements?date_debut&date_fin&exclure` | resp, trésorier | Séjours non annulés occupant ces dates (rotation le même jour tolérée) |
| `GET` | `/api/v1/sejours?statut=PLANIFIE&page=0&size=20` | resp, trésorier | Liste paginée par statut → `PagedResponse<SejourResponse>`. `PLANIFIE` (à venir), `EN_COURS` et `TERMINE` filtrent les séjours confirmés par leurs dates. `q` (n° de bon ou de facture, nom, email, objet) et `date` (`YYYY-MM-DD`) filtrent, resp et trésorier seulement |
| `POST` | `/api/v1/sejours` | resp, trésorier | Créer un séjour avec catégories |
| `GET` | `/api/v1/sejours/{id}` | tous | Détail complet + catégories |
| `PUT` | `/api/v1/sejours/{id}` | resp, trésorier | Modifier un séjour. `supplements` (`[{config_item_id, quantite}]`) et `deja_membre_item_ids` remplacent ceux saisis à la réservation : `NON_CONFIRME` uniquement (`409` sinon). `POST` accepte les mêmes champs |
| `PATCH` | `/api/v1/sejours/{id}/horaires` | gardien, resp | Saisir horaires réels |
| `PATCH` | `/api/v1/sejours/{id}/coordonnees` | gardien, resp, trésorier | `{adresse, code_postal?, ville?, telephone?}` : coordonnées de facturation du locataire (un champ absent reste inchangé, vide il est effacé). `409` si la facture est établie sans correction ouverte |
| `PATCH` | `/api/v1/sejours/{id}/personnes` | gardien, resp | Saisir nb réels par catégorie |
| `POST` | `/api/v1/sejours/{id}/supplements` | gardien, resp | Ajouter un supplément ou une saisie libre (alerte e-mail) |
| `GET` | `/api/v1/sejours/{id}/lignes` | tous | Toutes les lignes du séjour |
| `POST` | `/api/v1/sejours/{id}/facture` | gardien, resp, trésorier | Établir la facture, ou le document qui la corrige. `{envoyer_email, motif?}` ; `motif` (`MONTANT` ou `ADMINISTRATIF`) pour une facture `PAYEE` (trésorier) |
| `POST` `DELETE` | `/api/v1/sejours/{id}/facture/correction` | gardien, resp, trésorier (facture `PAYEE` : trésorier) | Ouvrir ou abandonner la correction |
| `POST` | `/api/v1/sejours/{id}/facture/avoirs/{aid}/rembourser` | trésorier | `{mode: CHEQUE\|VIREMENT\|CB, date_paiement, reference?}` (`reference` obligatoire en `CB` : annulation HelloAsso) |
| `POST` | `/api/v1/sejours/{id}/facture/regler` | gardien, resp, trésorier (`VIREMENT` : trésorier) | `multipart/form-data` : `mode` = `CHEQUE`, `ESPECES` ou `VIREMENT`, `reference`, `photo[]` (obligatoire pour un chèque), `montant?` (partiel). Sans `montant` ou au solde, la facture devient `PAYEE` ; sinon elle reste `EMISE` |
| `GET` | `/api/v1/sejours/{id}/facture` | tous | Facture en cours, avec `solde`, `correction_ouverte`, `correction_tardive` (première émission de plus de 4 h) et `documents` (factures, avoirs, compléments et leurs PDF) |
| `POST` | `/api/v1/sejours/{id}/facture/renvoyer` | resp, trésorier | Renvoyer par e-mail le dernier document établi |
| `GET` | `/api/v1/sejours/{id}/acompte` | resp, trésorier | `{montant_propose, modifiable, acompte}` |
| `POST` | `/api/v1/sejours/{id}/acompte` | resp, trésorier (`VIREMENT` : trésorier) | `multipart/form-data` : `montant`, `mode` = `CHEQUE` ou `VIREMENT`, `date_paiement`, `reference` et `photo[]` facultatifs. Établit la facture d'acompte (`envoyer_email` facultatif) ; correction (trésorier) : annule et remplace. `409` dès que le séjour est facturé |
| `DELETE` | `/api/v1/sejours/{id}/acompte` | trésorier | Annule la facture d'acompte par un avoir ; `409` dès que le séjour est facturé |
| `GET` | `/api/v1/sejours/{id}/factures` | tous (gardien : séjour confirmé, non annulé) | Historique : factures d'acompte, factures, remplacées (`remplacee_par`), avoirs |
| `POST` | `/api/v1/sejours/{id}/paiements` | resp, trésorier (`VIREMENT` : trésorier) | Enregistrer un paiement ; le gardien passe par `/facture/regler` |
| `GET` | `/api/v1/sejours/{id}/paiements` | tous | Lister les paiements, avec `nb_photos` consultables |
| `GET` | `/api/v1/sejours/{id}/paiements-cb` | gardien, resp, trésorier | `{disponible, reste_acompte, reste_solde}` |
| `POST` | `/api/v1/sejours/{id}/paiements-cb/envoyer` | resp. location (`ACOMPTE`), gardien (`SOLDE`) | `{objet, montant}` ; envoie le lien au locataire (`409` sans adresse) |
| `POST` | `/api/v1/sejours/{id}/paiements-cb` | resp. location (`ACOMPTE`), gardien (`SOLDE`) | `{objet, montant}` → `{objet, montant, lien, qr}` ; même lien tant que le même montant attend ; `409` sans configuration ou sans reste dû |
| `POST` | `/api/v1/sejours/{id}/paiements-cb/verifier` | gardien, resp, trésorier | Interroge HelloAsso → `{nouveaux}` |
| `POST` | `/api/v1/helloasso/notification` | publique | Webhook HelloAsso, à déclarer dans « Intégrations et API ». Le paiement est revérifié par l'API ; `502` si HelloAsso ne répond pas |
| `GET` `POST` | `/?locagest_paiement={jeton}` | publique (jeton) | Page de paiement ; le `POST` redirige vers HelloAsso |
| `GET` | `/api/v1/sejours/{id}/paiements/{pid}/photo` | gardien, resp, trésorier | `{photos: [url]}`, liens signés valables 15 min |

### Planning des gardes

| Méthode | Route | Rôles | Description |
|---|---|---|---|
| `GET` | `/api/v1/gardiens` | resp | Comptes gardiens `{id, nom}` |
| `POST` | `/api/v1/sejours/{id}/gardes/moi` | gardien | Prendre la garde (sans validation) |
| `DELETE` | `/api/v1/sejours/{id}/gardes/moi` | gardien | Se désister (avant l'arrivée) |
| `POST` | `/api/v1/sejours/{id}/gardes/{user}` | resp | Affecter un gardien |
| `DELETE` | `/api/v1/sejours/{id}/gardes/{user}` | resp | Retirer |

| `GET` | `/api/v1/reservations-garde` | gardien, resp | Créneaux réservés à venir `{id, nom, arrivee, depart, a_moi, modifiable}` |
| `POST` | `/api/v1/reservations-garde` | gardien | `{arrivee, depart}` au format `AAAA-MM-JJ HH:MM` |
| `PUT` `DELETE` | `/api/v1/reservations-garde/{id}` | gardien (le sien) | `409` s'il l'a déjà affecté à une location |

`POST …/gardes/moi` accepte `{arrivee, depart}` (présence partielle). La liste des séjours ajoute `gardiens` (avec `arrivee`, `depart`), `de_garde`, `prenable`, `manques` et `propositions`. Compte-rendu et checklist renvoient `modifiable` et `peut_prendre` ; leur écriture par un gardien non affecté donne `403`.

### Signalement de bug

| Méthode | Route | Rôles | Description |
|---|---|---|---|
| `POST` | `/api/v1/signalements` | tous les rôles LocaGest | `{etapes, constate, attendu, page, confirmation: true}` : crée une issue GitHub étiquetée `bug` → `201 {numero}`. `400` : champ vide, trop long, confirmation absente ou donnée personnelle détectée ; `429` : plus de 5 envois par heure ; `502` : refus de GitHub ; `503` : non configuré |

### Locataires (`/api/v1/locataires`)

| Méthode | Route | Rôles | Description |
|---|---|---|---|
| `GET` | `/api/v1/locataires?q=dupont` | resp, trésorier | Recherche par nom ou email (ILIKE, max 20 résultats) |

### Administration (`/api/v1/admin`)

| Méthode | Route | Rôles | Description |
|---|---|---|---|
| `GET` | `/api/v1/admin/tarifs` | resp, trésorier | Lister les tarifs/personne |
| `POST` | `/api/v1/admin/tarifs` | trésorier | Créer un tarif |
| `PUT` | `/api/v1/admin/tarifs/{id}` | trésorier | Modifier un tarif |
| `DELETE` | `/api/v1/admin/tarifs/{id}` | trésorier | Supprimer un tarif (409 si utilisé par un séjour) |
| `GET` | `/api/v1/admin/items` | resp, trésorier | Lister les items catalogue |
| `POST` | `/api/v1/admin/items` | resp, trésorier | Créer un item |
| `PUT` | `/api/v1/admin/items/{id}` | resp, trésorier | Modifier un item |
| `DELETE` | `/api/v1/admin/items/{id}` | resp, trésorier | Supprimer un item (409 si utilisé par un séjour) |
| `GET` | `/api/v1/admin/config` | trésorier, resp (`bon_*` seuls) | Lire la config site |
| `PATCH` | `/api/v1/admin/config` | trésorier, resp (`bon_*` seuls) | Modifier des clés de config |
| `GET` | `/api/v1/tableau-de-bord` | trésorier | Dernières factures, poubelles du mois précédent, relevés de fioul |

---

## Variables d'environnement Lambda

```bash
DB_URL=jdbc:postgresql://<rds-proxy-endpoint>:5432/locagest
DB_USER=locagest_app
DB_PASSWORD=<secret manager>
COGNITO_JWKS_URL=https://cognito-idp.eu-west-3.amazonaws.com/<pool-id>/.well-known/jwks.json
AWS_REGION=eu-west-3
S3_BUCKET=locagest-docs
SES_FROM=noreply@ucjgsalm.org
```

---

## Codes d'erreur notables

| Code | Situation |
|---|---|
| `409 CONFLICT` | Modification d'un séjour avec facture `EMISE` ou `PAYEE` sans correction ouverte ; règlement pendant une correction ou sans solde dû |

**Nombres** : toute valeur négative ou non numérique est refusée en 400 (prix, quantités, effectifs prévus, minimum de personnes, acompte, réglages numériques de `/admin/config`, relevés `NOMBRE` des checklists).

## Checklists

| Méthode | Route | Rôle | Description |
|---|---|---|---|
| GET | `/sejours/{id}/checklists` | gardien | Listes du séjour avec valeurs saisies ; `modifiable` est faux pour un séjour annulé ou non confirmé |
| PUT | `/sejours/{id}/checklists/items/{item}` | gardien | `{valeur}` ; vide = efface la saisie. `409` si le séjour est annulé ou non confirmé ; les dates ne bloquent pas |
| GET / POST | `/admin/checklists` | administrateur | Lister / créer une liste `{nom}` |
| PUT / DELETE | `/admin/checklists/{id}` | administrateur | Renommer / supprimer (`409` si saisies, sauf `?force=1`) |
| POST | `/admin/checklists/{id}/items` | administrateur | `{libelle, type}` avec `type` = `CASE`, `NOMBRE`, `TEXTE`, `LITRES` (saisie : entier de 0 à 40 000), `TEMPERATURE` (0 à 99), `POUBELLES`, `POUBELLES_ORDURES` ou `POUBELLES_RECYCLABLE` (0 à 10) |
| PUT / DELETE | `/admin/checklists/items/{id}` | administrateur | Modifier `{libelle, type, aide?}` (`aide` : 500 caractères, vide = retirée) / supprimer (même confirmation) |
| PUT | `/admin/checklists/ordre`, `/admin/checklists/items/ordre` | administrateur | `{ids}` dans le nouvel ordre |

## Compte-rendu de séjour

| Méthode | Route | Rôles | Description |
|---|---|---|---|
| GET | `/sejours/{id}/compte-rendu` | gardien, resp. location | `{modifiable, commentaire, auteur, modifie_le, version, nb_nuitees, photos: [{id, url}], checklists}` |
| PUT | `/sejours/{id}/compte-rendu` | gardien | `{commentaire, version}` → `{version}`. `409` hors période de saisie ou si un autre gardien a écrit entre-temps |
| POST | `/sejours/{id}/compte-rendu/photos` | gardien | `multipart/form-data`, champ `photo[]` ; 20 au maximum |
| DELETE | `/sejours/{id}/compte-rendu/photos/{photo}` | gardien | Supprimer une photo |

## Travaux

| Méthode | Route | Rôles | Description |
|---|---|---|---|
| GET / POST | `/travaux` | gardien | Lister (dernière activité d'abord, avec `nb_reponses` et `derniere_activite`) / signaler `{titre, piece_id, precision_lieu, description, urgent, sejour_id}` |
| GET / PUT | `/travaux/{id}` | gardien | Fiche avec photos et réponses / modifier (`409` après une réponse) |
| POST / DELETE | `/travaux/{id}/photos[/{photo}]` | gardien | Photos (`photo[]`), 20 au maximum ; `409` après une réponse |
| POST / PUT | `/travaux/{id}/reponses[/{reponse}]` | gardien | `{statut, commentaire}` avec `statut` = `EN_COURS`, `RESOLU` ou `A_SUIVRE` |
| GET | `/pieces` | gardien, administrateur | Catégories et pièces actives |
| POST / PUT / DELETE | `/admin/pieces/categories[/{id}]`, `/admin/pieces/categories/{id}/pieces`, `/admin/pieces/{id}` | administrateur | Configurer `{nom}` ; le retrait conserve les anciens signalements |
| PUT | `/admin/pieces/categories/ordre`, `/admin/pieces/ordre` | administrateur | `{ids}` dans le nouvel ordre |

## Réservation

| Méthode | Route | Rôle | Description |
|---|---|---|---|
| POST | `/sejours/{id}/confirmer` | resp. location | `NON_CONFIRME` → `PLANIFIE`, sinon `409` |
| GET | `/sejours/{id}/bons` | resp. location, gardien (après confirmation, bon valide seul) | `{acompte_defaut, acompte, bons[]}` ; le premier bon est le seul valide |
| POST | `/sejours/{id}/bons` | resp. location | `{montant_acompte?}` ; génère un nouveau bon (`409` si séjour annulé ; *(TODO)* `409` si des coordonnées déclarées attendent le choix « Mettre à jour / Garder la fiche ») |

## Disponibilités

| Méthode | URL | Rôle | Description |
|---|---|---|---|
| `GET` | `/api/v1/disponibilites` | **public** | `[{debut, fin, etat}]` à partir d'aujourd'hui ; `etat` : `RESERVE`, `ATTENTE`, `INDISPONIBLE`. Aucune autre donnée |
| `GET` | `/api/v1/indisponibilites` | resp. location, gardien | `[{id, date_debut, date_fin, motif}]`, périodes en cours ou à venir |
| `POST` | `/api/v1/indisponibilites` | resp. location | `{date_debut, date_fin, motif}` → `{id, sejours_concernes}` ; le chevauchement est signalé, jamais bloqué |
| `PUT` | `/api/v1/indisponibilites/{id}` | resp. location | Même corps et même réponse ; `404` si inconnue |
| `DELETE` | `/api/v1/indisponibilites/{id}` | resp. location | `404` si inconnue |

## Réservation en ligne *(TODO)*

Routes à définir : publique (dépôt d'une demande) ; resp. location (prévisualisation et reprise, choix « Mettre à jour / Garder la fiche »). La réponse séjour exposera l'origine web, les coordonnées déclarées et `facture_hors_locagest` ; la génération d'une facture répond `409` quand il est vrai. Route à définir pour le retirer (resp. location, tant qu'aucune facture n'existe).

## Saisie des effectifs

`PATCH /sejours/{id}/personnes` : `{ nuits: [{date, nb_adultes, nb_enfants, categories: [{id, nb}]}], journees: [{date, categories: [{id, nb}]}] }`.
Toutes les nuits sont obligatoires ; adultes + enfants = total de la nuit ; les catégories « Présence journée » ne vont que dans `journees` (`400` sinon).
`GET /sejours/{id}` renvoie ce détail dans `effectifs` (`null` avant la première saisie).

## Journée sans nuitée

`GET /sejours/minimums` (resp. location, trésorier) : `{ min_personnes_defaut, min_personnes_journee, prix_journee_seule }`.
`POST /sejours` accepte `date_fin = date_debut` avec la seule catégorie « Présence journée » ; `PUT` refuse de passer d'une journée à un séjour avec nuits, et l'inverse (`400`).

## Correction d'un séjour facturé

`PUT /sejours/{id}` et `PATCH /sejours/{id}/horaires` répondent `409` tant qu'une facture est `EMISE` ou `PAYEE` sans correction ouverte.
La correction s'ouvre par `POST /sejours/{id}/facture/correction`. Pendant celle d'une facture `PAYEE`, la saisie est refusée (`403`) à tout autre que le trésorier.
`DELETE /sejours/{id}/supplements/{ligneId}` retire un supplément (mêmes rôles que l'ajout ; `409` si facture émise).
`GET /sejours/{id}/lignes` renvoie les lignes de la facture émise, sinon un aperçu recalculé sur la saisie actuelle.
`POST /sejours/{id}/annuler` `{ facturation: "SANS_FRAIS"|"ACOMPTE"|"BASE", avec_energie, envoyer_email }` (resp. location et trésorier) annule une réservation confirmée et établit sa facture ou son avoir (acompte supérieur aux frais). Une demande non confirmée s'annule en `SANS_FRAIS`. `SANS_FRAIS` : aucune facture, ou un avoir total s'il en existait une.
`GET /sejours*` expose `facture_en_correction` (numéro) tant qu'un séjour est « En correction », et `facture_active` (numéro de la facture émise ou payée).
