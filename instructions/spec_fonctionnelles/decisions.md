# Questions, réponses et précisions

Journal des arbitrages rendus. La spec du module concerné fait foi et reprend chaque décision.

## Checklist ([checklist.md](checklist.md))

| Question | Réponse |
|---|---|
| Que faire du bloc dupliqué dans la spec, module non codé ? | Coder tout le module. |
| Quels types d'items ? | Case à cocher, nombre, texte libre. |

## Réservation ([sejours.md](sejours.md#bon-de-réservation))

| Question | Réponse |
|---|---|
| Comment une réservation est-elle validée ? | Bouton du responsable location. |
| Comment est calculé l'acompte ? | 50 % de l'hébergement au forfait (40 personnes par défaut) au tarif de référence ; modifiable par le resp. location. |
| Forme du modèle « modifiable par un non tech » ? | Mise en page fixe, textes éditables. |
| Rôle « Externe » (formulaire du calendrier WordPress) ? | Plus tard. |
| Que met-on dans le total estimé ? | La carte de membre et la taxe de séjour, toutes les personnes étant considérées adultes (mentionné sur le bon). |
| La « Présence journée » paie-t-elle la taxe dans l'estimation ? | Non. |
| Les gardiens voient-ils le bon après confirmation ? | Oui. |
| Faut-il interdire de modifier un séjour dont la facture est émise ? | Oui, y compris pour le resp. location et le trésorier. Ils doivent pouvoir corriger un séjour existant, passé ou facturé, par une action explicite « Modification – réouvrir le séjour ». |

## Facturation ([facturation.md](facturation.md))

| Question | Réponse |
|---|---|
| Catégorie de référence du forfait absente ? | Prendre la catégorie normale (18 €). Implémenté comme la catégorie la plus chère du séjour, sans relire les tarifs (règle des snapshots). |

## Réouverture et annulation ([sejours.md](sejours.md#annulation-dune-réservation-confirmée))

| Question | Réponse |
|---|---|
| Comment afficher un séjour réouvert et son ancienne facture ? | Séjour « En correction » (statut conservé), ancienne facture « annulée ». |
| Les paiements de l'ancienne facture sont-ils repris ? | Oui, listés et déduits. |
| Un séjour annulé garde-t-il effectifs et suppléments ? | Non. On facture l'acompte seul ou la base de facturation (annulation tardive), sans suppléments ni taxe de séjour. |
| Quand une annulation est-elle tardive ? | Au choix du resp. location au moment d'annuler. |
| Que contient la base de facturation ? | Au choix du resp. location : forfait hébergement, avec ou sans énergie. |
| Peut-on annuler sans frais ? | Oui ; choix par défaut si le séjour est dans plus de 2 mois. |

## Sécurité (revue de décembre 2026)

| Question | Réponse |
|---|---|
| Quels fichiers chiffrer au repos ? | Factures, bons de réservation et photos de chèques. |
| Existe-t-il des fichiers déjà en production ? | Non : aucune migration de fichiers. |

## Écarts connus entre code et specs

- « Présence journée » est reconnue au début du nom du tarif : la renommer dans la configuration réintroduirait la taxe de séjour dans l'estimation.
- [supplements_catalogue.md](supplements_catalogue.md) : les suppléments obligatoires doivent être ajoutés à la création du séjour. Le code ne crée la ligne que pour « déjà membre » ; sinon elle apparaît à la saisie des suppléments par le gardien.
