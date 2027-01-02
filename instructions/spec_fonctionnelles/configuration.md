# Module — Configuration

| Rôle               | Accès |
|--------------------|---|
| **Gardien**        | ❌ Pas d'accès |
| **Resp. location** | ❌ Pas d'accès |
| **Trésorier**      | ✏️ Écriture complète |  
| **Administrateur** | ❌ Pas d'accès |

## Catégories de personnes et tarifs hébergement

Le trésorier peut ajouter/modifier/changer l'ordre/supprimer les catégories de personnes et leurs tarifs associés.

Catégories par défaut (à la création de la feature) :

| Catégorie | Prix/nuit |
|---|---|
| Extérieur | 18 € |
| Membres de l'union | 15 € |
| Jeunes (groupe de jeunes) | 12 € |
| Présence journée sans nuitée (par jour) | 8 € |

## Configuration globale

- Prix par personne d'une réservation sans nuitée (`prix_journee_seule`) — défaut : 10 € ; le chauffage en option est un article du catalogue (80 €)

- Forfait minimum par défaut (`config_site.min_personnes_defaut`) — défaut : 40 personnes
- Minimum de facturation d'une journée sans nuitée (`min_personnes_journee`) — défaut : 40 personnes, réglé par le trésorier, modifiable par le resp. location à la réservation ([facturation.md §4.1 bis](facturation.md))
- Tarif énergie (`energie_nb_nuits`, `energie_prix_nuit`) — défaut : `min(nb_nuits, 2) × 80 €`
- Taxe de séjour (`taxe_adulte_nuit`) — défaut : 0,88 €/adulte/nuit
- Coordonnées sur la facture (snapshots au moment de la génération) :
  - Adresse postale de la maison *(déjà présent)*
  - IBAN (`iban`) — ex : `FR76 XXXX XXXX XXXX XXXX XXXX XXX`
  - N° SIRET (`siret`)
  - Téléphone facturation (`telephone_facturation`)
- Délai de règlement (`delai_reglement_jours`) — défaut : 7 jours. La date d'échéance sur la facture = `date_facture + delai_reglement_jours`


## Rappels de garde

`garde_rappel_1_jours` (défaut 8) et `garde_rappel_2_jours` (défaut 1) : délais des [rappels](planning_gardes.md#notifications-e-mail-uniquement-pas-de-sms) avant l'arrivée.
