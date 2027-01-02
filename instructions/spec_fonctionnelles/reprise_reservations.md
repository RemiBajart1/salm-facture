# Reprise des réservations de WP Booking Calendar *(TODO)*

Voir [reservation_calendrier.md](reservation_calendrier.md). LocaGest **lit** les tables du plugin, dans la même base WordPress, et n'y écrit jamais. Les points *(proposé)* ne sont pas validés.

## Périmètre

| Réservation (hors corbeille) | Reprise |
|---|---|
| À venir ou en cours, approuvée | `PLANIFIE` |
| À venir ou en cours, en attente | `NON_CONFIRME` |
| Terminée, approuvée, arrivée à partir du 01/01/2027 | `PLANIFIE` |
| Terminée, arrivée avant le 01/01/2027 | seulement par identifiant, à la demande du resp. location (problème de facturation) |
| Terminée, jamais approuvée | *(proposé)* seulement par identifiant |
| Corbeille | *(proposé)* jamais |
| Dates fermées à venir | [dates indisponibles](reservation_calendrier.md#dates-indisponibles), motif « Reprise de l'ancien calendrier » *(proposé)* |

Volumes relevés sur la base de **test** le 02/01/2027 (à revérifier en production) : 30 approuvées et 5 en attente à venir, environ 530 réservations au total depuis 2017.

## Écran « Reprise » (resp. location)

1. **Prévisualisation** sans écriture : chaque réservation éligible, avec ce qui sera créé et les anomalies.
   Avant enregistrement, le resp. location peut **modifier les tarifs et le nombre de personnes** de chaque réservation.
2. **Reprendre** : tout le périmètre, ou une sélection.
3. **Ajouter par identifiant** : un ou plusieurs `booking_id` (le numéro affiché dans le plugin).
4. Compte-rendu : créés, ignorés (et pourquoi), en erreur.

Relançable sans doublon : une réservation déjà reprise est ignorée, de même qu'une période indisponible, qui garde une référence unique à son origine. Une réservation en erreur ne bloque pas les autres et ne laisse rien à moitié créé. Chaque reprise est tracée dans le journal d'audit. Aucun email n'est envoyé.

## Déjà facturé hors LocaGest

Case modifiable par le resp. location avant enregistrement, cochée par défaut pour un séjour terminé, décochée sinon.

- Cochée : aucune facture possible (`409`), séjour exclu des totaux et du CA.
- Décochée : séjour facturable normalement, par exemple quand il est repris pour un problème de facturation.
- Cochée à tort : le resp. location peut la **décocher depuis la fiche du séjour**, tant qu'aucune facture n'existe ; l'action est tracée dans le journal d'audit. Elle ne peut pas y être recochée *(proposé)*.

## Tables lues (préfixe WordPress, `mod921_` sur le test)

| Table | Colonnes utiles |
|---|---|
| `booking` | `booking_id`, `form`, `trash`, `creation_date`, `remark` |
| `bookingdates` | `booking_id`, `booking_date`, `approved` |
| `booking_dates_props` | `calendar_date`, `prop_name = date_status`, `prop_value = unavailable` |
| `booking_seasons` | fermetures de fin d'année (PHP sérialisé), activées par `booking_types_meta.availability` (à lire avec `allowed_classes => false`) ; les périodes à venir sont reprises une fois |

- **Dates** : une ligne par jour. Arrivée = première date (heure `14:00:01`), départ = dernière (`12:00:02`), jours intermédiaires à `00:00:00`.
- **État** : `approved > 0` = approuvée ; `trash = 1` = corbeille (`is_trash` n'est pas l'indicateur).
- `status`, `pay_status` et `cost` ne sont pas repris.

## Format de `form`

Champs séparés par `~`, chacun `type^nom^valeur`.

- Noms : `organisation1`, `name1`, `secondname1`, `email1`, `phone1`, `adresse1`, `codepostal1`, `ville1`, `pays1`, `typedegroupe1`, `objet1`, `visitors1`, `HeureArriveePrevue1`, `details1`, `cgv1[]`, `Gardien1`.
- Depuis octobre 2025, des doubles `*_val1` coexistent avec les mêmes valeurs : on lit les champs sans `_val`.
- Les valeurs contiennent des entités HTML, parfois encodées deux fois (`&amp;#39;`) : à décoder.
- Selon l'ancienneté, des champs manquent ou sont vides (52 emails vides sur 532).

## Transformation

[Correspondance des données](reservation_calendrier.md#correspondance-des-données), avec en plus :

| Cas | Règle |
|---|---|
| Une seule date dans `bookingdates` (aucun cas sur la base de test le 02/01/2027) | *(proposé)* signalée en prévisualisation ; le resp. location confirme qu'il s'agit d'une journée ou corrige les dates |
| Nombre de personnes hors de 1 à 69 (l'historique va jusqu'à 70) | signalé en prévisualisation ; le resp. location le corrige avant de reprendre |
| Heure d'arrivée | `1400`, `14h`, `14`, `14:00` → 14:00 ; illisible → vide, saisie d'origine dans `notes` ; autres minutes (16:45) conservées *(proposé)* |
| `Gardien1`, `remark` | ajoutés à `notes` *(proposé)* |
| Email vide ou invalide | signalé en prévisualisation ; le resp. location le complète avant de reprendre |
| Même email dans plusieurs réservations reprises | *(proposé)* une seule fiche, avec les coordonnées de la demande la plus récente |
| Fiche déjà présente dans LocaGest | jamais écrasée ; [coordonnées différentes](reservation_calendrier.md#coordonnées-différentes-de-la-fiche-connue) |
| Séjour LocaGest déjà saisi aux mêmes dates | rien n'est créé ; le resp. location rattache la réservation au séjour |
| Tarifs | proposés aux valeurs du jour, **modifiables avant enregistrement**, puis figés en snapshot |
| Séjour terminé | facturé séparément : case **« Déjà facturé hors LocaGest »** cochée par défaut (voir ci-dessous) |

## Mise en service

1. Sauvegarder la base.
2. Déployer LocaGest ; prévisualiser et corriger les anomalies.
3. Retirer l'ancien formulaire de la page (plus aucune nouvelle demande).
4. Lancer la reprise, vérifier les dates à venir contre l'ancien calendrier.
5. Publier `[locagest_reservation]` sur la page.
6. **Désactiver** le plugin sans le supprimer : ses tables restent nécessaires à la reprise par identifiant. Vérifier qu'il n'efface pas ses données à la désinstallation.

## À trancher

Les points *(proposé)* ci-dessus.
