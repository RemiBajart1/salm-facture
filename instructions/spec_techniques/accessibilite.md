# Accessibilité (a11y) — règle impérative

Référence : WCAG 2.2 niveau AA. Toute interface (React, HTML généré côté PHP, emails, PDF) la respecte.
**À vérifier à chaque revue de code** : un écart est bloquant au même titre qu'un bug.

## Liste de contrôle

### Structure et sémantique
- [ ] Élément natif adapté à l'usage : `button` (action), `a` (navigation), `nav`, `main`, `h1`–`h6`, `table`, `ul`, `fieldset`, `dialog`.
- [ ] Aucun `div` / `span` cliquable.
- [ ] **HTML natif d'abord, ARIA en dernier recours** (première règle ARIA du W3C) :

  | Besoin | Natif |
  |---|---|
  | Nommer un champ | `<label htmlFor>` (masqué par `.sr-only` si besoin) |
  | Nommer un bouton ou un lien | texte visible, complété par `<span className="sr-only">` |
  | Grouper des champs | `fieldset` + `legend` |
  | Bascule, choix unique | `input type="checkbox"` / `type="radio"` |
  | Message de statut | `output` |
  | Nommer un tableau, une zone défilante | `caption`, `figure` + `figcaption` |

  Seuls admis, faute d'équivalent natif : `aria-hidden` (décor), `aria-current`, `aria-sort`, `aria-invalid`,
  `aria-describedby` (message d'erreur d'un champ), `aria-labelledby` (`dialog`), `aria-label` (distinguer
  plusieurs `nav`) et `role="alert"`. Le test `accessibilite.test.tsx` refuse les autres.
- [ ] Un seul `h1` par écran, niveaux de titres sans saut.
- [ ] Tableaux de données : `th` avec `scope`, `caption`.
- [ ] `lang="fr"` sur chaque document HTML, titre de document renseigné.

### Clavier et focus
- [ ] Toute action est réalisable au clavier, dans un ordre logique.
- [ ] Focus toujours visible (jamais d'`outline: none` sans remplacement).
- [ ] Le focus suit les changements d'écran et revient à un endroit logique après fermeture.
- [ ] Modale : `<dialog>` (composant `common/Modale`), focus retenu, Échap ferme, focus restitué.

### Perception
- [ ] Contraste texte ≥ 4,5:1 (3:1 si ≥ 24 px, ou ≥ 18,7 px gras), y compris sur fonds teintés.
- [ ] Contraste ≥ 3:1 pour les bordures de champs, le focus et les graphismes porteurs d'information.
- [ ] Aucune information portée par la seule couleur (ajouter texte, symbole ou forme).
- [ ] Pas d'`opacity` pour griser un contenu qui reste à lire.
- [ ] Image informative : `alt` descriptif ; image ou émoji décoratif : `alt=""` ou `aria-hidden="true"`.
- [ ] Zoom non bloqué (pas de `user-scalable=no` ni `maximum-scale`), lisible à 200 % et sans défilement horizontal à 320 px (tableaux exceptés).
- [ ] Animations coupées si `prefers-reduced-motion`.

### Formulaires et messages
- [ ] Chaque champ a un libellé associé (`label htmlFor`) ; un placeholder n'est pas un libellé.
- [ ] Champs obligatoires : attribut `required` et repère visible.
- [ ] Bouton à icône seule : texte `.sr-only`. Le nom accessible contient le texte visible.
- [ ] Erreurs : `role="alert"` ; confirmations : `output` ; champ en erreur : `aria-invalid` et `aria-describedby`.
- [ ] Cible cliquable d'au moins 24 × 24 px.

## Vérification

- `plugin/frontend/src/accessibilite.test.tsx` (axe-core) : ajouter tout nouvel écran. jsdom ne mesure ni les
  contrastes ni la mise en page : contrôler ceux-ci dans un navigateur (axe DevTools, zoom 200 %, 320 px).
- Clavier : parcourir l'écran modifié avec Tab / Maj+Tab / Entrée / Espace / Échap.

## Limite connue

Les PDF (factures, bons de réservation) sont produits par dompdf, qui ne génère pas de PDF balisé (PDF/UA).
Les informations essentielles sont aussi reprises dans le corps des emails et dans l'application.
