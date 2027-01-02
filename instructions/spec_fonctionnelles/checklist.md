# Module — Checklist

| Rôle               | Accès                                                        |
|--------------------|--------------------------------------------------------------|
| **Gardien**        | ✏️ Saisie — cocher/remplir les items pour un séjour          |
| **Gardien**        | 👁️ Voir les checklists des séjours passés                   |
| **Administrateur** | ✏️ Gestion des listes (ajout/modification/ordre/suppression) |

## Description

Checklists d'ouverture et de fermeture de la maison, en lien avec un séjour.
Plusieurs checklists sont possibles (ex : ouverture de la maison, arrivée du groupe, départ du groupe, fermeture), chacune avec ses propres items.

## Gestion des listes (administrateur)

L'administrateur peut :
- Créer/modifier/supprimer des checklists et leurs items
- Réordonner les groupes et items dans chaque groupe

> ⚠️ Pas de notion de snapshot les modifications affectent les séjours passés, en cours et à venir.
> Alerte si suppression d'un item contenant des données pour un ou plusieurs séjours.
> Une nouvelle checklist n'est pas affectée aux séjours passés, mais est automatiquement associée aux séjours à venir et en cours.

## Saisie par le gardien

La checklist suit les mêmes règles que le [compte-rendu](compte_rendu_sejour.md) : seuls les [gardiens du séjour](planning_gardes.md) la remplissent, de la date d'arrivée à l'arrivée du séjour confirmé suivant (au moins jusqu'au départ). Les autres gardiens la lisent.

## Signaler une intervention

Le bouton « Signaler une intervention nécessaire » de la checklist ouvre le formulaire d'un [travail](travaux.md), lié au séjour (non lié si le séjour est annulé ou non confirmé).

## Données par défaut
Ces items sont à préconfigurer lors de la création de la feature (mock + db initiale) :

**Ouverture de la maison**
- Ouverture du portail avant
- Si bus ou demande particulière : ouverture portail arrière
- Vérification propreté cuisine, réfectoire, salle de réunion, sanitaires RDC/étage, chambres, couloirs/escaliers, extérieur
- Température du chauffe-eau 1 (°C)
- Température du chauffe-eau 2 (°C)
- Nombre de poubelles d'ordures ménagères vidées par la collecte des déchets
- Nombre de poubelles de recyclable vidées par la collecte des déchets
- Relevé de la cuve à fioul (litres)
- Les poubelles sont rentrées / 2 poubelles en place à côté de la cuisine

**Arrivée du groupe**
- Présenter l'histoire de la maison et de l'association
- Faire un état des lieux avec le responsable du groupe avant installation
- Présenter les consignes de sécurité (évacuation, issues de secours…)
- Rappeler de remplir la liste des personnes présentes par chambre
- Consigne de départ (chambres rangées, poubelles vidées…)

**Pendant le séjour**
- Si déclenchement de l'alarme, vérifier l'évacuation du bâtiment
- Si appel aux pompiers, ouvrir portail arrière

**Au départ du groupe**
- Demander si tout s'est bien passé
- Vérification nettoyage cuisine, réfectoire, salle de réunion, sanitaires RDC/étage, chambres, couloirs/escaliers, extérieur
- Faire la facture et encaisser le paiement

**Fermeture de la maison**
- Fermeture de tous les volets
- Portes de toutes les chambres ouvertes
- Sortir les poubelles
- Nombre de poubelles d'ordures ménagères sorties
- Nombre de poubelles de recyclable sorties
- Vérifier les lumières éteintes
- Vérifier portail arrière fermé
- Fermeture portail avant
- Relevé de la cuve à fioul (litres)

## Décisions d'implémentation

- Huit types d'items : case à cocher (`CASE`), nombre (`NOMBRE`), texte libre (`TEXTE`), litres (`LITRES`), température (`TEMPERATURE`), poubelles (`POUBELLES`), ordures vidées (`POUBELLES_ORDURES`), recyclable vidé (`POUBELLES_RECYCLABLE`).
- Les deux derniers alimentent le tableau de bord trésorier, même si l'item est renommé. Ils suivent les règles de `POUBELLES`.
- Les saisies antérieures à la séparation comptent en ordures. Un item renommé avant la mise à jour n'est pas converti : l'administrateur crée alors les items des nouveaux types.
- `TEMPERATURE` : entier de 0 à 99 °C (saisie directe). Il y a deux chauffe-eau, un item chacun.
- `POUBELLES` : entier de 0 à 10, boutons − / + ou saisie directe (à l'ouverture et à la fermeture).
- Ces bornes sont vérifiées aussi par le serveur. La conversion des items existants conserve les saisies antérieures, même hors bornes.
- Aide : l'administrateur peut saisir un texte par item (500 caractères) ; le gardien voit alors un « (?) » qui le déplie.
- Les listes sont repliables sur l'écran du gardien, dépliées à l'ouverture ; une liste contenant une erreur reste dépliée.
- `LITRES` : entier de 0 à 40 000 L, bornes non contournables (vérifiées aussi par le serveur). Le pas de 100 L des boutons − / + n'est qu'une aide à la saisie : la saisie directe accepte tout entier.
- Saisie réservée aux gardiens du séjour, dans la même période que le compte-rendu (séjour confirmé, non annulé).
- Une liste créée après la date de fin d'un séjour ne lui est pas associée. Les items ajoutés à une liste existante sont visibles partout.
- Supprimer une liste ou un item qui contient des saisies demande une confirmation, puis efface les saisies.
- Le type d'un item ne peut plus changer dès qu'il contient des saisies.
