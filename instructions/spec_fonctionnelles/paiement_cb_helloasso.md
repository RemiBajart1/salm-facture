# Module — Paiement CB HelloAsso

> Statut : en cours de développement. Livré : liens, page de paiement, confirmation, écrans, lien et QR code sur les documents, e-mails, alerte au trésorier, remboursement CB d'un avoir, chèque ou espèces partiels. À faire : annulation d'un paiement CB sans avoir (voir « Annulation »).

| Rôle | Accès |
|---|---|
| **Développeur** | ✏️ Saisir les identifiants HelloAsso dans `wp-config.php` (aucun écran) |
| **Resp. location** | ✏️ Proposer un paiement CB de l'acompte |
| **Gardien** | ✏️ Proposer un paiement CB du solde |
| **Trésorier** | 👁️ Voir tous les paiements HelloAsso de tous les séjours · ✏️ Annuler un paiement CB |

L'association a un compte HelloAsso pour encaisser les paiements CB.
Référence : [initialisation d'un Checkout](https://dev.helloasso.com/reference/post_organizations-organizationslug-checkout-intents).

## Montants et moyens de paiement

- Un document peut être réglé en **plusieurs fois et par plusieurs moyens** (ex. : 800 € par chèque, le solde par CB). Il peut porter plusieurs lignes de chèque, de CB, etc.
- Le gardien peut proposer un paiement CB d'un **montant partiel**.
- Le montant proposé est au plus le reste dû.
- Le gardien peut aussi encaisser un **montant partiel** par chèque ou espèces (ex. : saisir les 800 € par chèque avant la CB).
- La facture du séjour devient `PAYEE` quand les paiements reçus couvrent son montant ([facturation.md §1.2](facturation.md#12-règles-comptables--émission-paiement-correction)).

## Proposer un paiement

- Le resp. location propose le paiement de l'acompte : le locataire reçoit un lien par e-mail.
- Le gardien, en face à face, envoie le lien par e-mail ou montre un QR code.
- L'e-mail et le QR code portent **le même lien**.
- Le groupe locataire paie en ligne par CB via HelloAsso, sans compte ni connexion à LocaGest.
- La référence envoyée à HelloAsso (`itemName`, 250 caractères au plus) est « FAC-AAAA-NNN - Solde - séjour du JJ/MM/AAAA au JJ/MM/AAAA », avec le numéro de la facture en vigueur. Un acompte se paie avant sa facture : « Acompte - séjour du … au … », sans numéro.
- La page de paiement et le QR code suivent la [checklist d'accessibilité](../spec_techniques/accessibilite.md) : le QR code a une alternative textuelle et un lien cliquable équivalent.

## Lien sur les documents non réglés

- Tout document à régler porte le lien de paiement **et** son QR code : facture du séjour, facture complémentaire, facture d'annulation et, pour l'acompte, le bon de réservation.
- Le lien d'un document paie le reste dû au moment du clic.
- Après « annule et remplace », l'ancien lien reste utilisable et présente le reste dû à jour.
- Exception au contenu figé : le PDF « réglé » ne porte plus le lien. Le PDF d'origine, conservé, le porte encore : le lien affiche alors « déjà réglé ».
- Sur une facture, le lien et le QR code font partie du contenu **figé à l'émission** ([immuabilité](facturation.md#47-immuabilité-des-factures)) : ils ne sont jamais ajoutés après coup, donc pas aux documents émis avant la mise en service.
- Sans configuration HelloAsso, aucun lien ni QR code n'est ajouté.

## Éviter le double paiement

La documentation HelloAsso consultée le 2027-01-02 ne décrit **aucun blocage** : chaque checkout est indépendant, sans clé d'idempotence ni annulation d'un checkout non payé. Le contrôle est donc fait par LocaGest.

- Le lien mène à une page de notre site, avec un jeton impossible à deviner. L'URL HelloAsso n'est valable que 15 minutes : elle n'est jamais envoyée directement.
- Au clic, la page :
  1. vérifie auprès de HelloAsso les checkouts encore en attente ;
  2. s'il ne reste rien à payer, affiche « déjà réglé » (ou « ce lien n'est plus à payer » si rien n'a été payé : séjour annulé, par exemple), sans créer de checkout ;
  3. réutilise le checkout du même lien s'il a moins de 15 minutes ;
  4. sinon crée un checkout du montant proposé, limité au reste dû.
- Risque restant : deux personnes qui paient en même temps. Le trop-perçu est alors signalé au trésorier.
- À tester dans le bac à sable : la même URL HelloAsso peut-elle être payée deux fois ? La documentation ne le dit pas.

## Confirmation du paiement

- Un paiement CB n'est confirmé que par HelloAsso. Ni le gardien ni un autre rôle ne le saisit à la main ; le mode « CB » n'est pas proposé à la saisie.
- La notification (webhook) sert de déclencheur : le serveur **revérifie** le paiement par l'API (`GET checkout-intents/{id}`) avant de l'enregistrer.
- Le bouton « Vérifier le paiement » relance cette vérification si la notification n'est pas arrivée. Resp. location, gardien et trésorier peuvent l'utiliser.
- Le retour du navigateur après paiement ne prouve rien : il n'affiche qu'un message.
- Le gardien voit la confirmation dans l'application.
- Un acompte peut être payé en plusieurs fois. La facture d'acompte, unique par séjour, est établie quand la somme des paiements confirmés atteint l'acompte demandé, comme pour une saisie manuelle.
- Un paiement reçu pendant une correction ou sur un séjour annulé est **toujours enregistré**, avec une alerte au trésorier.
- La facture porte une ligne de règlement par paiement confirmé, libellée **« Paiement CB »** sur le PDF.

## Annulation d'un paiement CB

- Seul le trésorier annule un paiement CB (erreur, double paiement).
- Il rembourse dans HelloAsso, puis saisit la référence de l'annulation dans LocaGest. Quand un avoir existe, la saisie se fait dans son remboursement ([facturation.md](facturation.md#annulation-et-remboursement)), qui accepte alors le mode CB.
- Le remboursement CB d'un avoir exige la référence, et la somme rendue ne dépasse pas ce qui a été payé par carte.
- **À trancher** : l'annulation d'un paiement CB quand aucun avoir n'existe.
- L'alerte au trésorier est un e-mail à tous les utilisateurs de ce rôle.
- LocaGest n'appelle pas l'API de remboursement : le droit nécessaire est réservé aux partenaires HelloAsso (déduit de leur documentation).

## Règles techniques

- API REST HelloAsso appelée **uniquement par le backend**. Le frontend ne contient aucun secret.
- Authentification OAuth2 `client_credentials`. Le jeton (30 minutes) est mis en cache et rafraîchi, pas redemandé à chaque appel.
- Webhook : la signature HelloAsso est réservée aux partenaires. La revérification par l'API est la protection ; le filtrage de l'adresse IP de HelloAsso ([notifications](https://dev.helloasso.com/docs/notifications-webhook)) la complète si l'hébergement le permet.
- Test (`test.ucjgsalm.org`) : bac à sable HelloAsso, avec ses identifiants et son URL de webhook, distincts de la production.
- Constantes de `wp-config.php` : `LOCAGEST_HELLOASSO_ORGANISATION`, `_CLIENT_ID`, `_CLIENT_SECRET`, et `_SANDBOX` sur le serveur de test seulement.
- La documentation ne donne pas l'adresse de l'API v5 du bac à sable : `https://api.helloasso-sandbox.com/v5` est déduite de la production **(à vérifier)**.
- Limite : un acompte entamé par CB ne se complète pas par une saisie de chèque ou de virement (refus `409`).
- Les checkouts en attente sont stockés **à part des paiements** : seuls les paiements confirmés comptent dans le total encaissé.
- Le QR code est généré par le serveur (PDF et écran).
- Le PDF doit avoir le libellé « Paiement CB » : aujourd'hui tout mode autre que chèque ou virement s'imprime « Espèces ».

## Sécurité

- Les identifiants sont dans `wp-config.php`, non chiffrés, jamais dans le code ni en base. Les jetons d'accès, eux, sont chiffrés en base avec `LOCAGEST_ENCRYPTION_KEY`. L'API ne renvoie ni les uns ni les autres.
- Données de paiement stockées : identifiants HelloAsso (checkout, paiement), séjour, montant, date, état, auteur de la demande, et référence d'annulation. **Aucune donnée de carte.**
- La page de paiement n'affiche que l'objet, le montant et l'état.

## À vérifier avant de développer

- Les conditions de HelloAsso autorisent-elles l'encaissement de locations ?
- Sur l'hébergement mutualisé OVH, l'adresse IP vue par le serveur est-elle bien celle de HelloAsso ?
- HelloAsso propose au payeur une contribution volontaire à son profit : les gardiens doivent pouvoir l'expliquer.

## Acompte payé par carte

- Annulation après un acompte reçu en partie : la facture d'acompte est établie pour la somme reçue, puis l'avoir est émis.
- Le resp. location abaisse l'acompte à la somme déjà reçue : la facture d'acompte est établie aussitôt.
