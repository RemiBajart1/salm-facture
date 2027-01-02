# Module — Planning des gardes

| Rôle | Accès |
|---|---|
| **Gardien** | ✏️ Prise de garde, désistement |
| **Gardien** | 👁 Liste des séjours passés, en cours et futurs, avec leurs gardiens |
| **Resp. location** | ✏️ Gestion complète du planning (onglet « Planning des gardes ») |

## Description

Gestion du planning des gardiens pour chaque séjour. Remplace l'excel partagé et les demandes par mail ou formulaire Google.

Un séjour peut avoir **plusieurs gardiens**. Leur nom (« Prénom I. ») apparaît sur la liste des séjours. La facture ne porte que leur **prénom** (voir [Facturation](facturation.md#45-bis-gardiens-sur-la-facture)).

## Prise de garde (gardien)

- Le gardien prend un séjour **confirmé**, en cours ou à venir : la garde est acquise **sans validation**. Le resp. location est prévenu par e-mail.
- Plusieurs gardiens peuvent s'ajouter ; aucun n'en retire un autre. Un gardien retiré par le resp. location peut reprendre le séjour.
- Séjour **terminé resté sans gardien** : prenable tant que son compte-rendu est ouvert (jusqu'à l'arrivée suivante).

### Désistement

- Le gardien se désiste tant que le séjour n'est pas commencé.
- Le resp. location est prévenu.
- Si l'arrivée est dans moins de 14 jours, **tous les autres gardiens** sont prévenus.

## Gestion du planning (resp. location)

- Ajouter un gardien à un séjour confirmé ; retirer un gardien (réaffecter = retirer puis ajouter).
- Un séjour non confirmé est masqué aux gardiens : pas de garde avant la confirmation.

## Notifications (e-mail uniquement, pas de SMS)

| Événement | Destinataire |
|---|---|
| Garde prise par un gardien, désistement | resp. location (`email_resp_location`) |
| Affectation ou retrait par le resp. location (retrait : séjour non terminé) | le gardien |
| Désistement à moins de 14 jours | tous les autres gardiens |
| Rappels avant l'arrivée (8 jours et 1 jour, réglables par le trésorier) | les gardiens affectés |

Le rappel : « Vous êtes de garde pour le séjour du … au …, pensez à vérifier les comptes-rendus du séjour précédent. » Il est envoyé par le planificateur de WordPress (une fois par jour, déclenché par les visites du site).

## Droits de saisie liés au planning

Le [compte-rendu](compte_rendu_sejour.md) et la [checklist](checklist.md) ne sont modifiables que par les gardiens du séjour. La saisie de la facture reste ouverte à tout gardien.
