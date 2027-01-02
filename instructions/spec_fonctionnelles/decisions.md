# Questions, réponses et précisions

Journal des arbitrages rendus. La spec du module concerné fait foi et reprend chaque décision.

## Checklist ([checklist.md](checklist.md))

| Question | Réponse |
|---|---|
| Que faire du bloc dupliqué dans la spec, module non codé ? | Coder tout le module. |
| Quels types d'items ? | Case à cocher, nombre, texte libre. |
| Relevé de température ? | 0 à 99 °C, deux chauffe-eau : un item chacun ; les anciennes saisies sont conservées (la conversion change le type malgré les saisies). |
| Nombre de poubelles ? | 0 à 10, à l'ouverture comme à la fermeture. |
| Aide à la compréhension ? | « (?) » sur les items seulement, texte saisi par l'administrateur. |
| Quelles « catégories » replier ? | Les listes (ouverture de la maison, etc.). |

## Réservation ([sejours.md](sejours.md#bon-de-réservation))

| Question | Réponse |
|---|---|
| Comment une réservation est-elle validée ? | Bouton du responsable location. |
| Qui confirme la réception de l'acompte ? | Resp. location et trésorier ; un virement reste confirmé par le trésorier seul. |
| Quel montant d'acompte reçu ? | Pré-rempli avec celui du bon, modifiable. |
| Photo du chèque d'acompte ? | Facultative. |
| Corriger un acompte saisi par erreur ? | Trésorier seul, tant que le séjour n'est pas facturé : la nouvelle facture d'acompte annule et remplace ; suppression par avoir. |
| Une facture à la réception de l'acompte ? | Oui, facture d'acompte ; envoi par e-mail au choix (case cochée par défaut). |
| Qui annule, et qui rembourse ? | Le resp. location annule seul (avoir automatique), même facture payée ; seul le trésorier rembourse (chèque ou virement, date, coordonnées facultatives). |
| Acompte supérieur aux frais d'annulation ? | Avoir de la différence. |
| Qui voit l'historique des factures ? | Tous, le gardien en consultation. |
| Comment est calculé l'acompte ? | 50 % de l'hébergement au forfait (40 personnes par défaut) au tarif de référence ; modifiable par le resp. location. |
| Forme du modèle « modifiable par un non tech » ? | Mise en page fixe, textes éditables. |
| Rôle « Externe » (formulaire du calendrier WordPress) ? | Spécifié : [reservation_calendrier.md](reservation_calendrier.md). |
| Que met-on dans le total estimé ? | La carte de membre et la taxe de séjour, toutes les personnes étant considérées adultes (mentionné sur le bon). |
| La « Présence journée » paie-t-elle la taxe dans l'estimation ? | Non. |
| Les gardiens voient-ils le bon après confirmation ? | Oui. |
| Faut-il interdire de modifier un séjour dont la facture est émise ? | Oui, y compris pour le resp. location et le trésorier. Ils doivent pouvoir corriger un séjour existant, passé ou facturé, par une action explicite « Modification – réouvrir le séjour ». |

## Réservation en ligne ([reservation_calendrier.md](reservation_calendrier.md))

| Question | Réponse |
|---|---|
| Garde-t-on WP Booking Calendar ? | Non : LocaGest le remplace (calendrier et formulaire) et reprend ses données ; la synchronisation est abandonnée. |
| Quelles réservations reprendre ? | Les à venir, les passées à partir de 2027, et des identifiants choisis par le resp. location (problème de facturation). |
| Comment reprendre ? | Depuis LocaGest, en lisant les tables du plugin dans la même base. |
| Une demande en attente bloque-t-elle les dates ? | Oui. |
| Anti-spam ? | Champ piège, délai minimal et limite par adresse IP, à la place du CAPTCHA. |
| Quels emails ? | Accusé, avis au resp. location, confirmation, annulation ; copie au resp. location. L'email « mise en attente » de l'ancien plugin n'est pas repris. |
| Qui règle les emails et documents ? | Le resp. location ; documents pris dans la médiathèque, en lien ou en pièce jointe. |
| Dates d'indisponibilité ? | Saisies à la main par le resp. location, avec un motif visible des gardiens et du resp. location. |
| Email vide à la reprise ? | Complété par le resp. location avant la reprise. |
| Capacité maximale ? | 69 personnes (nombre de lits). |
| Organisation obligatoire ? | Facultative pour une famille ; vérifiée quand même par le serveur. |
| « Passées à partir de 2027 » : quelle date ? | La date d'arrivée. |
| Adresse des avis et copies ? | `location@ucjgsalm.org` uniquement. |
| Rotation autour d'une demande en attente ou d'une indisponibilité ? | Oui pour une demande en attente ; non pour une indisponibilité, que le resp. location ajuste au besoin. |
| Règles de sélection des dates ? | 1 à 40 jours, 3 ans ; le jour même est refusé au public (resp. location seulement). |
| Heure d'arrivée ? | Par demi-heure (`:00` ou `:30`). |
| Reprise : tarifs et effectifs ? | Modifiables par le resp. location avant enregistrement. |
| Les séjours passés repris sont-ils à facturer ? | Non par défaut (facturés séparément) ; le resp. location peut décocher « Déjà facturé hors LocaGest » à la reprise. |
| Saisies publiques ? | Neutralisées par défaut (injections, liens), envois limités par IP et par email. |
| Conservation des demandes refusées ? | 1 an ; resp. location prévenu une semaine avant la suppression. |
| Email d'annulation ? | Automatique. |
| Éviter la double facturation d'un séjour repris ? | Case « Déjà facturé hors LocaGest », cochée par défaut pour un séjour terminé : pas de facture, hors totaux. |
| Case « Déjà facturé » cochée à tort ? | Le resp. location la décoche depuis la fiche du séjour, tant qu'aucune facture n'existe ; tracé. |
| Annuler un séjour « déjà facturé hors LocaGest » ? | Possible, sans aucun document ; décocher d'abord la case pour facturer des frais. |
| Réservation à la journée en ligne ? | Case « seulement pour la journée » ; la date entière est occupée ; arrivée de 8 h à 20 h. |
| Charte ? | Charte YMCA et style du site. |
| Intégration au site ? | Module dans une page WordPress ; calendrier des disponibilités utilisable seul, sans modification. |
| Variables dans les textes ? | Listées par un bouton (?) ; règle générale à toute l'application. |
| Quand le séjour apparaît-il dans LocaGest ? | Dès la demande, à l'état `NON_CONFIRME`. |
| LocaGest est-il sur le même WordPress que le site public ? | Oui. |
| Le site annonce 17 €, LocaGest 18 € : lequel fait foi ? | 18 € ; le site est à corriger. |
| Peut-on réserver à la journée (0 nuit) ? | Oui, sans taxe de séjour. |
| Qui peut modifier une fiche locataire existante ? | Resp. location et trésorier ; jamais la saisie du calendrier. |
| Email connu mais coordonnées différentes ? | Conservées à part sur le séjour ; le resp. location choisit de mettre à jour ou de garder la fiche, avant tout bon de réservation. |
| Comment facturer une journée (0 nuit) ? | Uniquement sans nuitée : minimum configurable au tarif journée (15 puis 40 personnes, voir ci-dessous) ; acompte de 50 % sur les participants prévus, avec ce même minimum ; ni énergie ni taxe. |
| Que facture l'annulation d'une journée ? | L'acompte. |
| Tarifs d'une journée seule ? | 10 €/personne, minimum 40 personnes (au lieu de 8 € et 15), option chauffage à 80 €. |
| Les 10 € valent-ils pour les visiteurs d'un séjour avec nuits ? | Non, 8 € conservés pour eux. |
| Qui choisit le chauffage d'une journée ? | Le resp. location à la réservation (bon et acompte) ; le gardien peut ajuster. |
| La carte de membre est-elle due pour une journée ? | Oui : obligatoire pour tout séjour, journée comme nuitée. |
| Qui règle le minimum d'une journée ? | Le trésorier (défaut 40) ; le resp. location peut le modifier à la saisie de la réservation. |
| Peut-il y avoir des personnes en journée seule dans un séjour avec nuitées ? | Oui, en supplément des nuitées. |
| Comptent-elles dans le minimum de 40 ? | Non : le minimum porte sur les nuitées de chaque nuit. |
| Leur tarif est-il multiplié par le nombre de nuits ? | Non. |
| Comment le gardien saisit-il les effectifs ? | Nuit par nuit ; le minimum est calculé pour chaque nuit ; la taxe porte sur les nuitées réelles. |
| Adultes et enfants sont-ils saisis nuit par nuit ? | Oui. |
| L'application est-elle déjà utilisée ? | Non : aucune donnée existante à reprendre pour la saisie par nuit. |
| Les personnes en nuitée sont-elles aussi comptées en journée ? | Non. |
| Statut des réservations reprises ? | Approuvée → `PLANIFIE` ; en attente → `NON_CONFIRME`. |
| Séjour déjà saisi à la main lors de la reprise ? | Aux mêmes dates, rien n'est créé ; le resp. location rattache la réservation. |
| Adresse de la maison ? | 53 rue du Haut-Fourneau, 67130 Grandfontaine. |

## Facturation ([facturation.md](facturation.md))

| Question | Réponse |
|---|---|
| Catégorie de référence du forfait absente ? | Prendre la catégorie normale (18 €). Implémenté comme la catégorie la plus chère du séjour, sans relire les tarifs (règle des snapshots). |
| Facturer un séjour dont le gardien n'a pas saisi les personnes de chaque nuit ? | Refusé. |

## Compte-rendu de séjour ([compte_rendu_sejour.md](compte_rendu_sejour.md))

| Question | Réponse |
|---|---|
| Jusqu'à quand un gardien peut-il saisir le compte-rendu ? | De l'arrivée jusqu'au séjour suivant. |
| Faut-il chiffrer les photos ? | Non. |

## Travaux ([travaux.md](travaux.md))

| Question | Réponse |
|---|---|
| Statut d'un signalement sans réponse ? | « Nouveau ». |
| Comment saisir le lieu ? | Pièce (liste configurable par l'administrateur, catégories et ordre compris, filtrable par texte) et précision dans la pièce. |
| Qui peut modifier un signalement sans réponse ? | Tous les gardiens. |
| Que préremplir depuis un compte-rendu ? | La description (le commentaire) et le séjour. |
| Créer les exemples de la spec en base ? | Non, mock de développement seulement. |
| Avertissement sur les données personnelles ? | Oui, comme pour les comptes-rendus. |
| Saisie du lieu : deux champs (filtre et liste) ? | Un seul : liste déroulante filtrable par saisie. Lieu affiché avec sa catégorie. |
| Combien de photos par signalement ? | 20 au maximum (appareil photo ou galerie), comme pour un compte-rendu ; envoi une par une. La limite ne s'applique pas au chèque. |
| Ordre et taille de la liste des travaux ? | Par date, réponses comprises, plus récent d'abord, sans mettre les urgents en tête (la case « Urgents seulement » suffit) ; pagination 10 / 25 / 100 ; nombre de réponses affiché. |

## Réouverture et annulation ([sejours.md](sejours.md#annulation-dune-réservation-confirmée))

| Question | Réponse |
|---|---|
| Comment afficher un séjour réouvert et son ancienne facture ? | Séjour « En correction » (statut conservé), ancienne facture « annulée ». |
| Les paiements de l'ancienne facture sont-ils repris ? | Oui, listés et déduits. |
| Un séjour annulé garde-t-il effectifs et suppléments ? | Non. On facture l'acompte seul ou la base de facturation (annulation tardive), sans suppléments ni taxe de séjour. |
| Quand une annulation est-elle tardive ? | Au choix du resp. location au moment d'annuler. |
| Que contient la base de facturation ? | Au choix du resp. location : forfait hébergement, avec ou sans énergie. |
| Peut-on annuler sans frais ? | Oui ; choix par défaut si le séjour est dans plus de 2 mois. |

## Consultation gardien ([vue_gardien.md](vue_gardien.md))

| Question | Réponse |
|---|---|
| Quel statut afficher pour un séjour facturé ? | Un libellé dérivé de la facture ; le statut en base ne change pas. |

## Règles comptables ([facturation.md](facturation.md#12-règles-comptables--émission-paiement-correction))

Remplacent la facture proforma, abandonnée : elle n'a pas de sens dans le métier.

| Question | Réponse |
|---|---|
| Quels statuts de facture ? | `EMISE` et `PAYEE`. Aucune ne se modifie. |
| Comment corriger une facture émise ? | Nouvelle facture « annule et remplace » ; avertissement après 4 h, sans blocage. |
| Qui corrige une facture payée ? | Le trésorier seul, par avoir et/ou facture complémentaire. |
| Que se passe-t-il au paiement ? | Le PDF est régénéré avec date, mode et référence ; numéro et contenu inchangés. |
| Régime de TVA ? | Franchise ; mention modifiable par le trésorier. |
| Une correction abandonnée ? | L'ancienne facture reste valable tant que rien ne la remplace. |
| Casse découverte après le règlement ? | Le trésorier seul corrige la saisie ; l'application déduit avoir ou complément. |
| Numérotation des avoirs ? | Série dédiée `AV-AAAA-NNN`. |
| Remboursement d'un avoir ? | Date et mode notés par le trésorier. |
| Compteur « Planifiés » ? | Les séjours à venir seulement. |

## Sécurité (revue de décembre 2026)

| Question | Réponse |
|---|---|
| Quels fichiers chiffrer au repos ? | Factures, bons de réservation et photos de chèques. |
| Existe-t-il des fichiers déjà en production ? | Non : aucune migration de fichiers. |

## Modification d'une réservation

| Question | Réponse |
|---|---|
| Que peut modifier le resp. location avant confirmation ? | Tout, y compris catégories, effectifs et suppléments (avec quantités). |
| Nom du champ « Options présaisies » ? | « Particularités », visible sur le bon de réservation. |
| Que voit-on pendant la modification ? | Ni le bon de réservation ni la facture. |

## Liste des séjours et totaux

| Question | Réponse |
|---|---|
| Réservation sur des dates déjà prises ? | Avertir sans bloquer ; la rotation le même jour est tolérée. |
| CA prévisionnel de l'année N ? | Le reste à facturer. |
| Les réservations non confirmées comptent-elles ? | Non, confirmées seulement. |
| Comment estimer et rattacher à une année ? | Comme le bon de réservation ; année de la date d'arrivée. |

## Relevé de la cuve à fioul

| Question | Réponse |
|---|---|
| Quand relever la cuve ? | À l'ouverture et à la fermeture de la maison. |
| Comment la saisir ? | Entier en litres, de 0 à 40 000 (bornes non contournables). Boutons − / + par 100 L comme simple aide à la saisie. |

## Statuts du séjour et de la facture

| Question | Réponse |
|---|---|
| Que doit-on enregistrer comme statut du séjour ? | La réservation seulement : `NON_CONFIRME`, `PLANIFIE` (confirmée), `ANNULE`. « À venir / En cours / Terminé » se calculent d'après les dates. |
| Peut-on saisir hors des dates du séjour ? | Oui, après un avertissement « vous modifiez un séjour futur/passé » à confirmer. Pas de bouton « marquer en cours ». |

## Rôles

| Question | Réponse |
|---|---|
| Peut-on cumuler plusieurs rôles ? | Oui : le trésorier et le responsable location peuvent aussi être gardiens. Les rôles WordPress standards se cumulent aussi. |

## Vue gardien dans une page du site

| Question | Réponse |
|---|---|
| La vue gardien doit-elle être utilisable hors de l'administration WordPress ? | Oui, dans une page du site. |

## Planning des gardes ([planning_gardes.md](planning_gardes.md), 2027-01-02)
| Question | Décision |
|---|---|
| Quelles notifications ? | E-mail sur les événements, plus des rappels 8 jours et 1 jour avant (réglables). Pas de SMS. |
| Combien de gardiens par séjour ? | Plusieurs. |
| Une garde doit-elle être validée ? | Non : acquise dès que le gardien la prend, le resp. location est prévenu par e-mail. |
| Réserver un week-end avant toute location ? | Oui : arrivée et départ datés ; ne bloque pas la maison. |
| Quand le gardien est-il affecté ? | À la confirmation, si le créneau couvre le jour d'arrivée ou de départ ; sans validation. |
| Avant confirmation ? | Le resp. location voit qu'un gardien s'est proposé. |
| Horaires ne couvrant pas l'arrivée ou le départ ? | Affecté quand même, avec alerte ; visible de tous, e-mail au resp. à 14 jours. |
| Location modifiée ou annulée ? | Le gardien reste affecté et est prévenu. |
| Désistement ? | Supprime aussi le créneau réservé. |
| Deux locations sur un créneau ? | N'arrive normalement pas. |
| Séjour sans gardien dans les listes ? | Bandeau « Pas encore de gardien » (gardien et resp. location). |
| Actions de la carte gardien ? | Seul « Prendre ce séjour » reste visible ; le reste sous « Actions », dans le cadre du séjour. |
| Un gardien peut-il se désister ? | Oui ; à moins de 14 jours, tous les gardiens sont prévenus. |
| Et sans gardien affecté ? | Lecture seule ; il faut d'abord prendre le séjour. |
| Quelles règles pour la checklist ? | Celles du compte-rendu (droits et période) ; les deux écrans restent. |
| Séjour terminé sans gardien ? | Prenable tant que son compte-rendu est ouvert. |
| Reprise après un retrait par le resp. location ? | Permise. |
| Où mentionner l'accueil ? | Sur la facture seulement, avec le prénom seul. |

## Écarts connus entre code et specs

- « Présence journée » est reconnue au début du nom du tarif : la renommer dans la configuration réintroduirait la taxe de séjour dans l'estimation.
- [supplements_catalogue.md](supplements_catalogue.md) : les suppléments obligatoires doivent être ajoutés à la création du séjour. Le code ne crée la ligne que pour « déjà membre » ; sinon elle apparaît à la saisie des suppléments par le gardien.

## Coordonnées et étapes (janvier 2027)

| Question | Réponse |
|---|---|
| Le gardien peut-il changer l'adresse de facturation ? | Oui, en première étape, avant d'établir la facture. |
| Comment montrer les étapes ? | Fil d'Ariane nommé : Coordonnées, Participants, Suppléments, Récapitulatif. |

## Vue gardien sur mobile (2027-01-02)
| Question | Décision |
|---|---|
| Que montre la carte d'un séjour ? | Dates, puis groupe et nom prénom. Pas de badge « À venir ». |
| Actions sur mobile ? | Regroupées sous un menu « Actions » par séjour. |
| Marges latérales ? | Supprimées sur la vue gardien. |

## Photo du chèque (2027-01-02)
| Question | Décision |
|---|---|
| Comment ajouter la photo ? | Deux boutons : « Prendre une photo » et « Choisir dans la galerie ». Les photos s'ajoutent et se retirent une par une. |
| Module de photos ? | Commun aux chèques (solde et acompte), aux travaux et aux comptes-rendus : mêmes boutons, mêmes vignettes, réduction à 1600 px dès le choix. |

## Fin de la validation des saisies libres ([supplements_catalogue.md](supplements_catalogue.md#saisie-libre--alerte-sans-validation), 2027-01-02)
| Question | Décision |
|---|---|
| Le resp. location valide-t-il les items ajoutés ? | Non. Page « À confirmer », statut et montant validé supprimés. |
| Qui est informé ? | Administrateur et trésorier, par e-mail « un item facturable a été ajouté ». |
| Quels ajouts déclenchent l'e-mail ? | Les saisies libres seules, pas les items du catalogue. |
| Que devient l'ajout d'une saisie libre au catalogue ? | Supprimé : l'item se crée à la main dans le catalogue. |

## Paiement CB HelloAsso ([paiement_cb_helloasso.md](paiement_cb_helloasso.md), 2027-01-02)
| Question | Décision |
|---|---|
| Quels montants ? | Partiels possibles ; plusieurs moyens et plusieurs paiements sur une même facture. |
| Qui propose quoi ? | Resp. location : acompte. Gardien : solde, y compris partiel. |
| Un acompte confirmé produit-il la facture d'acompte ? | Oui. Payé en plusieurs fois : la facture d'acompte est établie quand la somme atteint l'acompte demandé. |
| Comment éviter le double paiement ? | Même lien pour l'e-mail et le QR code ; LocaGest refuse un nouveau checkout quand rien n'est dû (HelloAsso ne bloque pas). |
| Paiement reçu pendant une correction ou sur un séjour annulé ? | Toujours enregistré, avec alerte au trésorier. |
| Notification perdue ? | Bouton « Vérifier le paiement ». |
| Lien sur les documents ? | Lien et QR code sur les documents non réglés, acompte comme solde. Pour l'acompte, sur le bon de réservation. |
| Le gardien peut-il encaisser un chèque ou des espèces partiels ? | Oui. |
| Qui peut « Vérifier le paiement » ? | Resp. location, gardien et trésorier. |
| Comment le PDF désigne-t-il une CB ? | « Paiement CB ». |
| Quelle référence dans HelloAsso ? | Le numéro de facture en plus du libellé (objet et dates), 250 caractères au plus. |
| À qui part l'alerte sur un paiement CB à vérifier ? | Par e-mail à tous les utilisateurs ayant le rôle trésorier (choix d'implémentation, à confirmer). |
| Acompte CB partiel puis annulation ? | Facture d'acompte pour la somme reçue, puis avoir. |
| Acompte abaissé à la somme déjà reçue ? | La facture d'acompte est établie aussitôt. |
| Où saisir les identifiants HelloAsso ? | Par le développeur dans `wp-config.php`, sans écran ni chiffrement (remplace la saisie par le trésorier). |
| CB qui couvre une facture en cours de correction ? | Exceptionnel (l'état des lieux précède la facture) : pas de règle spéciale, elle passe `PAYEE` et le trésorier poursuit. |

## Signalement de bug (2027-01-02)
| Question | Décision |
|---|---|
| Comment un gardien sans compte GitHub signale-t-il un bug ? | Depuis l'application ; le serveur crée l'issue avec un compte technique. |
| Données personnelles ? | Rappel dans les modèles et le formulaire ; le dépôt est public. |

## Refonte de la navigation du backoffice (2027-01-02)

Demande : plus de menus principaux « trésorier / resp. location / admin » ; chaque entrée est visible selon les droits. Menu « Configuration » avec les sous-onglets « Données facturation », « Tarifs / personne », « Items », « Checklist », « Pièces », « Bon de réservation », « Général ». Les totaux de la page Séjours passent sur le tableau de bord trésorier, qui affiche aussi les dernières factures émises ou payées (par date d'événement), les poubelles du mois dernier et un graphe du stock de fioul relevé.

| Question | Décision |
|---|---|
| Où vont les textes du bon de réservation ? | Onglet à part, modifiable aussi par le resp. location. |
| Et les autres réglages hors facture ? | Onglet « Général ». |
| Quel indicateur poubelles ? | Poubelles vidées par la collecte des déchets, en séparant ordures et recyclable (nouveau). |
| Séparer aussi les poubelles sorties (fermeture) ? | Oui. |
| Saisies existantes non triées ? | Comptées en ordures ; l'item actuel devient « ordures », « recyclable » démarre à zéro. |
| Que devient l'existant du tableau de bord (4 chiffres, derniers séjours) ? | Tout remplacé. |
| Quels documents dans les dernières factures ? | Tous : factures, acomptes et avoirs, avec type et statut. |
