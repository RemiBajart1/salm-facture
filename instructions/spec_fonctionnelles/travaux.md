# Module — Travaux

A faire après compte-rendus de séjour, pour pouvoir associer les travaux à des comptes-rendus.

| Rôle        | Accès                                                                                                  |
|-------------|--------------------------------------------------------------------------------------------------------|
| **Gardien** | ✏️ Nouveau Signalement. Modifier signalement tant qu'il n'a pas changé de statut et n'a pas de réponse |
|**Gardien**| 👁 Voir les signalements existants                                                  |
| **Gardien** | ✏️ changer statut/répondre à un signalement existant                                            |

## Description

Vue centralisant tous les travaux/problèmes à suivre dans la maison.
Elle affiche la liste des problèmes à résoudre, avec leur statut de résolution (en cours, résolu, à suivre), filtrable
par statut, urgence, lieu, etc.

## Champs d'un travail

| Champ                   | Notes                                                         |
|-------------------------|---------------------------------------------------------------|
| Date/heure de saisie    | Automatique  / Non modifiable                                 |
| Auteur                  | Automatique /                Non modifiable                   |
| Titre                   |                                                               |
| Lieu                    |                                                               |
| Description du problème |                                                               |
| Urgent                  | Case à cocher (ex : fuite d'eau, panne de chauffage en hiver) |
| Photos                  | Optionnelles                                                  |
| Séjour lié              | Optionnel, lien avec les comptes-rendus de séjour             |

## Suivi / réponse
On peut ajouter/plusieurs une réponse à un problème

La réponse est modifiable par tous les gardiens :

| Champ                        | Notes                            |
|------------------------------|----------------------------------|
| Statut de résolution         | `EN_COURS`, `RESOLU`, `A_SUIVRE` |
| Commentaire de résolution    |                                  |
| Date et auteur de la réponse | Automatique, non modifiable      |

## Exemples /données par défaut

- Panne lave-vaisselle
- Lit chambre 16 cassé à l'arrivée du groupe, remplacé par un matelas au sol
- Fuite sur robinet cuisine 2e étage
- Déclenchement alarme incendie chambre 12, cause inconnue
- Liste des pièces possibles :  
  - Extérieur  
    - Parking
    - Coté lac
    - Coté route
    - Coté montagne
    - Cabane
    - Amphithéâtre
    - Escalier secours Lac
    - Escalier secours Parking
    - Toiture
  - Sous sol   
    - Chaufferie
    - Cuve à fioul
    - Chambre froide
    - Sous-cuisine
    - Zone Stockage divers
    - Zone Stockage peinture
    - Escalier vers cuisine
    - Escalier vers Entrée
  - Rez-de-chaussée  
    - Cuisine - Frigos
    - Cuisine - Cuisson
    - Cuisine - Plonge
    - Réfectoire
    - Bar du réfectoire
    - Entrée
    - Bureau
    - Chambre (004 à 008)
    - Toilette séparé
    - Sanitaires
    - Douches
    - Escalier vers 1er
  - 1er étage
    - Salle de réunion
    - Chambre (103 à  107, ,111 112 116 117 118)
    - Sanitaires
    - Couloir Lac
    - Couloir Parking
    - Lingerie
    - Laverie
    - Balcon (préciser)
    - Escalier vers 2e
  - 2e étage
    - Dortoir
    - Grenier
    - Chambre (201 à 205, 209 à 212, 216 à 218)      
    - Couloir Lac
    - Sanitaires Coté Lac
    - Toilettes Coté Lac
    - Salle de bain 
    - Toilettes Coté Parking
    - Couloir Parking
    - Cuisine 2e étage
La pièce est choisie dans la liste ci-dessus (une entrée par chambre) : un seul champ, liste déroulante dans laquelle on écrit pour filtrer (sans tenir compte des accents), avec une précision libre facultative. Le lieu s'affiche toujours avec sa catégorie : « 2e étage / Toilettes côté Parking ».
L'administrateur configure les catégories et les pièces : ajout, renommage, retrait, ordre.

## Lien avec les comptes-rendus

Un travail peut être créé directement depuis un compte-rendu de séjour.
Voir [Compte-rendu de séjour](compte_rendu_sejour.md).


## Décisions d'implémentation

- Un signalement sans réponse est au statut « Nouveau » ; ensuite le statut est celui de la dernière réponse.
- Tous les gardiens peuvent modifier un signalement (photos comprises) tant qu'il n'a pas de réponse. Pas de suppression.
- Obligatoires : titre, pièce, description et, pour une réponse, le statut.
- Une pièce ou une catégorie retirée n'est plus proposée mais reste affichée sur les anciens signalements.
- La liste masque par défaut les travaux résolus ; filtres par statut, lieu et urgence.
- Depuis un compte-rendu : la description reprend le commentaire et le séjour est lié.
- Photos : prises avec l'appareil ou choisies dans la galerie, dès la création du signalement ; **20 au maximum par signalement**. Réduction, formats et accès comme les comptes-rendus. Avertissement « pas de données personnelles » à la saisie.
- Les photos sont envoyées une par une. Si l'envoi de certaines échoue, le signalement reste créé et le gardien est invité à les ajouter depuis la fiche.
- La liste est triée par dernière activité (signalement ou dernière réponse), les plus récentes d'abord ; les urgents ne sont plus placés en tête. Modifier une réponse ne change pas sa date.
- La liste est paginée (10, 25 ou 100 ; 10 par défaut) et indique le nombre de réponses de chaque signalement.
- Les exemples ci-dessus ne sont créés qu'en développement (mock).
