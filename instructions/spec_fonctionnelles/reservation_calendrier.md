# Module — Réservation en ligne (calendrier et formulaire publics) *(TODO)*

**Avancement** : le calendrier en consultation (`[locagest_disponibilites]`) et les [dates indisponibles](#dates-indisponibles) sont livrés. Restent la sélection des dates et le formulaire (`[locagest_reservation]`), les emails et documents, la reprise.

LocaGest remplace le plugin **WP Booking Calendar** : le calendrier, le formulaire public et le suivi des demandes sont dans LocaGest, seule source des dates. Reprise de l'existant : [reprise_reservations.md](reprise_reservations.md).

## Existant (relevé sur le site et la base de test, le 02/01/2027)

- WP Booking Calendar 10.11.3 (Business Medium), une seule ressource.
- Sélection libre de 1 à 40 jours, sur 3 ans ; rotation le même jour ; arrivée 14:00, départ 12:00.
- Les dates en attente ne sont pas sélectionnables.
- Dates fermées : périodes récurrentes (fêtes de fin d'année) et jours bloqués un à un (souvent des week-ends).
- CAPTCHA à image. États distingués par la seule couleur.
- Emails actifs : accusé au demandeur, avis au resp. location, confirmation, mise en attente, annulation.

## Calendrier public

- Page du site contenant le shortcode `[locagest_reservation]`, sans connexion.
- Il ne montre que l'état de chaque date : libre, en attente, réservée, indisponible, et les demi-journées d'arrivée et de départ. **Aucune donnée sur les locataires.**
- Bloquent les dates : séjours `PLANIFIE` et `NON_CONFIRME`, et [dates indisponibles](#dates-indisponibles). Un séjour `ANNULE` les libère.
- Rotation : un départ et une arrivée le même jour sont permis. On peut arriver le jour d'un départ et partir le jour d'une arrivée, jamais traverser l'un ou l'autre. Cela vaut aussi autour d'une demande en attente.
- Une période indisponible bloque les journées entières, sans rotation : le resp. location l'ajuste si besoin.
- La réponse à une demande est la même que l'email soit déjà connu ou non.
- Le visiteur choisit son arrivée puis son départ ; le récapitulatif s'affiche en toutes lettres avec le nombre de nuits.
- Accessibilité : chaque état se reconnaît sans la couleur (motif ou symbole, et texte lu), navigation au clavier, utilisable à 320 px.
- Règles de sélection : de 1 à 40 jours, à partir du **lendemain** et jusqu'à 3 ans à l'avance. Le jour même est refusé au public (contrôle serveur) ; seul le resp. location peut saisir un tel séjour.
- Deux demandes simultanées sur les mêmes dates : une seule est acceptée, l'autre reçoit un message et garde sa saisie.

## Intégration dans les pages du site

| Shortcode | Contenu |
|---|---|
| `[locagest_reservation]` | calendrier avec choix des dates, puis formulaire |
| `[locagest_disponibilites]` | calendrier des disponibilités seul, en consultation : aucune sélection ni formulaire |

- Les deux se placent dans une page WordPress, avec son contenu autour ; leurs styles ne débordent pas sur le thème.
- La mise en page suit la largeur de la colonne, pas celle de l'écran : deux mois si la place suffit, un sinon.
- Les titres commencent au niveau `h2` : le `h1` est celui de la page.
- Charte : bleu `#003A72` et rouge `#CC0000` ([charte YMCA](../../maquettes/charte%20graphique/)), police et boutons cohérents avec le site. Maquette : [reservation-en-ligne.html](../../maquettes/reservation-en-ligne.html).

## Formulaire

Même contenu qu'aujourd'hui. `*` = obligatoire.

| Champ | Saisie |
|---|---|
| Organisation (facultative pour une famille, obligatoire sinon) | texte ; la règle est revérifiée par le serveur, et une valeur saisie est contrôlée et nettoyée même quand elle est facultative |
| Prénom*, Nom* | texte |
| Email*, Téléphone* | formats contrôlés |
| Adresse*, Code postal*, Ville* | texte |
| Pays* | France, Allemagne, Suisse |
| Type de groupe* | Famille, Association / Club, Paroisse, Education Nationale |
| Objet* | texte long |
| Nombre de personnes* | nombre, 1 à 69 (nombre de lits) |
| Heure d'arrivée prévue* | liste de 14:00 à 23:30, par demi-heure (`:00` ou `:30`), contrôlée aussi par le serveur ; [journée](#sur-le-calendrier-public) : voir ci-dessous |
| Message | texte long |
| J'accepte les conditions de location* | case à cocher, avec lien vers le [document](#documents-et-emails) des conditions |

- Les erreurs s'affichent sous chaque champ ; la saisie n'est jamais perdue.
- Après envoi : écran de confirmation qui rappelle les dates et la suite.
- Mention d'information sur les données personnelles.

## Anti-spam

Pas de CAPTCHA, pas de service tiers : champ piège invisible, délai minimal avant envoi, nombre d'envois limité **par adresse IP et par adresse email**.

## Sécurité des saisies publiques

Tout ce qu'un visiteur saisit est hostile par défaut.

- Validation serveur de chaque champ : liste fermée, format et longueur maximale ; tout champ inconnu est ignoré.
- HTML retiré à l'entrée, valeurs échappées à chaque sortie (écran, email, PDF).
- Dans les emails, les **liens et adresses saisis par le visiteur sont rendus non cliquables** (`https://exemple.org` → `exemple[.]org`).
- Aucun retour à la ligne dans les champs repris dans un objet ou un en-tête d'email.
- Variables remplacées en une seule passe : une valeur saisie contenant `{…}` reste telle quelle.
- Requêtes SQL préparées ; aucune désérialisation d'objet.
- Adresses IP : seule une empreinte **HMAC avec un secret serveur** est gardée (jamais un hash nu), purgée à l'expiration de la fenêtre de limitation.

## Conservation des demandes refusées

- Une demande jamais confirmée puis annulée ou refusée est **supprimée un an après le refus**, avec la fiche locataire si elle ne sert à rien d'autre.
- Le resp. location est prévenu par email **une semaine avant**, avec la liste concernée.
- Une demande liée à une facture ou un avoir n'est jamais supprimée (pièce comptable).
- La suppression est tracée dans le journal d'audit, sans données personnelles.

## Demande reçue

| Étape | Calendrier | LocaGest |
|---|---|---|
| 1. Demande publique | « En attente » | séjour `NON_CONFIRME` |
| 2. Complément par le resp. location | — | catégories, effectifs, suppléments, « déjà membre » |
| 3. Confirmation | « Réservé » | `PLANIFIE` |
| 4. Annulation | dates libérées | `ANNULE` ([règles](sejours.md#annulation-dune-réservation-confirmée)) |

Le bon de réservation reste généré à la main par le resp. location.

### Correspondance des données

| Formulaire | LocaGest |
|---|---|
| Arrivée / départ | `date_debut` / `date_fin` ; même jour = [journée](#réservation-à-la-journée-0-nuit) |
| Heure d'arrivée | `heure_arrivee_prevue` |
| Organisation | `nom_groupe` |
| Prénom + Nom | `locataire.nom` |
| Email, téléphone | `locataire.email`, `.telephone` |
| Adresse, pays | `locataire.adresse` |
| CP, ville | `locataire.code_postal`, `locataire.ville` |
| Objet | `objet_sejour` (200 caractères, texte complet dans `notes`) |
| Nombre de personnes | `nb_previsionnel` sur « Extérieur » (journée : voir [ci-dessous](#réservation-à-la-journée-0-nuit)) |
| Type de groupe, message, acceptation | `notes` ; le type de groupe n'entraîne aucun tarif |
| — | `min_personnes_total` = `min_personnes_defaut` ; catégorie de référence « Extérieur » |

## Règles

1. **Un formulaire public ne modifie jamais un locataire existant.** Email connu : le séjour est rattaché à la fiche sans l'écraser.
2. **Données non fiables** : nettoyage à l'entrée, échappement à l'affichage, dans les emails et les PDF.
3. Les gardiens ne voient que les dates tant que le séjour n'est pas confirmé.
4. Création d'une demande tracée dans le journal d'audit.
5. Le séjour reste acquis même si un email ne part pas ; l'échec est journalisé.

## Écran (resp. location)

- Liste des séjours : repère « Demande web », demandes à traiter en tête.
- Un séjour saisi à la main bloque les dates ; le chevauchement reste [signalé sans bloquer](sejours.md#dates-déjà-prises) pour le resp. location.

## Dates indisponibles

- Le resp. location saisit, modifie et supprime des périodes (du … au …) avec un **motif** obligatoire. Saisie uniquement manuelle : aucune règle récurrente.
- Le motif est visible par les gardiens et le resp. location, **jamais sur la page publique**.
- Les gardiens voient ces périodes dans la liste des séjours.
- Poser une période sur des dates déjà réservées avertit sans toucher au séjour.

## Documents et emails

Écran « Réservation en ligne » du resp. location.

| Déclencheur | Destinataire |
|---|---|
| Demande envoyée | demandeur (accusé avec récapitulatif) |
| Demande envoyée | resp. location (avis) |
| Confirmation | demandeur |
| Annulation ou refus | demandeur, avec un motif facultatif |

L'email d'annulation part **automatiquement**. La facture d'annulation n'y est jointe que sur choix, [comme aujourd'hui](sejours.md#annulation-dune-réservation-confirmée).

- Le resp. location reçoit **une copie de chaque email** envoyé au demandeur.
- Avis et copies vont à la seule adresse `location@ucjgsalm.org` (valeur initiale, réglable) : aucune adresse personnelle.
- Objet et texte acceptent des [variables](../specs-fonctionnelles.md#textes-à-variables) : `{prenom}`, `{nom}`, `{organisation}`, `{date_arrivee}`, `{date_depart}`, `{heure_arrivee}`, `{nb_nuits}`, `{nb_personnes}`, `{recapitulatif}`, et `{motif}` (annulation seulement).
- Réglables par email : objet, texte, et liste de documents.
- Les documents sont choisis parmi les **fichiers de la médiathèque WordPress** ; pour chacun, **lien** ou **pièce jointe**.
- Le document des conditions de location, lié depuis le formulaire, est choisi de la même façon.
- Les fichiers de la médiathèque sont accessibles à qui en connaît l'adresse : n'y choisir que des documents publics.
- Un document supprimé de la médiathèque est signalé sur l'écran ; l'email part sans lui.

## Coordonnées différentes de la fiche connue

Quand l'email est connu mais que le nom, le téléphone ou l'adresse déclarés diffèrent :

1. La fiche n'est pas modifiée ; les coordonnées déclarées sont conservées sur le séjour.
2. La fiche du séjour affiche « Coordonnées différentes », les deux versions côte à côte.
3. Le resp. location (ou le trésorier) choisit « Mettre à jour la fiche » ou « Garder la fiche » ; le choix est tracé.
4. Tant que le choix n'est pas fait, le bon de réservation ne peut pas être généré (`409`).

## Réservation à la journée (0 nuit)

### Sur le calendrier public

Voir la [maquette](../../maquettes/reservation-en-ligne.html).

- Case « Je viens seulement pour la journée (sans nuit) » : un seul jour à choisir.
- Une journée occupe la date entière : ni arrivée ni départ d'un autre groupe ce jour-là.
- Elle s'affiche « Réservé » ou « En attente », avec la mention « journée ».
- Heure d'arrivée de 8:00 à 20:00, par demi-heure.

### Règles

Autorisée : `date_fin = date_debut`, `nb_nuits = 0`, sans taxe de séjour. Facturation : [facturation.md §4.1 bis](facturation.md). Les personnes vont dans « Présence journée » (catégorie de référence), avec `min_personnes_total = min_personnes_journee`.

## Hors périmètre

- Paiement en ligne de l'acompte.
- Envoi automatique du bon de réservation.
- Autres fonctions du plugin (paiements, saisons tarifaires, synchronisation iCal ou Google).
