# Specs techniques — LocaGest (WordPress Plugin)

## Stack technique

| Composant | Choix | Justification |
|---|---|---|
| Plateforme | **WordPress 6.x** | Hébergement mutualisé simple, familier pour l'association, déploiement sans infrastructure AWS |
| Langage backend | **PHP 8.2+** | Exigé par WordPress, support natif types union, fibers, attributs |
| Base de données | **MySQL 8 / MariaDB 10.6+** | Fourni par WordPress, ACID sur InnoDB |
| Migrations | **dbDelta() WordPress** | Fonction native WP pour les CREATE/ALTER TABLE idempotents |
| PDF | **DOMPDF 2.x** | Génération PDF depuis HTML/CSS côté PHP, charte UCJG Salm |
| Stockage fichiers | **WordPress Uploads** (`wp-content/uploads/locagest/`) | PDFs factures + photos chèques, URLs signées via token temporaire |
| Email | **wp_mail() + PHPMailer** | Natif WordPress, SMTP configurable via plugin tiers |
| Auth | **WordPress Roles & Capabilities + JWT** | Rôles personnalisés, JWT via `firebase/php-jwt` pour l'API REST |
| API | **WordPress REST API** (`/wp-json/locagest/v1/`) | Standard WP, routing natif, middleware auth |
| Dépendances | **Composer** | Gestion des dépendances PHP (DOMPDF, JWT, PHPUnit…) |
| Tests | **PHPUnit 11 + WP_Mock** | Tests unitaires et intégration WordPress |

---

## Modèle de données (MySQL)

### Préfixe des tables

Toutes les tables utilisent le préfixe WordPress (`$wpdb->prefix`) suivi de `locagest_` :
`{$wpdb->prefix}locagest_config_site`, `{$wpdb->prefix}locagest_sejour`, etc.

### Tables principales

```
locagest_config_site          Clé-valeur : tarifs énergie, taxe, IBAN, délais, email resp.
locagest_tarif_personne       Catégories de prix/personne/nuit (gérés par le Trésorier)
locagest_config_item          Items facturables du catalogue (casse, locations, services)
locagest_locataire            Profil locataire (upsert par email)
locagest_sejour               Séjour — entité centrale
locagest_sejour_categorie     Catégories de personnes appliquées à un séjour (avec snapshot des prix)
locagest_ligne_sejour         Lignes de facture (HEBERGEMENT, ENERGIE, TAXE, SUPPLEMENT, LIBRE)
locagest_facture              Facture générée (1 par séjour)
locagest_paiement             Paiements encaissés (N par séjour)
locagest_demande_cb           Liens de paiement CB (jeton, montant, objet)
locagest_checkout_cb          Checkouts HelloAsso d'un lien, en attente ou payés
locagest_facture_sequence     Numérotation FAC-YYYY-NNN atomique par année
locagest_checklist            Listes de contrôle (gérées par l'Administrateur)
locagest_checklist_item       Items d'une liste (CASE, NOMBRE, TEXTE, LITRES, TEMPERATURE, POUBELLES, POUBELLES_ORDURES, POUBELLES_RECYCLABLE), avec texte d'aide
locagest_checklist_saisie     Valeurs saisies par séjour et par item (sans snapshot)
locagest_compte_rendu         Compte-rendu d'un séjour (un par séjour)
locagest_photo                Photos jointes (`objet`, `objet_id`) ; fichiers dans uploads/locagest/photos, non chiffrés
locagest_piece_categorie      Catégories de pièces (configurables, retrait logique)
locagest_piece                Pièces de la maison (retrait logique)
locagest_travail              Signalements de travaux
locagest_travail_reponse      Réponses : statut et commentaire
locagest_bon_reservation      Bons de réservation générés (le dernier est valide)
locagest_bon_sequence         Numérotation BR-YYYY-NNN atomique par année
```

### Règle d'or — snapshots

Lors de la création d'un séjour, les champs `nom_snapshot` et `prix_nuit_snapshot` sont **copiés** depuis `locagest_tarif_personne` dans `locagest_sejour_categorie`. Si le Trésorier modifie un tarif ultérieurement, les factures existantes ne sont **jamais affectées**.

> ⚠️ **Ne jamais rejoindre `locagest_tarif_personne` pour calculer une facture — toujours lire les snapshots.**

### Migrations avec dbDelta()

```php
// Déclenchées à l'activation du plugin via register_activation_hook()
// et lors des mises à jour via la variable d'option locagest_db_version

// fichiers dans includes/db/
// migration-1.0.0.php    Schéma complet + données initiales
// migration-1.1.0.php    Contrainte UNIQUE email + index FULLTEXT recherche
```

Les migrations sont idempotentes : `dbDelta()` crée ou met à jour les tables sans supprimer les données existantes. Jamais de modification manuelle en base de production — tout changement passe par un fichier de migration versionné.

---

## Authentification et rôles

### Rôles WordPress personnalisés

Créés à l'activation du plugin, supprimés à la désactivation :

| Rôle WordPress | Correspondance métier |
|---|---|
| `locagest_gardien` | Gardien |
| `locagest_resp_location` | Responsable location |
| `locagest_tresorier` | Trésorier |
| `locagest_administrateur` | Administrateur |

Un utilisateur WordPress peut avoir plusieurs rôles LocaGest (ex: trésorier + gardien).

### Auth de l'API REST

- **JWT stateless** via `firebase/php-jwt` : le frontend obtient un token via `POST /wp-json/locagest/v1/auth/token`
- Token signé avec la `AUTH_KEY` de `wp-config.php`, durée de vie configurable (défaut : 24h)
- Chaque requête REST porte le header `Authorization: Bearer <token>`
- Vérification du rôle dans chaque `permission_callback` des routes REST

---

### Points de montage de l'application React

- Administration : menu « LocaGest » (`HashRouter`).
- Page du site : shortcode `[locagest_gardien]` (`MemoryRouter`, pour que les ancres du thème ne changent pas d'écran). La page porte un JWT personnel : `DONOTCACHEPAGE` et `nocache_headers()`. Le shortcode doit être placé dans le contenu de la page (pas un widget), une seule fois.
- Le jeton de cette page est limité au rôle gardien (`require_auth` retient les rôles communs au jeton et au compte). Les styles globaux sont limités à `#locagest-root` pour ne pas modifier le thème. Le thème peut en revanche influer sur l'application : à vérifier sur le site de test.

## Structure du projet (plugin WordPress)

```
wp-content/plugins/locagest/
├── locagest.php                              Fichier principal (en-tête plugin, bootstrap)
├── composer.json                             Dépendances PHP (dompdf, jwt, phpunit...)
├── composer.lock
├── vendor/                                   Dépendances (gitignored sauf si build packagé)
├── includes/
│   ├── class-locagest-plugin.php             Bootstrap : hooks, init, activation/désactivation
│   ├── api/
│   │   ├── class-locagest-auth-controller.php     POST /auth/token
│   │   ├── class-locagest-sejour-controller.php   Routes séjours, lignes, factures, paiements
│   │   └── class-locagest-admin-controller.php    Routes admin : tarifs, items, config
│   ├── domain/
│   │   ├── class-locagest-sejour.php
│   │   ├── class-locagest-sejour-categorie.php    Tarif appliqué (avec snapshots)
│   │   ├── class-locagest-ligne-sejour.php
│   │   ├── class-locagest-facture.php
│   │   ├── class-locagest-paiement.php
│   │   ├── class-locagest-tarif-personne.php
│   │   ├── class-locagest-config-item.php
│   │   ├── class-locagest-locataire.php
│   │   └── enums/                                 StatutSejour, TypeLigne, StatutLigne, ...
│   ├── repository/
│   │   ├── class-locagest-sejour-repository.php
│   │   ├── class-locagest-sejour-categorie-repository.php
│   │   ├── class-locagest-ligne-sejour-repository.php   Inclut delete_by_type()
│   │   ├── class-locagest-facture-repository.php        Inclut next_numero() atomique
│   │   ├── class-locagest-locataire-repository.php      Inclut upsert_by_email()
│   │   └── class-locagest-config-repositories.php       ConfigSiteRepo + TarifPersonneRepo + ConfigItemRepo
│   ├── service/
│   │   ├── class-locagest-facture-calcul-service.php    ⭐ Toute la logique de calcul
│   │   ├── class-locagest-facture-service.php           Orchestration génération + PDF + uploads + email
│   │   ├── class-locagest-sejour-service.php            Création séjour + snapshot catégories
│   │   ├── class-locagest-config-item-service.php       CRUD catalogue
│   │   ├── class-locagest-paiement-service.php          Encaissement + photo upload + marquage PAYEE
│   │   ├── class-locagest-pdf-service.php               Génération PDF avec DOMPDF (charte UCJG)
│   │   ├── class-locagest-file-service.php              Upload PDF/photos, URLs temporaires signées
│   │   └── class-locagest-email-service.php             Envoi wp_mail() avec PDF en PJ
│   ├── db/
│   │   ├── migration-1.0.0.php                          Schéma complet + données initiales
│   │   └── migration-1.1.0.php                          Contrainte UNIQUE email + index FULLTEXT
│   └── utils/
│       └── class-locagest-exception-handler.php         Mapping exceptions → WP_Error JSON
└── tests/
    └── unit/
        └── FactureCalculServiceTest.php                 PHPUnit — logique de calcul
```

---

## Standard de code DATABASE

- SQL préparé via `$wpdb->prepare()` : **jamais d'interpolation directe** dans les requêtes (prévention injection SQL)
- Transactions MySQL (`$wpdb->query('START TRANSACTION')`) pour les opérations critiques : création séjour + snapshot, génération facture + numéro + PDF + email
- Indexation appropriée : `FULLTEXT` sur `locataire.email` et `nom` pour la recherche rapide ; index sur `sejour_id` dans `ligne_sejour` pour les calculs
- Contraintes d'intégrité : `UNIQUE(email)` sur `locataire`, `CHECK (prix_total >= 0)` sur `ligne_sejour`, `FOREIGN KEY` pour les liaisons
- Séparation claire entre données de configuration (tarifs, items) et données transactionnelles (séjours, factures, paiements)
- Toujours utiliser `dbDelta()` pour les migrations, jamais de DDL manuel sur la production

---

## Standard de code BACKEND

### Architecture

Architecture en couches, séparation claire des responsabilités :

- **Controllers** (`api/`) : enregistrement des routes REST (`register_rest_route()`), validation des requêtes, orchestration des services, `permission_callback` par rôle
- **Services** (`service/`) : logique métier, calculs, intégrations (PDF, uploads, email)
- **Repositories** (`repository/`) : accès aux données via `$wpdb`, méthodes spécifiques (`find_by_email()`, `delete_by_type()`, `next_numero()`)
- **Domain** (`domain/`) : objets métier (classes PHP typées), jamais de SQL direct
- **Utils** (`utils/`) : gestion globale des exceptions → `WP_Error`

### Logging

- Utiliser `error_log()` avec préfixe `[LocaGest]` en développement
- En production, logguer via un hook WordPress ou un service dédié (ex: WC_Logger style)
- Jamais de `var_dump()` ou `print_r()` laissés dans le code livré
- Niveau de log explicite dans le message : `[INFO]`, `[ERROR]`, `[DEBUG]`

### API REST WordPress

- Routes versionnées : namespace `locagest/v1` (`/wp-json/locagest/v1/...`)
- Correspondance avec l'API Java existante (mêmes routes, même contrat JSON) — voir `api.md`
- Méthodes HTTP appropriées (GET, POST, PUT, PATCH, DELETE)
- Statuts HTTP corrects : 200, 201, 204, 400, 401, 403, 404, 409, 500
  - 409 CONFLICT pour recalcul d'une facture `EMISE` ou `PAYEE`
  - 403 Forbidden pour accès rôle insuffisant
  - 401 Unauthorized pour token absent ou expiré
- `permission_callback` obligatoire sur **toutes** les routes (jamais `'__return_true'` sur des routes sensibles)
- Les réponses sont toujours `WP_REST_Response` avec corps JSON ; les erreurs utilisent `WP_Error`
- Validation des paramètres dans le `args` de `register_rest_route()` (type, required, sanitize_callback, validate_callback)

### Nommage PHP (PSR-12 + conventions WordPress)

- `snake_case` pour fonctions, variables, méthodes, noms de fichiers
- `PascalCase` pour les noms de classes
- `UPPER_SNAKE_CASE` pour les constantes
- Préfixe `locagest_` sur toutes les fonctions globales, hooks, options, transients (évite les collisions avec d'autres plugins)
- Noms explicites : `calculate_total_with_tax()`, `find_by_email()`, `$sejour_repository`, `FactureCalculService`
- Enums PHP 8.1+ (`enum StatutSejour : string { case ACTIF = 'ACTIF'; ... }`)

### Commentaires

- PHPDoc pour toutes les méthodes publiques (controllers + services) : `@param`, `@return`, `@throws`
- Commentaires inline uniquement pour la logique métier complexe (le POURQUOI, pas le QUOI)
- Pas de commentaires évidents ni de séparateurs cosmétiques (`// ---`)
- Les regex doivent être commentées : but, cas couverts, exemples input/output

### Gestion des exceptions et erreurs

- Classes d'exception personnalisées dans `includes/utils/exceptions/` :
  `SejourNotFoundException`, `InvalidInputException`, `UnauthorizedAccessException`, `FactureGenerationException`, `ImmuabiliteFactureException`
- `class-locagest-exception-handler.php` mappe les exceptions en `WP_Error` avec code HTTP approprié et message compréhensible
- Messages d'erreur utilisateur précis : "Le séjour #123 n'existe pas", "La date de fin doit être après la date de début"
- Erreurs inattendues : message générique vers l'utilisateur + log détaillé côté serveur
- Règle d'or d'immuabilité : toute tentative de modification d'une facture `EMISE` ou `PAYEE` lève `ImmuabiliteFactureException` → 409

### Tests

> **Règles obligatoires — s'appliquent à chaque PR :**
> 1. **Happy path obligatoire** : tout nouveau code (front, back, intégration, unitaire) doit être couvert par au moins un test du cas nominal ("tout se passe bien").
> 2. **Couverture minimale globale : 80 %** — valable pour toutes les couches (TU backend, TI backend, TU frontend, E2E).
> Ces deux règles sont des critères de fusion : une PR qui les viole ne peut pas être mergée.

#### Unitaires (PHPUnit 11)

- `WP_Mock` pour mocker les fonctions WordPress sans charger le core complet
- Tests ciblés sur la logique métier pure (ex: `FactureCalculServiceTest`)
- **Couverture minimale : 80 % en TU**
- Cas nominaux (happy path) + cas d'erreur + règles d'immuabilité

#### Intégration (WP_UnitTestCase)

- Tests avec une base WordPress de test (`WP_UnitTestCase` + fixtures SQL)
- Tests des routes REST avec `WP_REST_Request` / `WP_REST_Server`
- **Couverture minimale : 80 % en TI**
  - **Tous les cas d'usage "heureux" (happy path) sont obligatoires** : création séjour → génération facture → encaissement
  - Erreurs courantes (saisie incorrecte, rôle insuffisant)

---

## Standard de code FRONTEND

> **Choix retenu : React SPA** — le frontend React existant consomme l'API REST WordPress (`/wp-json/locagest/v1/`). Seul l'auth change : JWT WordPress (`firebase/php-jwt`) au lieu d'AWS Cognito. Les changements frontend sont limités à la couche d'authentification et aux URLs d'API.

Les règles suivantes s'appliquent :

- React fonctionnel avec hooks, pas de classes
- Structure de projet claire (`components/`, `services/`, `utils/`, ...)
- Design "mobile-first", responsive, avec les maquettes HTML comme référence
- Gestion des erreurs utilisateur avec messages clairs et feedbacks visuels
- Formulaire : indiquer les champs obligatoires (astérisque ou message d'erreur + cadre rouge si invalide)
- Tests unitaires avec Vitest + React Testing Library pour les composants critiques
- Tests end-to-end avec Playwright dans `/e2e-tests/`
- Accessibilité : labels sur les champs, contrastes, navigation clavier
- Vérifier systématiquement la cohérence des noms et formats entre frontend et API REST

#### Couverture des tests frontend
- Au moins **80 % en TU** (seuil global du projet — voir règles obligatoires ci-dessus)
- **Happy path obligatoire** : chaque composant ou service modifié doit avoir au moins un test E2E ou TU couvrant le cas nominal
- Les tests E2E couvrent **obligatoirement** tous les cas d'usage "heureux"

---

### Bouton « précédent » du navigateur

- « Précédent » revient à l'écran précédent de l'application : écran ou étape du gardien, onglet, fiche de travaux et sa modification, planning et horaires de garde, étapes d'une correction, « Nouveautés » ; il ferme d'abord la fenêtre ouverte. Depuis le premier écran, il quitte la page.
- Tout nouvel écran ou sous-écran utilise `useEtatHistorique` (à la place de `useState`), toute nouvelle fenêtre `useRetourFerme`. L'URL n'est pas modifiée : cela fonctionne aussi dans une page du site (`useRouteDansHistorique`).
- Les petits ajouts dans l'écran (signaler depuis la checklist ou le compte-rendu) n'ajoutent pas d'entrée.
- Une ancre du thème ne change pas d'écran.
- Après un encaissement, « précédent » revient à la liste des séjours, jamais à la saisie.

## Configuration et variables d'environnement

Contrairement à la version Lambda, la config est stockée dans `wp-config.php` ou via des constantes définies dans le fichier principal du plugin :

```php
// wp-config.php (ou .env via un plugin comme WP Dotenv)
define('LOCAGEST_JWT_SECRET', 'clé secrète distincte de AUTH_KEY');        // 32 caractères minimum
define('LOCAGEST_ENCRYPTION_KEY', 'clé de chiffrement des fichiers');        // 32 caractères minimum, obligatoire
define('LOCAGEST_HELLOASSO_ORGANISATION', 'identifiant');       // paiement CB
define('LOCAGEST_HELLOASSO_CLIENT_ID', '...');
define('LOCAGEST_HELLOASSO_CLIENT_SECRET', '...');
define('LOCAGEST_HELLOASSO_SANDBOX', true);                   // serveur de test SEULEMENT : bac à sable HelloAsso
define('LOCAGEST_SES_FROM', 'noreply@ucjgsalm.org');  // ou via wp_mail settings
define('LOCAGEST_PDF_DIR', WP_CONTENT_DIR . '/uploads/locagest/factures/');
define('LOCAGEST_CHEQUE_DIR', WP_CONTENT_DIR . '/uploads/locagest/cheques/');
```

La table `locagest_config_site` (clé-valeur en base) stocke les paramètres métier modifiables par le trésorier (tarifs énergie, IBAN, délais, email resp.).

---

## Sécurité et traçabilité

- **Authentification** : JWT sur toutes les routes, sauf `/auth/token` et `/files/download` (lien signé valable 15 min). `RoutesProtegeesTest` le vérifie. Les rôles sont relus en base à chaque requête.
- **Force brute** : 5 échecs (par compte et IP) bloquent 15 min, sur `/auth/token` (429), `wp-login.php` et `xmlrpc.php`.
- **Fichiers** (factures, bons, photos de chèques) : chiffrés au repos (`sodium_crypto_secretbox`), noms non devinables, accès HTTP direct interdit par `.htaccess`. Sous Nginx, ajouter la règle `location ^~ /wp-content/uploads/locagest/ { deny all; }`.
- **Clé de chiffrement** : à sauvegarder séparément de la base et des fichiers. Perdue ou changée, les fichiers sont irrécupérables. Sans elle, aucun fichier n'est écrit.
- **Non chiffré** : les données en base (coordonnées des locataires, IBAN de l'association).
- **Audit** (journal PHP) : préfixe `[LocaGest][AUDIT]` pour chaque connexion (réussie ou non) et chaque requête de modification (utilisateur, méthode, route, statut).

---

## Réservation en ligne *(TODO)*

Specs : [reservation_calendrier.md](spec_fonctionnelles/reservation_calendrier.md), [reprise_reservations.md](spec_fonctionnelles/reprise_reservations.md).

- **Pages publiques** : shortcodes `[locagest_reservation]` et `[locagest_disponibilites]`, React comme le reste du frontend, styles limités à la racine du module, mise en page par requêtes de conteneur.
- **Calendrier public** *(livré)* : point d'entrée Vite séparé `src/public.tsx`, sans jeton, routeur ni styles de l'application. Le shortcode `[locagest_disponibilites]` ne dépend pas de l'utilisateur : la page peut être mise en cache. L'état de chaque jour (demi-journées comprises) est calculé côté client à partir des intervalles reçus.
- **Routes publiques**, exceptions à l'authentification JWT (listées dans `RoutesProtegeesTest`) : `GET /disponibilites` (dates et états seuls) et, à venir, le dépôt d'une demande (validation serveur complète, anti-spam, limite par IP).
- **Concurrence** : vérification de disponibilité et création dans une même transaction verrouillée.
- **`SejourService::creer()`** : transactionnel, et ne doit plus écraser une fiche via `upsert_by_email()` pour une demande publique.
- **Emails et documents** : le rôle resp. location n'a que `read` ; les fichiers de la médiathèque lui sont listés par une route LocaGest dédiée, sans élargir ses droits WordPress. Textes saisis assainis (`wp_kses_post`) ; pièces jointes via `wp_mail()`.
- **Données** : table `periode_indisponible` (dates, motif ; la reprise y ajoutera `reprise_origine` `VARCHAR(50) NULL UNIQUE` : date ou saison d'origine) ; sur `sejour`, `reprise_booking_id` (`BIGINT UNSIGNED NULL`, `UNIQUE`), `facture_hors_locagest` (`TINYINT(1)`, défaut 0, fixée à la reprise ; ensuite le resp. location peut seulement la remettre à 0, tant qu'aucune facture n'existe, avec trace d'audit) et `coordonnees_declarees` (`TEXT NULL`, JSON ; non nulle → `409` sur le bon).
- **Reprise** : un seul service lit les tables du plugin, en lecture seule ; absentes, l'écran le dit.
- **Tarif « Présence journée »** : identifié par une clé de configuration contenant son id.

---

## Déploiement

Workflow `.github/workflows/deploy.yml` (« Déploiement »), lancé à la main depuis `main` uniquement : CI complète (dont tests d'intégration) et paquet → test (`staging`) → production (`prod`). Le même paquet est envoyé aux deux environnements ; la production n'est déployée que si le test a réussi.

Transfert SFTP sans shell. Le plugin est envoyé en entier dans `wp-content/locagest-nouveau`, puis échangé avec `wp-content/plugins/locagest` par deux renommages : WordPress ne charge jamais un plugin à moitié copié, et un envoi interrompu laisse l'ancienne version en place. Si le second renommage échoue, le script remet l'ancienne ; si la connexion est alors coupée, relancer le déploiement. Seule subsiste la fraction de seconde entre les deux renommages. Le dossier du plugin est remplacé : tout fichier ajouté à la main sur le serveur est perdu.

### Version et release notes

Calculées au démarrage de chaque déploiement à partir des PR fusionnées dans `main` depuis la dernière mise en production ; affichées dans le résumé du lancement, avant la validation de la production.

| Contenu depuis la dernière production | Version suivante |
|---|---|
| Aucune version en production | `1.0.0` |
| Titre avec `!` (`feat(api)!: …`) ou `BREAKING CHANGE:` dans la description | majeure |
| Au moins une PR `feat` | mineure |
| Autres changements | correctif |
| Aucun commit | inchangée |

Après le test : pré-version GitHub `vX.Y.Z-rc.N`. Après la production : release `vX.Y.Z`. La version est inscrite dans `locagest.php` du paquet déployé (visible dans les extensions WordPress) ; la valeur présente dans le dépôt n'est pas modifiée, le pipeline ne committe rien.

**Avant la première mise en production** : les notes d'une pré-version décrivent les changements depuis la pré-version précédente (sortie `notes_test`). Celles de la production 1.0.0, et le texte affiché dans l'application, restent « Première version. ».

**Dans l'application** : tous les rôles voient un lien « Nouveautés (version X.Y.Z) » (gardien : sur l'accueil seulement, pour ne pas perdre une saisie) qui liste toutes les versions. Le texte affiché vient de la section `## Note de version` de la description de chaque PR (modèle `.github/pull_request_template.md`) ; sans aucune ligne : « Améliorations techniques, sans changement visible. ». Il est repris en tête de la release GitHub (`## En bref`), d'où l'historique est relu à chaque déploiement : corriger cette section sur GitHub corrige l'application au déploiement suivant. Le pipeline écrit `plugin/frontend/src/data/versions.json` (vide dans le dépôt) avant le build. Le test et la production affichent le même numéro, sans suffixe `-rc.N`.

La production refuse un déploiement dépassé (une version plus récente est déjà en production). Les titres de PR doivent donc suivre `type(scope): description`.

### Réglages GitHub (par environnement)

| Nom | Type | Contenu |
|---|---|---|
| `SFTP_HOST` | variable | Serveur SFTP |
| `SFTP_PORT` | variable | Facultatif, 22 par défaut |
| `SFTP_USER` | variable | Utilisateur |
| `SFTP_REMOTE_DIR` | variable | Chemin finissant par `wp-content/plugins/locagest` |
| `SFTP_KNOWN_HOSTS` | variable | Sortie de `ssh-keyscan -p <port> <serveur>`, à vérifier auprès de l'hébergeur |
| `SFTP_PASSWORD` ou `SFTP_PRIVATE_KEY` | secret | L'un des deux |

Les environnements sont limités à la branche `main` ; `prod` attend la validation d'un relecteur, à donner après essai sur le test. Les valeurs `A_RENSEIGNER` sont à remplacer. Avec une clé privée, ajouter le secret `SFTP_PRIVATE_KEY` (il est alors utilisé à la place du mot de passe).

### Préparation d'un serveur (une seule fois)

- PHP 8.2 ou plus.
- Dans `wp-config.php` : `LOCAGEST_JWT_SECRET` et `LOCAGEST_ENCRYPTION_KEY`, différents entre test et production ; sauvegarder la clé de chiffrement à part.
- `.htaccess` : transmettre l'en-tête `Authorization` à PHP, sinon tous les appels authentifiés répondent 401 :
  ```apache
  <IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteCond %{HTTP:Authorization} .
  RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
  </IfModule>
  ```
- Après le premier déploiement, activer le plugin dans l'administration WordPress (crée les rôles et les tables). Les migrations suivantes sont automatiques.

Avant un déploiement en production comportant une migration, sauvegarder la base : il n'y a pas de retour arrière automatique.

---

## Décisions d'architecture

### Pourquoi WordPress ?

Hébergement mutualisé simple et économique, familier pour l'association. Pas besoin d'AWS Lambda + Aurora Serverless : un hébergeur standard avec PHP 8.2 et MySQL suffit. Le plugin expose une API REST standard, compatible avec le frontend React existant.

### Pourquoi MySQL plutôt que PostgreSQL ?

WordPress impose MySQL/MariaDB. Les agrégats multi-tarifs (prix moyen pondéré, minimum global) restent faisables en MySQL avec des GROUP BY et des sous-requêtes. L'absence de `RETURNING` en MySQL est compensée par `$wpdb->insert_id`.

### Pourquoi DOMPDF pour les PDFs ?

Bibliothèque PHP pure, sans dépendance système, installable via Composer. Génération depuis un template HTML/CSS, ce qui simplifie la mise en page avec la charte UCJG Salm.

## Signalement de bug (issues GitHub)

Constantes de `wp-config.php`, facultatives (sans elles, le signalement est désactivé) :

```php
define('LOCAGEST_GITHUB_REPO', 'RemiBajart1/salm-facture');
define('LOCAGEST_GITHUB_TOKEN', 'jeton du compte technique');
```

Compte technique : un compte GitHub dédié, **non** collaborateur du dépôt, avec un jeton *classic* limité à
`public_repo`. Il peut ouvrir des issues sur le dépôt public sans aucun droit sur le code ; GitHub ignore alors
l'étiquette `bug` (le titre commence par `[Bug]`). L'ajouter comme collaborateur rétablirait l'étiquette mais
donnerait au jeton, stocké sur le serveur web, le droit d'écrire dans le dépôt.
Autre possibilité : un jeton *fine-grained* du propriétaire, limité à ce dépôt et à « Issues : écriture » (l'étiquette
est posée, mais GitHub ne notifie pas le propriétaire de ses propres issues). Dépôt privé : seule cette seconde voie convient.
Renouveler le jeton avant son expiration : le journal PHP indique alors le statut 401.

Le texte saisi part dans un dépôt public : il est placé en bloc de code et les « @ » sont remplacés, pour qu'aucun
signalement ne mentionne un compte ni ne déclenche le workflow `claude.yml`.
