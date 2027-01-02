# Module — Séjours

## Liste des séjours


| Rôle | Accès                                                                                                        |
|---|--------------------------------------------------------------------------------------------------------------|
| **Gardien** | Lecture seule — liste tous les séjours (passés, en cours, à venir). Focus sur le séjour en cours / prochain. |
| **Resp. location** | Lecture + création/modification des séjours à venir — vue globale, focus sur les séjours à venir.            |
| **Trésorier** | Dashboard                                                                                                    |

### Écran « Séjours et factures » (resp. location, trésorier)

- Colonnes **N° bon** (dernier bon, seul valide) et **N° facture** (facture `EMISE` ou `PAYEE`).
- **Pagination** : 10, 25 (par défaut) ou 100 séjours par page. **Tri par date** d'arrivée, inversable en cliquant sur la colonne : les prochains d'abord, ou les plus récents quand le passé est affiché.
- Case **« Masquer les séjours passés »** cochée par défaut (date de départ à partir d'aujourd'hui, séjour en cours compris). Elle s'applique aussi à la recherche.
- Actions directes : **Confirmer la réservation** (avec validation ; resp. location), **Télécharger le BR** (dernier bon ; resp. location), **Télécharger la facture** (si établie).
- Recherche : texte partiel sur le n° de bon ou de facture (remplacés et annulés compris), le nom ou l'email du locataire et l'objet du séjour ; filtre « Présent le » (séjours couvrant cette date). Ignorée par l'API pour un gardien.

### Totaux

Affichés sur le tableau de bord, pour le **trésorier** seul.

Sur **tous** les séjours (indépendants des filtres), par année de la date d'arrivée ; « confirmé » = ni `NON_CONFIRME` ni `ANNULE`.

| Total | Règle |
|---|---|
| Séjours N | séjours confirmés |
| Planifiés N, N+1, N+2 | séjours confirmés à venir (date d'arrivée après aujourd'hui) ; N+2 affiché seulement s'il y en a |
| CA N-1 facturé | factures et compléments, avoirs déduits, frais d'annulation compris |
| CA N facturé / prévisionnel | facturé ; reste à facturer des séjours confirmés |
| CA N+1 prévisionnel | reste à facturer, plus ce qui serait déjà facturé |

Les séjours [déjà facturés hors LocaGest](facturation.md#séjour-déjà-facturé-hors-locagest-todo) sont exclus de ces totaux.

Les totaux sont mis en cache. Le cache est vidé après toute modification faite dans l'application (nouveau séjour, modification, facture, confirmation, annulation, suppléments, tarifs, configuration), et expire au plus tard au bout de 24 h.

Le prévisionnel est estimé comme sur le bon de réservation (hébergement, énergie, taxe de séjour, suppléments, effectifs prévisionnels).

## Dates déjà prises

Un seul séjour par date. À la création et à la modification des dates, un chevauchement est **signalé sans bloquer**. Un départ le jour d'une arrivée (rotation) est toléré ; deux journées à la même date sont signalées. Les séjours non confirmés comptent, les annulés non.

### Comportement selon l'état du séjour (pour le gardien)
                                                                                  
- **Séjour non confirmé** : Seule les dates de résa prévisionnelles sont visibles, pas les données du groupe
- **Séjour (confirmé) à venir** : consultation des données prévisionnelles saisies par le resp. location, sans modification possible.
- **Séjour en cours** : saisie des données réelles (voir ci-dessous).[checklist.md](checklist.md)
- **Séjour passé** : consultation uniquement, sauf si le séjour est encore à l'état `BROUILLON` ou a été réouvert (modification possible).

## Correction d'un séjour passé ou facturé

- Un séjour dont la facture est `EMISE` ou `PAYEE` est verrouillé pour tous, resp. location et trésorier compris (`409`).
- Une facture ne se modifie pas : voir les [règles de correction](facturation.md#12-règles-comptables--émission-paiement-correction).
- Tant que la correction est ouverte, le séjour s'affiche « En correction » ; la facture en cours reste valable.
- Les paiements déjà encaissés sont repris sur la nouvelle facture : listés et déduits ; elle est `PAYEE` s'ils la couvrent ; un trop-perçu est affiché comme à rembourser.
- Après réouverture, ils corrigent la fiche du séjour (dates, forfait, notes…) et, avec les écrans du gardien, les effectifs réels et les suppléments.
- L'acompte d'un séjour facturé est verrouillé de la même façon.
- L'écran des effectifs reprend les valeurs déjà saisies ; un supplément peut être retiré ; le récapitulatif affiche le montant qui sera facturé.
- Un séjour annulé n'a plus de fiche, d'effectifs, d'horaires ni de suppléments modifiables.

## Annulation d'une réservation confirmée

- Le resp. location (ou le trésorier) annule seul, facture payée comprise ; l'avoir est émis automatiquement et seul le trésorier le rembourse ([facturation.md](facturation.md)). Il annule en choisissant la facturation : **sans frais** (proposé par défaut si l'arrivée est dans plus de 2 mois ; aucune facture (un avoir total s'il en existait une), les paiements déjà reçus sont signalés à rembourser), **acompte seul**, ou **base forfaitaire** (annulation tardive : minimum de personnes × tarif de référence × nuits), avec ou sans l'énergie. Aucun délai automatique.
- Journée sans nuitée : seul l'acompte est facturable ([facturation.md §4.1 bis](facturation.md)).
- Séjour [déjà facturé hors LocaGest](facturation.md#séjour-déjà-facturé-hors-locagest-todo) : il passe à `ANNULE` sans aucun document.
- Ni suppléments (carte de membre comprise) ni taxe de séjour.
- Sauf sans frais, la facture d'annulation est établie immédiatement, paiements déjà encaissés déduits ; l'envoi par email est au choix.
- Elle se corrige comme une autre (correction, puis nouvelle facture d'annulation). Si la facture est déjà payée, seul le trésorier annule : avoir ou complément selon l'écart.
- Une demande jamais confirmée s'annule sans facture.

---

## Nouveau séjour

| Rôle               | Accès                                                                                               |
|--------------------|-----------------------------------------------------------------------------------------------------|                  
| **Externe**        | ✏️ Initialisation par un formulaire public de LocaGest, pas d'accès au reste de l'appli |
| **Gardien**        | ❌ Pas d'accès                                                                                       |
| **Resp. location** | ✏️ Création                                                                                         |
| **Trésorier**      | ❌ Pas d'accès                                                                                       |

La demande externe est décrite dans [reservation_calendrier.md](reservation_calendrier.md).

Le resp. location crée le séjour avec :
- Les dates (arrivée / départ prévus)
- Les catégories de tarifs applicables et effectifs prévisionnels par catégorie
- Le forfait minimum de personnes (`minPersonnesTotal`, défaut = valeur de `config_site.min_personnes_defaut`)
- La catégorie de référence pour le forfait (`tarifForfaitCategorieId`)
- **Case "Groupe déjà membre pour l'année civile"** : si cochée, la quantité de la carte de membre (item obligatoire) est pré-initialisée à 0 pour ce séjour. Voir [Suppléments obligatoires](supplements_catalogue.md#suppléments-obligatoires).
- Peut préselectionner les suppléments, avec leur quantité (un item à l'unité `SEJOUR` est seulement inclus ou non), comme le gardien
- Peut noter des **particularités** (texte libre), imprimées sur le bon de réservation

Le resp. location a également possibilité de modifier toutes ces données via l'édition d'un séjour :
- **Tant que la réservation n'est pas confirmée**, tout est modifiable (locataire, dates, catégories, effectifs, forfait, « déjà membre », suppléments, paiement, particularités), avec le même formulaire qu'à la création. Les catégories et suppléments conservés gardent le prix figé à la réservation.
- **Après confirmation**, seules les informations générales (objet, groupe, dates, horaires, minimum, mode de paiement, particularités, notes) sont modifiables depuis la fiche ; les suppléments prévus sont refusés par l'API (`409`).
- Pendant la modification, les parties « Réservation » (bons) et « Facture » sont masquées.
- La création et la modification sont **atomiques** : si une écriture échoue, rien n'est créé ni changé.
Un bon de réservation est édité une fois le séjour saisi.

## Bon de réservation

Un bon de réservation représente une demande de séjour 
Le bon de réservation est préparé par le resp location.
Les gardiens n'ont pas accès aux bons de réservation tant que la réservation n'est pas validée.

Les bons de réservations sont numérotés automatiquement, avec date et heure de génération.

Il est possible d'éditer plusieurs devis pour un même séjour, mais seul le dernier est considéré comme valide.

Le bon de réservation contient a minima :
- les dates de séjour (+heure d'arrivée/départ)
- Les coordonnées du groupe locataire
- Les options choisies à l'avance
- Le montant de l'accompte à verser
- Le tarif appliqué
- La taxe de séjour
- Les options pré-saisies (énergies, carte membre)
- Les particularités du séjour

Un modèle de document (modifiable facilement par un non tech) est à prévoir.

### Décisions d'implémentation

- Un séjour créé par le resp. location est `NON_CONFIRME`. Le resp. location le confirme (bouton), il passe à `PLANIFIE`. Les séjours existants restent confirmés.
- Tant qu'il n'est pas confirmé, le gardien et l'administrateur ne voient que les dates et horaires prévus ; toute action sur le séjour est refusée (`403`). Une demande annulée avant confirmation reste masquée. Le gardien ne peut pas changer le statut d'un séjour.
- Acompte proposé : 50 % × forfait du séjour (`minPersonnesTotal`) × prix/nuit de la catégorie de référence × nombre de nuits. Modifiable par le resp. location. Journée sans nuitée : voir [facturation.md §4.1 bis](facturation.md).
- Numérotation `BR-AAAA-NNN`. Chaque génération crée un nouveau PDF ; seul le dernier est valide.
- Estimation sur les effectifs prévisionnels : hébergement, énergies, suppléments présélectionnés, supplément obligatoire (quantité 1, ou 0 si « déjà membre ») et taxe de séjour : toutes les personnes prévues avec nuitée sont considérées comme adultes (mentionné sur le bon) ; la « Présence journée » est exclue.
- Une fois la réservation confirmée, le gardien peut ouvrir le bon valide (pas les précédents).
- Modèle : mise en page fixe ; introduction, conditions et pied de page éditables par le trésorier (`bon_introduction`, `bon_conditions`, `bon_pied` dans la configuration du site).

---

## Saisie hors des dates

Le gardien peut saisir (effectifs, suppléments) avant ou après le séjour. La checklist et le compte-rendu suivent leurs propres [règles](planning_gardes.md#droits-de-saisie-liés-au-planning). Hors des dates, il confirme d'abord « Attention, vous modifiez un séjour futur/passé ». Rien n'est bloqué par les dates ; la facture, elle, verrouille toujours la saisie.

## Facturation — séjour en cours

| Rôle | Accès |
|---|---|
| **Gardien** | ✏️ Saisie complète |
| **Resp. location** | 👁️ Lecture seule |
| **Trésorier** | 👁️ Lecture seule |

Le gardien saisit, pendant ou à la fin du séjour :
- Horaires d'arrivée et de départ réels
- Effectifs réels par catégorie de tarif (selon les catégories configurées par le resp. location pour ce séjour), **nuit par nuit**, avec le nombre d'adultes et d'enfants de chaque nuit ([facturation.md §4.1](facturation.md))
- Suppléments (items du catalogue ou saisies libres)
- Encaissement du paiement (montant, mode de paiement, photo du chèque)

A ce moment, un devis (ou "Bon de réservation") peut être édité. Voir [Bon de réservation](#bon-de-réservation).

Pour les règles de calcul de la facture, voir [Facturation](facturation.md).

Règle Importante : une fois la facture éditée, le gardien ne peut plus saisir le nombre de personnes, les options, etc.
Ces données doivent être verrouillées visuellement et techniquement

En cas d'erreur : le gardien corrige une facture émise, le trésorier seul une facture payée ([règles](facturation.md#12-règles-comptables--émission-paiement-correction)).
Le document établi porte toujours un nouveau numéro.
