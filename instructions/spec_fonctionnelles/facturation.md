
## 1 Règles critiques à ne jamais violer

### 1.1 Snapshots — règle d'or

**Ne jamais rejoindre `tarif_personne` pour calculer une facture.**
Toujours lire `prix_nuit_snapshot` et `nom_snapshot` depuis `sejour_categorie`.
Idem pour tous les items de la facture : énergies, taxe de séjour, suppléments, etc. → tous doivent être basés sur des snapshots dans `sejour_categorie` ou `config_item` au moment de la génération de la facture.


> ⚠️ Règle critique : ne jamais relire `config_item` pour calculer ou afficher une facture.

Au moment de la génération de la facture, le nom et le prix de chaque item (séjour, supplément, libellés, coordonnées...) sont **copiés en snapshot** dans la ligne de facture.
Idem pour les lignes de configuration (IBAN, adresse...)
Pour toutes les données apparaissant sur la facture, les données sont copiées en snapshot dans la facture au moment de sa génération, et ne sont jamais relues depuis la configuration par la suite.
Cela garantit qu'une facture émise reste un document légal immuable, même si un élément de configuration en est modifié (tarifs, adresse, libellés...)
**Rappel : cette règle est indispensable et ne doit jamais être violée**
En résumé, une facture `EMISE` ou `PAYEE` est un document légal figé, reflétant les conditions au moment de la génération. Seule une facture `BROUILLON` peut être regénérée et mise à jour.
Elle peut éventuellement être regénérée : dans ce cas son contenu doit être strictement identique à l'original (à la mise en forme près)


### 1.2 Immuabilité des factures

Une facture `EMISE` ou `PAYEE` ne peut pas être recalculée → `409 CONFLICT`.
Seule une facture `BROUILLON` peut être regénérée.

### 1.2 bis Facture proforma

| Étape | Qui | Effet |
|---|---|---|
| Établir la proforma | gardien, resp. location, trésorier | statut `PROFORMA`, numéro `PF-AAAA-<séjour>-<n>`, envoyée au locataire (ou établie sans envoi) ; la saisie est verrouillée |
| Annuler la proforma | idem, à tout moment avant le règlement | elle passe `INVALIDE`, la saisie est débloquée ; le séjour n'est pas « En correction ». Passé 4 h depuis la première proforma, le gardien est averti mais pas bloqué |
| Régler en chèque ou espèces | gardien, resp. location, trésorier | facture définitive `FAC-AAAA-NNN`, `PAYEE`, envoyée au locataire ; photo obligatoire pour un chèque |
| Régler par virement | **trésorier seul** | idem, à la réception du virement |

- La facture définitive reprend les montants et les snapshots de la proforma ; seuls changent le numéro, la date d'émission, l'échéance et les paiements.
- Le solde (total moins paiements déjà encaissés) est enregistré au règlement ; aucun paiement ne se saisit à part tant qu'une proforma est en cours.
- Une proforma ne consomme aucun numéro de facture.
- Génération, règlement et annulation de réservation sont en tout ou rien ; deux demandes simultanées sur un même séjour passent l'une après l'autre. L'e-mail part une fois la facture enregistrée.
- Photos de chèque : consultables par le resp. location et le trésorier sans limite ; par le gardien jusqu'à 7 jours après le départ (`403` ensuite).
- Une fois la facture émise, la proforma dont elle est issue est **supprimée** (ligne et PDF). Les proformas annulées auparavant restent en `INVALIDE`.
- Les factures d'annulation restent établies directement (`EMISE`), sans proforma ; le trésorier les marque réglées à réception du virement.

### 1.2 ter Statuts et actions

**Séjour** : seul le statut de la réservation est enregistré. « À venir », « En cours » et « Terminé » se déduisent des dates.

```mermaid
stateDiagram-v2
    [*] --> NON_CONFIRME : création (resp. location)
    NON_CONFIRME --> PLANIFIE : confirmer
    NON_CONFIRME --> ANNULE : annuler la demande
    PLANIFIE --> ANNULE : annuler avec facturation
```

**Facture** (une seule active par séjour) :

```mermaid
stateDiagram-v2
    state "aucune facture" as AUCUNE
    [*] --> AUCUNE
    AUCUNE --> PROFORMA : établir (saisie complète)
    PROFORMA --> INVALIDE : annuler la proforma
    PROFORMA --> PAYEE : régler (chèque, espèces ; virement par le trésorier)
    AUCUNE --> EMISE : annulation de réservation (acompte ou forfait)
    EMISE --> PAYEE : paiements couvrant le total
    EMISE --> INVALIDE : réouvrir (resp. location, trésorier)
    PAYEE --> INVALIDE : réouvrir (resp. location, trésorier)
    INVALIDE --> AUCUNE : la saisie est de nouveau possible
```

| Action | Facture concernée | Qui | Saisie du séjour |
|---|---|---|---|
| Établir la proforma | aucune | gardien, resp. location, trésorier | se verrouille |
| Annuler la proforma | `PROFORMA` | gardien, resp. location, trésorier | se déverrouille |
| Régler (chèque, espèces) | `PROFORMA` | gardien, resp. location, trésorier | reste verrouillée |
| Régler par virement | `PROFORMA` | trésorier | reste verrouillée |
| Enregistrer un paiement | `EMISE` | resp. location, trésorier | reste verrouillée |
| Réouvrir | `EMISE`, `PAYEE` | resp. location, trésorier | se déverrouille |
| Renvoyer par e-mail | active | resp. location, trésorier | — |
| Regénérer le PDF | active | trésorier | — |

Une facture d'annulation entièrement couverte par les paiements déjà encaissés naît `PAYEE`. `BROUILLON` n'est qu'un état technique, pendant l'écriture du PDF.

### 1.3 HEBERGEMENT — forfait minimum par nuit (défaut 40 personnes au tarif plein)
HEBERGEMENT`. Les catégories de tarifs s'appliquent normalement ; le forfait est un **plancher par nuit**.
- Le `min_personnes_total` est configurable par séjour (défaut : 40). Ex : 30 pour un groupe membres.
- Voir §4.1 pour les exemples complets.
 ---

## Règles de gestion de la facturation
## 4 Détails du calcul de la facture

### 4.1 Hébergement — forfait minimum 40 personnes par nuit
Nombre de personnes présentes par nuit, selon les catégories de tarifs configurées pour le séjour (ex : 20 adultes, 5 membres, etc.). Le prix unitaire est celui du `prix_nuit_snapshot` de chaque catégorie.
Nombre d'adultes (>18 ans) présents au total (pour taxe de séjour)


Les catégories de tarifs (`sejour_categorie`) s'appliquent normalement. Le **forfait** est un plancher configurable par séjour : on ne facture jamais moins de `min_forfait` personnes par nuit.

- **Valeur par défaut** : 40 personnes au tarif standard (18€/nuit)
- **Configurable par le responsable location** au moment de la création du séjour (ex : 30 pour un groupe membres de l'union)
- Stocké dans `sejour.min_personnes_total` (DTO : `minPersonnesTotal`, `null` = utilise `config_site.min_personnes_defaut`)

**Catégorie de référence pour le forfait :**
Le responsable location choisit, à la création du séjour, une catégorie parmi celles sélectionnées.
Le `prix_nuit_snapshot` de cette catégorie est utilisé comme prix unitaire du forfait.
Stocké dans `sejour.tarif_forfait_categorie_id` (DTO : `tarifForfaitCategorieId`).
Si elle n'est pas définie ou ne figure pas dans le séjour, on retient le tarif plein : la catégorie la plus chère du séjour (18 € par défaut).

**Calcul par nuit :**
```
montant_reel_nuit    = Σ (nb_reelles_cat × prix_nuit_snapshot_cat)
total_reel_nuit      = Σ nb_reelles_cat
prix_reference       = prixNuitSnapshot de la catégorie référencée par tarifForfaitCategorieId

Si total_reel_nuit >= sejour.min_personnes_total :
  montant_nuit = montant_reel_nuit

Si total_reel_nuit < sejour.min_personnes_total :
  montant_nuit = sejour.min_personnes_total × prix_reference
```

**Total facture :**
```
montant_total = Σ montant_nuit  (sur toutes les nuits)
```

**Libellé (une ligne par nuit) :**
- Forfait (total de la nuit < minimum) → `"Nuit du JJ/MM/AAAA – forfait N personnes (X présentes)"`
- Réel → `"Nuit du JJ/MM/AAAA – X personnes"`

**Saisie obligatoire :** la facture est refusée tant que le gardien n'a pas saisi les personnes de chaque nuit. Si un séjour saisi voit ses dates ou ses catégories modifiées, les nuits qui ne sont plus cohérentes sont à saisir de nouveau.

**Exemples :**

| Situation                     | Catégories                                    | Total réel/nuit | Facturé           | Montant |
|-------------------------------|-----------------------------------------------|---|-------------------|------|
|  1 nuit, tarif standard        | 27 présents (18€ )                        | 27 < 40 → forfait | 40 × 18€          | 720 € |
| 2 nuits                       | 48 puis 55 présents                           | >40 chaque nuit | (48+55) × 18€     | 1 854 € |
| 3 nuits                       | 35 / 42 / 38 présents                         | nuit 2 > 40, autres forfait | (40+42+40) × prix |
| 1 nuit, tarif négocié membres | 15 non-adhérents (18€) + 8 membres (15€) = 23 | 23 < 40 → forfait | 40 × 15€ (réf = membres) | 600 €  |



     

**Saisie et calcul nuit par nuit :** le gardien saisit le nombre de personnes de **chaque nuitée** ; le minimum s'applique nuit par nuit. Il saisit aussi, **pour chaque nuit, le nombre d'adultes et d'enfants** ; adultes + enfants = total de la nuit. La taxe de séjour est la somme sur toutes les nuits.

Exemple (tarif 18 €, minimum 40) : nuit 1 = 35 personnes, nuit 2 = 47.

| | Facturé | Montant |
|---|---|---|
| Nuit 1 | forfait 40 | 720 € |
| Nuit 2 | 47 réelles | 846 € |
| Taxe de séjour | 35 + 47 = 82 nuitées (toutes adultes) × 0,88 € | 72,16 € |

La taxe porte sur les personnes réellement présentes, pas sur le forfait.

La facture porte **une ligne d'hébergement par nuit**, et une ligne par jour pour les présences journée (saisies jour par jour, de l'arrivée au départ). `nb_reelles`, `nb_adultes` et `nb_enfants` totalisent les nuitées.

L'estimation du bon de réservation reprend les effectifs prévus pour chaque nuit, et compte les présences journée prévues une seule fois.

### 4.1 bis Réservation à la journée (0 nuit)

Un séjour peut ne compter **aucune nuit** (arrivée et départ le même jour), saisi à la main ou issu du calendrier : il ne porte alors que des présences journée. Ces règles s'appliquent **uniquement** à ce cas. Un séjour avec nuitées peut aussi compter des personnes supplémentaires en « Présence journée » seule : ni le minimum d'une journée ni l'acompte ci-dessous ne s'appliquent à elles.

```
montant = max(nb_participants, min_personnes_journee) × prix_journee_seule (10 € par défaut, figé sur le séjour)
acompte = 50 % × (max(nb_participants_prévus, min_personnes_journee) × même prix + chauffage)
```

- `min_personnes_journee` : minimum de facturation d'une journée, [configurable](configuration.md) (défaut : 40). C'est un réglage distinct de celui de 40, valable uniquement sans nuitée.
- Une personne en nuitée n'est jamais comptée en plus en « Présence journée ».
- Le trésorier règle la valeur par défaut ; le resp. location peut la **modifier à la saisie de la réservation**. Elle est copiée sur le séjour (`min_personnes_total`) : changer le réglage ne modifie pas les séjours existants.
- La réservation ne porte que la catégorie « Présence journée ». Le gardien saisit le nombre de personnes présentes avant de facturer.
- La facture porte une seule ligne d'hébergement : « Journée sans nuitée – forfait N personnes (X présentes) » ou « … – X personnes ».
- Une journée ne se transforme pas en séjour avec nuits (ni l'inverse) : annuler et créer une nouvelle réservation.
- Le prix de 10 € ne vaut que pour une réservation sans nuit ; les visiteurs d'un séjour avec nuits gardent le tarif « Présence journée » (8 €).
- Ni énergie ni taxe de séjour.
- Option **« Chauffage (journée sans nuitée) »** (80 €, article du catalogue) : cochée par le resp. location à la réservation, elle figure sur le bon et compte dans l'acompte ; le gardien peut la retirer ou l'ajouter. Elle est refusée sur un séjour avec nuits. Elle est reconnue au début de son libellé (« Chauffage »).
- La carte de membre, supplément obligatoire, s'applique comme à un séjour avec nuits.
- Annulation facturée : l'acompte. L'option « base forfaitaire » ne s'applique pas.
- Dans un séjour avec nuitées, les personnes « Présence journée » ne comptent pas dans le minimum de 40 et leur tarif n'est pas multiplié par le nombre de nuits.

### 4.2 Énergies

```
min(nb_nuits, energie_nb_nuits) × energie_prix_nuit
```
Par défaut : `min(nb_nuits, 2) × 80 €`. Les nuits suivantes sont incluses.

### 4.3 Taxe de séjour

**Adultes :**
```
Σ adultes de chaque nuit × taxe_adulte_nuit
```
Par défaut : `nuitées adultes × 0,88 €`

**Enfants :**
```
Σ enfants de chaque nuit × taxe_enfant_nuit
```
Par défaut : `taxe_enfant_nuit = 0,00 €` (les enfants sont exonérés de taxe de séjour en France).

**Règle d'affichage :** une ligne `TAXE_ENFANTS` est **toujours générée** sur la facture dès que `nb_enfants > 0`, même si `taxe_enfant_nuit = 0,00 €`. Le montant affiché est alors explicitement 0 €. Cela permet au trésorier de constater que les enfants ont bien été pris en compte, et de distinguer "aucun enfant" de "enfants exonérés".

### 4.4 Suppléments

Les suppléments (`SUPPLEMENT` du catalogue et saisies `LIBRE`) apparaissent sur la facture en **snapshot** (nom et prix figés au moment de la génération).

**Suppléments obligatoires (ex. : carte de membre) :**
- Toujours présents sur la facture, même si la quantité est 0.
- Si quantité = 0 : libellé affiché `"<nom> — Déjà membre pour l'année civile"`, montant 0 €.
- Si quantité > 0 : libellé et montant normaux.

Voir [Suppléments catalogue](supplements_catalogue.md) pour le détail complet.

### 4.5 Mentions légales et coordonnées

Les champs suivants sont copiés en snapshot depuis `config_site` au moment de la génération et stockés sur la facture :

| Champ facture | Source config | Description |
|---|---|---|
| `iban_snapshot` | `config_site.iban` | IBAN pour le virement |
| `siret_snapshot` | `config_site.siret` | N° SIRET de l'association |
| `telephone_snapshot` | `config_site.telephone_facturation` | Téléphone facturation |
| `adresse_snapshot` | `config_site.adresse` | Adresse postale de la maison |
| `date_echeance` | `date_facture + config_site.delai_reglement_jours` | Date limite de règlement |

`date_echeance` est calculée et stockée au moment de la génération — elle ne change pas si le délai de règlement est modifié ultérieurement.

### 4.7 Immuabilité des factures

Une facture `EMISE` ou `PAYEE` ne peut plus être recalculée (erreur `409 CONFLICT`). Seule une facture `BROUILLON` peut être regénérée.


## FAQ

### Pourquoi les snapshots dans `sejour_categorie` ?

Un séjour d'août 2024 facturé en septembre 2024 ne doit pas être affecté si le Trésorier augmente les tarifs en octobre 2024 pour 2025. Les snapshots garantissent que la facture est un document légal immuable reflétant les conditions au moment du séjour.

