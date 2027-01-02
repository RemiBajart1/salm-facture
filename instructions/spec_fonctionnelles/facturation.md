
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
En résumé, une facture `EMISE` ou `PAYEE` est un document légal figé, reflétant les conditions au moment de la génération. Son PDF n'est produit à nouveau que pour y porter le règlement (§1.2), à partir des données figées, jamais des données actuelles du séjour.


### 1.2 Règles comptables : émission, paiement, correction

**Deux statuts seulement : `EMISE` et `PAYEE`.** Une facture n'est jamais modifiée ni supprimée : numéro, lignes, montants, coordonnées et date d'émission sont figés. La saisie du séjour est verrouillée. `BROUILLON` et `INVALIDE` ne sont que des états techniques (écriture en cours, facture remplacée).

**Numérotation** : unique, chronologique et continue, sans trou.

#### Paiement (`EMISE` → `PAYEE`)
- Une facture peut être réglée en plusieurs paiements et par plusieurs moyens. Elle reste `EMISE` tant que leur somme ne couvre pas son montant ; le PDF « réglé » porte ces règlements.
- Le PDF est régénéré avec la date, le mode et, le cas échéant, la référence du règlement. Le numéro et le contenu de la facture ne changent pas ; seule exception, le [lien de paiement CB et son QR code](paiement_cb_helloasso.md#lien-sur-les-documents-non-réglés) *(à développer)* ne sont pas reportés sur le PDF « réglé ».
- Le PDF d'origine est conservé en plus.

#### Corriger une facture `EMISE`
- Le gardien peut la corriger : une nouvelle facture, avec un nouveau numéro, porte la mention « Annule et remplace la facture FAC-AAAA-NNN du JJ/MM/AAAA ».
- Passé 4 h depuis la première émission, un avertissement est affiché, sans blocage.
- L'ancienne facture est conservée.
- Le resp. location et le trésorier le peuvent aussi.
- L'ancienne reste valable tant que la nouvelle n'est pas établie : on ouvre une correction (la saisie se déverrouille), puis on établit la nouvelle facture ou on abandonne. L'encaissement est suspendu entre-temps, sauf un [paiement CB](paiement_cb_helloasso.md#confirmation-du-paiement) déjà effectué en ligne : il est toujours enregistré, rattaché au séjour. Il est repris sur la nouvelle facture, ou compte pour l'ancienne si la correction est abandonnée. Si le montant a changé, le solde ou le trop-perçu suit la [règle des paiements repris](sejours.md). Si ce paiement couvre l'ancienne, elle passe `PAYEE` comme pour tout paiement : le trésorier seul poursuit alors la correction (cas exceptionnel, sans traitement particulier).

#### Corriger une facture `PAYEE`
**Le trésorier seul** (hors annulation de réservation, voir « Annulation et remboursement »), y compris pour une casse découverte après le règlement. La facture payée ne se remplace pas : on émet un document complémentaire. Le trésorier ouvre la correction, corrige la saisie (réservée à lui pendant ce temps), puis choisit le motif : montant erroné (l'application déduit avoir ou complément de l'écart) ou erreur administrative (les montants facturés sont repris tels quels, la saisie est ignorée).
- Toute correction garde les tarifs d'énergie et de taxe de la facture, même s'ils ont changé depuis.
- Le resp. location et le trésorier peuvent, pendant une correction, changer le nom et l'adresse du destinataire ; c'est la seule correction possible ici sur une facture d'annulation.
- Avoirs et factures se compensent : quand rien n'est plus dû, aucun document ne reste « à régler » ni « à rembourser ».
- Une facture entièrement annulée par un avoir peut être suivie d'une nouvelle, sans « annule et remplace ».

| Nature de l'erreur | Documents | Argent |
|---|---|---|
| Trop-perçu (remise oubliée, quantité à la baisse) | avoir partiel du montant de la différence | remboursement (la déduction d'une prochaine facture n'est pas gérée) |
| Sous-facturation (prestation oubliée, prix à la hausse) | facture complémentaire (ou avoir total + nouvelle facture) | le client règle le complément |
| Erreur administrative (nom, adresse, SIRET, libellé, TVA) | avoir total + nouvelle facture corrigée | aucun mouvement : le paiement est rattaché à la nouvelle facture |

#### Mentions d'un avoir
- Titre « Avoir » au lieu de « Facture ».
- Numéro chronologique dans une série dédiée et continue, `AV-AAAA-NNN`.
- « Avoir sur facture n° FAC-AAAA-NNN du JJ/MM/AAAA ».
- Montants négatifs, ou « Net à créditer », avec HT, taux de TVA et TTC selon le régime de l'association.
- Date, mode (chèque, virement, ou [CB](paiement_cb_helloasso.md#annulation-dun-paiement-cb) *(à développer)*) et coordonnées du remboursement notés par le trésorier ; l'avoir est alors réémis avec ces mentions.

#### TVA
L'association est en franchise de TVA. La mention portée sur les factures est modifiable par le trésorier (configuration `mention_tva`), par défaut « TVA non applicable, art. 293 B du CGI ». La référence est à confirmer par le trésorier.

#### Limites connues
- L'adresse du locataire est une mention obligatoire, mais son absence ne bloque pas l'émission (elle se saisit à l'étape Coordonnées, voir vue_gardien.md).
- Acompte supérieur au montant final : la facture est `PAYEE` et le trop-perçu est affiché, sans avoir ni saisie du remboursement.
- Une annulation sans frais d'un séjour facturé établit un avoir total : aucune facture ne disparaît.

#### Sources
Extraits de recherche seulement, les textes complets n'ont pas été lus : à faire confirmer par le trésorier ou un comptable.
[BOFiP, mentions et factures rectificatives](https://bofip.impots.gouv.fr/bofip/142-PGP.html/identifiant=BOI-TVA-DECLA-30-20-20-20-20190925) · [Service-Public, facturation](https://entreprendre.service-public.gouv.fr/vosdroits/F23208?lang=en). Aucun texte trouvé sur la mention « payée » ajoutée après l'émission.

#### Acompte reçu et facture d'acompte
- Le resp. location et le trésorier confirment la réception : montant (pré-rempli avec l'acompte du bon de réservation, modifiable), date (non future), chèque ou virement, n° facultatif, photo du chèque facultative. **Virement : trésorier seul.** Un [paiement CB](paiement_cb_helloasso.md) de l'acompte *(à développer)* est confirmé par HelloAsso, sans saisie.
- Une **facture d'acompte** est établie à ce moment (série `FAC`, payée dès son émission), envoyée au locataire si la case est cochée (cochée par défaut). Elle ne verrouille pas la saisie du séjour.
- Elle n'est jamais modifiée. Correction (**trésorier seul**) : une nouvelle facture d'acompte « annule et remplace ». Suppression (**trésorier seul**) : un avoir.
- La facture du séjour déduit l'acompte par une ligne négative « Acompte versé – facture FAC-AAAA-NNN ». L'acompte ne change plus ensuite.

#### Annulation et remboursement
- Le resp. location **annule seul**, dans tous les cas (acompte reçu ou non, facture payée comprise). L'avoir est émis automatiquement. Cette règle prime sur « correction d'une facture payée : trésorier seul », qui reste vraie hors annulation.
- Sans frais : un avoir solde la facture d'acompte (et la facture du séjour s'il y en a une).
- Avec frais (« acompte seul » ou « base forfaitaire ») : la facture d'annulation déduit l'acompte. Si l'acompte dépasse les frais, un **avoir de la différence** est établi à la place.
- Demande non confirmée : « Annuler la demande » ; si un acompte est facturé, un avoir est émis.
- **Seul le trésorier rembourse** un avoir : chèque, virement ou CB annulée dans HelloAsso *(à développer)*, date (non future), coordonnées du paiement facultatives. L'avoir est alors indiqué « remboursé ».

#### Historique
Resp. location, trésorier et gardien voient tous les documents d'un séjour : factures d'acompte, factures (« annulée et remplacée par … »), compléments, avoirs, chacun avec son PDF.

#### Règlement et traitements
- Modes : chèque (photo obligatoire, prise avec l'appareil photo ou choisie dans la galerie), espèces, virement (réception confirmée par le **trésorier seul**), CB en ligne *(à développer)* : jamais saisie à la main, [confirmée par HelloAsso](paiement_cb_helloasso.md).
- Le gardien peut encaisser un montant partiel (chèque ou espèces) *(à développer : aujourd'hui, le solde entier)*.
- Émission, paiement et correction sont en tout ou rien ; deux demandes simultanées sur un même séjour passent l'une après l'autre. L'e-mail part une fois la facture enregistrée.
- Photos de chèque : consultables par le resp. location et le trésorier sans limite ; par le gardien jusqu'à 7 jours après le départ.

### 1.2 bis Statuts

**Séjour** : seul le statut de la réservation est enregistré. « À venir », « En cours » et « Terminé » se déduisent des dates.

```mermaid
stateDiagram-v2
    [*] --> NON_CONFIRME : création (resp. location)
    NON_CONFIRME --> PLANIFIE : confirmer
    NON_CONFIRME --> ANNULE : annuler la demande
    PLANIFIE --> ANNULE : annuler avec facturation
```

**Facture** :

```mermaid
stateDiagram-v2
    [*] --> EMISE : établir (saisie complète, ou annulation de réservation)
    EMISE --> PAYEE : règlement (PDF régénéré)
    EMISE --> REMPLACEE : corriger, nouvelle facture « annule et remplace »
    PAYEE --> PAYEE : avoir ou facture complémentaire (trésorier)
    EMISE --> EMISE : annulation sans frais, avoir total
```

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

Un séjour peut ne compter **aucune nuit** (arrivée et départ le même jour), saisi à la main ou issu d'une demande en ligne : il ne porte alors que des présences journée. Ces règles s'appliquent **uniquement** à ce cas. Un séjour avec nuitées peut aussi compter des personnes supplémentaires en « Présence journée » seule : ni le minimum d'une journée ni l'acompte ci-dessous ne s'appliquent à elles.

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

### 4.5 bis Gardiens sur la facture

La facture et la facture complémentaire d'un séjour portent « Vous avez été accueilli par [prénom] » (ou « Marie et Paul »), prénom seul, figé à l'émission (`accueil_snapshot`). Rien sur la facture d'acompte, l'avoir, la facture d'annulation, ni sans gardien affecté. Un compte sans prénom renseigné n'est pas cité.

### 4.7 Immuabilité des factures

Voir [§1.2](#12-règles-comptables--émission-paiement-correction).


## FAQ

### Pourquoi les snapshots dans `sejour_categorie` ?

Un séjour d'août 2024 facturé en septembre 2024 ne doit pas être affecté si le Trésorier augmente les tarifs en octobre 2024 pour 2025. Les snapshots garantissent que la facture est un document légal immuable reflétant les conditions au moment du séjour.

## Séjour déjà facturé hors LocaGest *(TODO)*

Un séjour [repris](reprise_reservations.md#déjà-facturé-hors-locagest) avec cette marque n'accepte **aucune facture**, facture d'annulation et avoir compris (`409` sur leur génération), et ne compte ni dans les totaux ni dans le CA.

Son annulation n'est **pas refusée** : seul son statut passe à `ANNULE`, aucun document n'est établi, un remboursement éventuel se gère hors LocaGest. Pour facturer des frais d'annulation dans LocaGest, le resp. location décoche d'abord la marque.
