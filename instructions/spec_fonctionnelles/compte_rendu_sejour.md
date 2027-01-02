# Module — Compte-rendu de séjour

| Rôle                    | Accès                                                  |
|-------------------------|--------------------------------------------------------|
| **Gardien**             | ✏️ Saisie du compte-rendu du séjour en cours           |
|**Gardien**| 👁 Voir les comptes-rendu associées aux séjours passés |



## Description

Le gardien saisit un compte-rendu à chaque séjour.
Un compte-rendu est associé à un séjour, et doit être saisi pendant ou à la fin du séjour 
Les compte-rendus sont visibles (lecture seule) par les autres gardiens pour les séjours passés, et le resp. location, pour assurer un suivi de l'état de la maison.

> ⚠️ Le gardien ne doit pas saisir de DACP (données à caractère personnel) dans les comptes-rendus — uniquement des faits matériels ou actions de travaux nécessaires dans la maison. Un message d'avertissement doit être affiché lors de la saisie.

## Contenu d'un compte-rendu

- Commentaire libre sur le séjour
- Photos éventuelles    (depuis téléphone ou appareil photo, upload depuis l'ordinateur)
- Statut des items des checklists associées
- Nombre total de nuitées (récupéré automatiquement depuis le séjour) 

## Lien avec les checklist
Une checklist est associée à chaque séjour, avec des items à cocher par le gardien pendant ou à la fin du séjour (ex : "Vérifier l'état de la vaisselle", "Vérifier les matelas", "Vérifier les équipements de sécurité", etc.). Voir [Checklist](checklist.md).

## Lien avec les travaux (TODO)

Depuis un compte-rendu, le gardien peut signaler un travail à prévoir (case à cocher "Ajouter un travail à prévoir") : le titre et la description sont pré-remplis depuis les informations saisies dans le compte-rendu. Voir [Travaux](travaux.md).


## Décisions d'implémentation

- Saisie réservée aux [gardiens du séjour](planning_gardes.md) ; les autres lisent. Tant que le séjour se prend, le bouton « Prendre ce séjour » permet de s'affecter puis de saisir.
- Un seul compte-rendu par séjour, partagé entre les gardiens (le dernier à saisir est affiché comme auteur).
- Saisie (rôle gardien) à partir de la date d'arrivée et jusqu'à l'arrivée du séjour confirmé suivant, au moins jusqu'à la date de départ. Impossible sur un séjour annulé ou non confirmé.
- Le commentaire est enregistré en quittant le champ (ou avec le bouton « Enregistrer »), 5000 caractères maximum.
- Un enregistrement n'écrase jamais la saisie faite entre-temps par un autre gardien ; une saisie non enregistrée est gardée sur l'appareil.
- Après le départ, l'accueil gardien propose le compte-rendu du dernier séjour tant que le suivant n'est pas arrivé.
- Photos : 20 maximum, envoyées une par une, réduites à 1600 px dans le navigateur, JPG/PNG/WebP de 5 Mo au plus. Non chiffrées, mais sans accès HTTP direct : lien signé temporaire.
- Le nombre total de nuitées est la somme des effectifs saisis nuit par nuit (hors présence journée).
- Les items de checklist sont affichés en lecture seule ; leur saisie reste dans l'écran Checklist.
