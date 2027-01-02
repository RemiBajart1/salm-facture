La vue gardien par défaut est la liste des séjours, classés par date de début. 
A l'ouverture il y a un filtre "en cours / à venir", qu'il peut supprimer. 
Les séjours passés apparaissent visuellement mis en arrière
Le séjour en cours ou prochain séjour est visuellement mis en avant
Le dernier séjour passé reste dans la vue par défaut, pour pouvoir encore le corriger


Il peut cliquer sur un séjour pour arriver à l'écran de saisie du séjour (existant)

Les séjours annulés ne sont jamais montrés au gardien (liste, détail, bon, facture : `403`).

Le bouton « Bon de réservation » ouvre un écran en consultation seule : données de la réservation, effectifs prévus, suppléments, acompte et PDF du bon valide. Les notes internes y figurent (jamais sur le PDF).

Une facture établie est consultable depuis la liste.

Statut affiché (gardien et resp. location) : « Facturé » ou « Réglé » selon la facture, « En correction » pendant une correction, sinon la phase du séjour ; le statut enregistré n'est pas modifié.

La liste doit comporter : 
- nom du groupe
- Objet du séjour
- Dates du séjour
- Gardiens affectés, et les actions de [garde](planning_gardes.md)




## Étapes de la facturation

Un fil d'Ariane nomme les quatre étapes : **Coordonnées**, **Participants**, **Suppléments**, **Récapitulatif**. On revient sur une étape passée en touchant son nom.

À l'étape Coordonnées, le gardien (comme le resp. location et le trésorier) saisit ou corrige l'**adresse de facturation**, le **code postal**, la **ville** et le **téléphone** avant d'établir la facture ; le nom et l'e-mail sont en lecture seule. Ces coordonnées sont enregistrées sur la fiche du locataire, donc partagées par ses séjours ; les factures déjà établies ne changent pas. Une adresse vide est signalée sans bloquer. La facture imprime la rue puis « code postal ville » à la ligne. Les adresses saisies avant l'ajout du code postal et de la ville ne sont pas découpées. Une adresse corrigée sur une facture (erreur administrative) se saisit en entier et vide le code postal et la ville de la fiche. À la création d'un séjour pour un locataire connu (même e-mail), un champ laissé vide conserve la valeur de la fiche.


## Carte d'un séjour dans la liste
- En premier les dates, puis le nom du groupe suivi des nom et prénom du locataire.
- Le statut « À venir » n'est pas affiché ; les autres (En cours, Facturé, Réglé, Non confirmé…) le sont.

## Carte d'un séjour
- « Prendre ce séjour » reste visible ; les autres actions (horaires, désistement, checklist, compte-rendu, bon de réservation, facture) sont regroupées sous un menu « Actions », sur tous les écrans.
- Les boutons sont dans le cadre du séjour.

## Sur mobile (moins de 768 px)
- La vue gardien occupe toute la largeur de l'écran, sans les marges du thème du site.
