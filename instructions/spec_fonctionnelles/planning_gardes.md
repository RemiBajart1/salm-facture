# Module — Planning des gardes

| Rôle | Accès |
|---|---|
| **Gardien** | ✏️ Prise de garde, désistement |
| **Gardien** | 👁 Liste des séjours passés, en cours et futurs, avec leurs gardiens |
| **Resp. location** | ✏️ Gestion complète du planning (onglet « Planning des gardes ») |

## Description

Gestion du planning des gardiens pour chaque séjour. Remplace l'excel partagé et les demandes par mail ou formulaire Google.

Un séjour peut avoir **plusieurs gardiens**. Leur nom (« Prénom I. ») apparaît sur la liste des séjours. La facture ne porte que leur **prénom** (voir [Facturation](facturation.md#45-bis-gardiens-sur-la-facture)).

## Réservation d'une date de garde (gardien)

- Le gardien réserve à l'avance un créneau : date et heure d'arrivée, date et heure de départ. Le prochain week-end est proposé, les dates restent libres.
- C'est une disponibilité pour garder : elle ne bloque pas la maison et n'apparaît pas dans le calendrier public. Un gardien qui veut la maison fait une réservation normale.
- Plusieurs gardiens peuvent réserver le même créneau. Gardiens et resp. location voient les réservations mêlées aux locations.
- Le gardien modifie ou annule son créneau tant qu'aucune location ne l'a transformé en garde. Un créneau sans location disparaît une fois passé.

### Affectation automatique

- Demande **non confirmée** sur le créneau : le resp. location voit « Un gardien s'est proposé » (liste, fiche, confirmation) et reçoit un e-mail à la réservation.
- **À la confirmation** (ou dès la réservation si la location est déjà confirmée), le gardien est affecté sans validation si son créneau couvre le **jour d'arrivée ou de départ** du groupe. Lui et le resp. location sont prévenus.
- Un créneau qui ne touche que le milieu d'une location est seulement signalé au resp. location.

## Présence à l'arrivée et au départ

**Un gardien doit toujours être présent à l'arrivée et au départ du groupe.**

- Une garde vaut pour tout le séjour (« Prendre ce séjour », ajout par le resp. location), sauf horaires précisés : « Préciser mes horaires » ou créneau réservé. Ces horaires incluent au moins le jour d'arrivée ou de départ.
- Heure du groupe inconnue : seul le jour compte.
- Des gardiens peuvent se relayer. Les alertes « Pas de gardien à l'arrivée » et « Pas de gardien au départ » sont visibles de tous. Le gardien aux horaires partiels voit « Attention, il faudra un autre gardien ».
- À 14 jours de l'arrivée, si l'arrivée ou le départ n'a personne (y compris aucun gardien), le resp. location reçoit un e-mail, une fois par date d'arrivée.

## Changements de la location

- Dates ou horaires modifiés, location annulée : les gardiens **restent affectés** et sont prévenus ; d'autres peuvent compléter.
- Après un déplacement de dates, le créneau réservé reste valable pour une autre location.
- Deux locations sur un même créneau n'arrivent normalement pas : chacune suit les règles ci-dessus.

## Prise de garde (gardien)

- Le gardien prend un séjour **confirmé**, en cours ou à venir : la garde est acquise **sans validation**. Le resp. location est prévenu par e-mail.
- Plusieurs gardiens peuvent s'ajouter ; aucun n'en retire un autre. Un gardien retiré par le resp. location peut reprendre le séjour.
- Séjour **terminé resté sans gardien** : prenable tant que son compte-rendu est ouvert (jusqu'à l'arrivée suivante).

### Désistement

- Le gardien se désiste tant que le séjour n'est pas commencé. Son créneau réservé sur ces dates est supprimé.
- Le resp. location est prévenu.
- Si l'arrivée est dans moins de 14 jours, **tous les autres gardiens** sont prévenus.

## Gestion du planning (resp. location)

- Ajouter un gardien à un séjour confirmé ; retirer un gardien (réaffecter = retirer puis ajouter).
- Un séjour non confirmé est masqué aux gardiens : pas de garde avant la confirmation.

<<<<<<< HEAD
### Vue calendrier

- Le planning (gardien et resp. location) se présente en **liste** ou en **calendrier**. Le calendrier est le composant du calendrier public des locations : deux mois si la place suffit, un sinon.
- Chaque date montre l'occupation (libre, réservée, en attente, arrivée, départ) et la garde : « ! » gardien manquant, « ✓ » gardien prévu, « G » gardien disponible. Le détail est aussi lu, jamais porté par la seule couleur.
- Toucher une date affiche ses locations et disponibilités sous le calendrier.
- Les dates indisponibles à la location n'y figurent pas.

||||||| 159c09e
=======
## Affichage

- Un séjour confirmé, en cours ou à venir, sans gardien porte un bandeau **« Pas encore de gardien »** (listes du gardien et du resp. location, planning).
- Carte du séjour côté gardien : « Prendre ce séjour » reste visible ; les autres actions sont regroupées sous « Actions ». Tous les boutons sont dans le cadre du séjour, sur mobile comme sur ordinateur.

>>>>>>> origin/feature/planning-affichage
## Notifications (e-mail uniquement, pas de SMS)

| Événement | Destinataire |
|---|---|
| Garde prise par un gardien, désistement | resp. location (`email_resp_location`) |
| Affectation ou retrait par le resp. location (retrait : séjour non terminé) | le gardien |
| Créneau réservé sur une demande non confirmée | resp. location |
| Affectation automatique | le gardien et le resp. location |
| Location modifiée (dates, horaires) ou annulée | les gardiens affectés |
| Arrivée ou départ sans gardien à 14 jours | resp. location |
| Désistement à moins de 14 jours | tous les autres gardiens |
| Rappels avant l'arrivée (8 jours et 1 jour, réglables par le trésorier) | les gardiens affectés |

Le rappel : « Vous êtes de garde pour le séjour du … au …, pensez à vérifier les comptes-rendus du séjour précédent. » Il est envoyé par le planificateur de WordPress (une fois par jour, déclenché par les visites du site).

## Droits de saisie liés au planning

Le [compte-rendu](compte_rendu_sejour.md) et la [checklist](checklist.md) ne sont modifiables que par les gardiens du séjour. La saisie de la facture reste ouverte à tout gardien.
