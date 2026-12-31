# Module — Demande de séjour depuis le calendrier public *(TODO)*

Une pré-réservation saisie sur [ucjgsalm.org/pre-reserver](https://ucjgsalm.org/pre-reserver/) crée un séjour dans LocaGest. Le resp. location le complète, le confirme et génère le [bon de réservation](sejours.md#bon-de-réservation) sans rien ressaisir.

## Existant (relevé sur le site le 30/12/2026, sans soumission)

- Plugin **WP Booking Calendar**, édition Business Medium (`biz_m`), version 10.11.3, dossier `booking.bm.developer.10.11.3`.
- Une seule ressource réservable (`bk_type = 1`), sélection de dates libre de 1 à 40 jours, sur 3 ans.
- Jours de rotation activés : un départ et une arrivée peuvent tomber le même jour. Horaires du formulaire : arrivée 14:00, départ 12:00.
- Statuts visibles : disponible, réservé (approuvé), en attente, indisponible. Les jours « en attente » ne sont pas sélectionnables.
- CAPTCHA du plugin actif. Aucun montant n'est affiché dans le formulaire.

### Champs du formulaire

`*` = obligatoire.

| Libellé | Champ | Valeurs |
|---|---|---|
| Dates* | `date_booking` | calendrier |
| Organisation* | `organisation` | texte |
| Prénom* | `name` | texte |
| Nom* | `secondname` | texte |
| Email* | `email` | email |
| Numéro de téléphone* | `phone` | texte |
| Adresse* | `adresse` | texte |
| Code postal* | `codepostal` | texte |
| Ville* | `ville` | texte |
| Pays* | `pays` | France, Allemagne, Suisse |
| Type de groupe* | `typedegroupe` | Famille, Association / Club, Paroisse, Education Nationale |
| Objet* | `objet` | texte long |
| Nombre de personnes (adultes et enfants)* | `visitors` | 1 à 69 |
| Heure d'arrivée prévue* | `HeureArriveePrevue` | texte, « 1400 » pour 14 h |
| Message | `details` | texte long |
| J'accepte les conditions de location* | `cgv` | case à cocher |

## Parcours

| Étape | Acteur | Calendrier public | LocaGest |
|---|---|---|---|
| 1. Demande | Externe | réservation « en attente » | séjour `NON_CONFIRME` créé automatiquement |
| 2. Complément | Resp. location | — | catégories, effectifs, suppléments, « déjà membre » |
| 3. Confirmation | Resp. location | réservation approuvée (« Réservé ») | `PLANIFIE` |
| 4. Annulation (avant ou après confirmation) | Resp. location | dates libérées | `ANNULE` (règles de [sejours.md](sejours.md#annulation-dune-réservation-confirmée)) |

Le bon de réservation reste généré à la main par le resp. location : la règle existante ne change pas.

## Correspondance des données

| Calendrier | LocaGest | Règle |
|---|---|---|
| Premier / dernier jour sélectionné | `date_debut` / `date_fin` | `nb_nuits` = différence ; un seul jour = [journée](#réservation-à-la-journée-0-nuit) |
| Heure d'arrivée | `heure_arrivee_prevue` | « 1400 », « 14h », « 14:00 » → 14:00 ; illisible → vide, saisie d'origine dans `notes` |
| — | `heure_depart_prevu` | vide |
| Organisation | `nom_groupe` | |
| Prénom + Nom | `locataire.nom` | « Prénom Nom » |
| Email, téléphone | `locataire.email`, `.telephone` | |
| Adresse, CP, ville, pays | `locataire.adresse` | concaténés |
| Objet | `objet_sejour` | tronqué à 200 caractères, texte complet dans `notes` |
| Nombre de personnes | `nb_previsionnel` | sur la catégorie « Extérieur » (18 €) |
| Type de groupe, message, acceptation des conditions | `notes` | aucune déduction de tarif à partir du type de groupe |
| — | `min_personnes_total` | `min_personnes_defaut` (40) |
| — | `tarif_forfait_categorie_id` | catégorie « Extérieur » |

Les prix sont copiés en snapshot à la création, comme pour toute création de séjour.

## Règles

1. **Une réservation = un séjour.** Un second déclenchement ne crée rien.
2. **La demande publique ne doit jamais échouer à cause de LocaGest.** En cas d'erreur, la réservation reste dans le calendrier, l'erreur est journalisée et le resp. location peut relancer la reprise.
3. **Un formulaire public ne modifie jamais un locataire existant.** Seuls le resp. location et le trésorier modifient une fiche. Si l'email est connu, le séjour est rattaché à la fiche sans l'écraser (voir [Coordonnées différentes](#coordonnées-différentes-de-la-fiche-connue)).
4. **Données non fiables** : nettoyage à l'entrée, échappement à l'affichage et dans les PDF.
5. Les gardiens ne voient que les dates tant que le séjour n'est pas confirmé (règle existante).
6. **Synchronisation** : la confirmation et l'annulation dans LocaGest se répercutent dans le calendrier. Si le calendrier refuse, l'utilisateur est averti, l'action LocaGest est conservée et le séjour est marqué « À resynchroniser » (voir [Rattrapage](#rattrapage-dune-synchronisation-refusée)).
7. La création automatique est tracée dans le journal d'audit.

## Écran (resp. location)

- Liste des séjours : repère « Demande web » sur les séjours issus du calendrier, demandes à traiter en tête.
- Fiche : mêmes écrans que pour un séjour saisi à la main.
- Bouton « Reprendre les demandes manquantes » (règle 2).

## Coordonnées différentes de la fiche connue

Quand l'email est connu mais que le nom, le téléphone ou l'adresse déclarés diffèrent de la fiche :

1. La fiche n'est pas modifiée ; les coordonnées déclarées sont conservées à part, sur le séjour.
2. La fiche du séjour affiche « Coordonnées différentes », avec les deux versions côte à côte.
3. Le resp. location (ou le trésorier) choisit **« Mettre à jour la fiche »** ou **« Garder la fiche »**. Le choix est tracé dans le journal d'audit.
4. Tant que le choix n'est pas fait, le bon de réservation ne peut pas être généré (`409`).

« Garder la fiche » : le bon reprend les coordonnées de la fiche. Les factures et bons déjà établis ne changent pas.

## Réservation à la journée (0 nuit)

Une réservation d'un seul jour est autorisée : `date_fin = date_debut`, `nb_nuits = 0`. **Pas de taxe de séjour.**

Facturation : [facturation.md §4.1 bis](facturation.md). Pour une demande web d'un seul jour, la [correspondance des données](#correspondance-des-données) change ainsi :

| Donnée | Valeur pour une journée |
|---|---|
| Catégorie recevant les personnes | « Présence journée » (et non « Extérieur ») |
| `tarif_forfait_categorie_id` | « Présence journée » |
| `min_personnes_total` | `min_personnes_journee` (15 par défaut), et non 40 |

LocaGest ne le permet pas aujourd'hui : `SejourService` refuse `date_fin <= date_debut`, et l'hébergement et l'acompte sont multipliés par `nb_nuits`, donc nuls.

## Synchronisation et reprise

- Un changement de dates dans LocaGest modifie la réservation du calendrier.
- Un séjour saisi à la main dans LocaGest bloque les dates du calendrier.
- Une action faite dans l'admin du calendrier n'est pas répercutée : après mise en service, tout se fait dans LocaGest.
- Les réservations futures déjà présentes sont reprises une fois, avec le bouton de reprise : approuvée → `PLANIFIE`, en attente → `NON_CONFIRME`.
- Reprise d'un séjour déjà saisi à la main (mêmes dates) : rien n'est créé, le resp. location rattache la réservation au séjour.
- À la mise en service, les séjours à venir de LocaGest absents du calendrier y sont ajoutés.
- Email du plugin à l'approbation : vérifier dans ses réglages s'il est envoyé, puis le conserver ou non.

## Rattrapage d'une synchronisation refusée

Vaut pour toute écriture vers le calendrier : confirmation, annulation, changement de dates, blocage d'un séjour saisi à la main. Dans ce dernier cas, le séjour est conservé même si le calendrier refuse.

- Le séjour reste marqué **« À resynchroniser »** tant que le calendrier n'a pas accepté ; le repère est visible dans la liste et sur la fiche (resp. location).
- Une écriture automatique suivante (confirmation, changement de dates, annulation) envoie **tout l'état du séjour** (dates et statut) : si le calendrier l'accepte, le repère disparaît aussi.
- L'action **« Resynchroniser »** renvoie au calendrier l'état actuel du séjour (dates et statut). Elle crée la réservation si le séjour n'en a pas encore dans le calendrier (sans recréer de séjour en retour), la met à jour sinon. En cas de succès, le repère disparaît ; chaque tentative est tracée dans le journal d'audit.

## Hors périmètre

- Modification du formulaire public.
- Paiement en ligne de l'acompte.
- Envoi automatique du bon de réservation.
