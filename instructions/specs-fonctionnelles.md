# Specs fonctionnelles — LocaGest

## Contexte métier

UCJG Salm loue une maison de vacances à la semaine.
> 53 rue du Haut-Fourneau, 67130 Grandfontaine

### Rôles

Les rôles sont gérés par **AWS Cognito** (groupes : `tresorier`, `resp_location`, `gardien`).

Un utilisateur peut avoir plusieurs rôles (ex : un trésorier peut aussi être gardien).
Les écrans, routes et API accessibles s'adaptent en fonction des rôles de l'utilisateur connecté. Le détail est donné dans chaque module ci-dessous.

Les rôles sont positifs ("ALLOW_FIRST") : ils donnent accès à des fonctionnalités, mais il n'y a pas de rôle "interdit" ou "restreint". Par exemple, un utilisateur sans rôle "gardien" n'a simplement pas accès aux fonctionnalités réservées aux gardiens, mais il n'est pas explicitement interdit d'accéder à ces fonctionnalités si un autre rôle lui accorde ces permissions.

Un utilisateur connecté à WordPress sans aucun rôle LocaGest qui ouvre le menu LocaGest voit un message d'erreur qui liste les rôles à demander à un administrateur du site. L'application n'est pas chargée.

Le trésorier et le responsable location peuvent aussi être gardiens. Les rôles LocaGest se cumulent avec les rôles WordPress standards, qui sont ignorés par l'application. L'application a un menu unique, sans menus par rôle : chaque entrée est visible selon les droits du compte. Le premier écran visible sert d'accueil ; un compte qui n'a qu'un écran (gardien seul) ne voit pas de menu.

| Entrée | Rôles |
|---|---|
| Tableau de bord | trésorier |
| Mes séjours | gardien |
| Nouveau séjour, Planning des gardes, Dates indisponibles | resp. location |
| Séjours & factures | resp. location, trésorier |
| Configuration (sous-onglets, voir [configuration.md](spec_fonctionnelles/configuration.md)) | trésorier, resp. location, administrateur |

Pour les comptes ayant un rôle LocaGest, LocaGest est accessible par la barre du haut de WordPress (dans l'administration comme sur le site, quand la barre est affichée) et, dans l'administration, par le menu de gauche.

Le bouton de la barre du haut déroule les mêmes entrées, et les sous-onglets sous « Configuration ». Avec une seule entrée, c'est un simple lien.

> **Règle pour toute évolution :** chaque nouvelle page ou nouvel onglet (ajout, renommage, suppression, changement de droits) doit être répercuté dans ce menu (`Plugin::PAGES_MENU` et dans `src/utils/menu.ts`).

#### Vue gardien dans une page du site

En plus du menu d'administration, la vue gardien s'affiche dans toute page du site contenant le shortcode `[locagest_gardien]`.

- Visiteur non connecté : lien de connexion, qui ramène sur la page.
- Compte sans rôle gardien : message indiquant le rôle à demander, application non chargée.
- Compte avec le rôle gardien : vue gardien uniquement, avec les seuls droits du gardien, même s'il possède d'autres rôles. Cette limite vaut pour la page, pas pour le compte : ses autres rôles restent utilisables dans l'administration.

#### Signaler un problème

Tout utilisateur ayant un rôle LocaGest peut signaler un bug depuis l'application (« Signaler un problème »), sans compte GitHub.

- Saisie : ce qu'il faisait, ce qui s'est passé, ce qui aurait dû se passer. Environnement, profil, numéro d'utilisateur, page, date et navigateur sont ajoutés automatiquement.
- **Aucune donnée personnelle** : rappel à l'écran, confirmation obligatoire, et refus des e-mails, numéros de téléphone et IBAN. Les noms ne sont pas détectables.
- 5 signalements par heure et par utilisateur.
- Le bouton n'apparaît que si le site est réglé (voir specs techniques).

#### Matrice rôle / fonctionnalité

| Fonctionnalité | Gardien | Resp. location                          | Trésorier | Administrateur |
|---|---|-----------------------------------------|---|---|
| **Facturation — séjour en cours** | ✏️ Saisie (effectifs réels, suppléments, paiement) | 👁️ Lecture                             | 👁️ Lecture | ❌ |
| **Liste des séjours** | 👁️ Lecture (tous) | ✏️ Lecture + création/modification/réouverture | 📊 Dashboard · ✏️ Modification/réouverture | ❌ |
| **Réservation en ligne** *(TODO)* (dates indisponibles, emails et documents, reprise) | 👁️ Dates indisponibles et motif | ✏️ Réglage complet | ❌ | ❌ |
| **Bon de réservation** | 👁️ Bon valide, après confirmation | ✏️ Confirmation, génération | ❌ | ❌ |
| **Nouveau séjour** | ❌ | ✏️ Création, édition bon de réservation | ❌ | ❌ |
| **Configuration** (tarifs hébergement, config globale) | ❌ | ❌                                       | ✏️ Écriture complète | ❌ |
| **Suppléments catalogue** | 👁️ Voir le catalogue · ✏️ Saisie (items catalogue + saisies libres) | 👁️ Voir le catalogue                    | ✏️ Gestion catalogue · ✉️ Alerte saisie libre | ✏️ Gestion catalogue · ✉️ Alerte saisie libre |
| **Pièces de la maison** | ❌ | ❌ | ❌ | ✏️ Configuration (catégories, pièces, ordre) |
| **Checklist** | ✏️ Saisie (gardiens du séjour) · 👁️ Lecture | ❌                                       | ❌ | ✏️ Gestion des listes (ajout/modif/suppression/ordre) |
| **Compte-rendu de séjour** | 👁️ Lecture · ✏️ Saisie par les gardiens du séjour jusqu'au séjour suivant | 👁️ Lecture                             | ❌ | ❌ |
| **Travaux** | 👁️ Voir les signalements · ✏️ Signaler + modifier (avant changement statut/réponse) · ✏️ Répondre/changer statut | ❌                                       | ❌ | ❌ |
| **Planning des gardes** | 👁️ Liste séjours · ✏️ Prise de garde, réservation de dates, désistement | ✏️ Gestion complète | ❌ | ❌ |

> Arbitrages et précisions : [decisions.md](spec_fonctionnelles/decisions.md).
>
> **Légende :** ✏️ Lecture + écriture · 👁️ Lecture seule · ❌ Pas d'accès

## Saisie des nombres

Règle commune à tous les écrans (les gardiens ne sont pas à l'aise avec l'informatique) :

| Champ | Admis |
|---|---|
| Effectifs, quantités, minimum de personnes, litres de fioul, n° de chèque, réglages entiers | chiffres seuls |
| Montants (supplément libre, prix, acompte, taxes, énergie), relevés de checklist | chiffres et une virgule ou un point, 2 décimales au plus |
| Téléphone | chiffres, espaces, `+ ( ) . -` |

- Un réglage numérique ne peut pas être laissé vide.
- Aucune valeur négative n'est saisissable (les montants négatifs des avoirs et remboursements sont calculés).
- Un caractère refusé est ignoré et un message sous le champ l'explique. Espaces et « € » sont retirés sans message.
- Une saisie libre de supplément commencée doit avoir une description **et** un montant, sinon le récapitulatif est bloqué.
- Le serveur refuse aussi (400) les nombres négatifs ou illisibles.

## Textes à variables

Règle commune à tout texte modifiable contenant des variables (emails aujourd'hui, documents demain).

- Syntaxe : `{nom_de_variable}`, en français, sans accent.
- Un bouton **(?)** à côté du champ ouvre la liste des variables utilisables **dans ce champ** : nom, signification, exemple.
- La liste affichée et les variables réellement remplacées viennent de la même source.
- Les valeurs insérées sont échappées.

## Modules

- [Facturation](spec_fonctionnelles/facturation.md) — règles de calcul, immuabilité, suppléments
- [Séjours](spec_fonctionnelles/sejours.md) — liste, création, saisie gardien, facturation séjour en cours
- [Réservation en ligne](spec_fonctionnelles/reservation_calendrier.md) *(TODO)* — calendrier et formulaire publics
- [Reprise des réservations](spec_fonctionnelles/reprise_reservations.md) *(TODO)* — depuis WP Booking Calendar
- [Configuration](spec_fonctionnelles/configuration.md) — tarifs hébergement, config globale *(trésorier)*
- [Suppléments catalogue](spec_fonctionnelles/supplements_catalogue.md) — catalogue, saisies libres et leur alerte, snapshot
- [Checklist](spec_fonctionnelles/checklist.md) *(TODO)* — gestion des listes et saisie par le gardien
- [Compte-rendu de séjour](spec_fonctionnelles/compte_rendu_sejour.md) — saisie gardien, relevés, consultation
- [Travaux](spec_fonctionnelles/travaux.md) — signalement, suivi, résolution
- [Planning des gardes](spec_fonctionnelles/planning_gardes.md) — prise de garde, désistement, rappels
- [Paiement CB HelloAsso](spec_fonctionnelles/paiement_cb_helloasso.md) *(TODO)* — lien et QR code de paiement, confirmation, annulation
