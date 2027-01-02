import { useRef, useState, type KeyboardEvent } from 'react'
import styles from '../gardien/Gardien.module.css'
import { lieu } from './statuts'
import type { PieceCategorie } from '../../types'

const normaliser = (texte: string) => texte.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

interface SelectPieceProps {
  categories: PieceCategorie[]
  valeur: string
  /** Libellé de la pièce actuelle : il reste affiché même si elle est retirée de la liste */
  libelleActuel?: string
  onChange: (pieceId: string) => void
}

/**
 * Liste déroulante des pièces dans laquelle on peut écrire pour filtrer.
 * Champ et boutons natifs : la liste HTML (datalist) ignore mal les accents et s'affiche mal sur téléphone.
 */
export function SelectPiece({ categories, valeur, libelleActuel, onChange }: SelectPieceProps) {
  const [ouverte, setOuverte] = useState(false)
  /** Texte tapé ; null tant que rien n'est saisi : la liste est alors complète */
  const [saisie, setSaisie] = useState<string | null>(null)
  /** Texte tapé puis abandonné sans choisir de pièce */
  const [abandon, setAbandon] = useState(false)
  const champ = useRef<HTMLInputElement>(null)
  const liste = useRef<HTMLUListElement>(null)

  const mots = normaliser(saisie ?? '').split(/[\s/]+/).filter(Boolean)
  const visibles = categories
    .map((c) => ({ ...c, pieces: c.pieces.filter((p) => mots.every((m) => normaliser(`${c.nom} ${p.nom}`).includes(m))) }))
    .filter((c) => c.pieces.length > 0)
  const nombre = visibles.reduce((n, c) => n + c.pieces.length, 0)
  const categorie = categories.find((c) => c.pieces.some((p) => p.id === valeur))
  const libelle = categorie
    ? lieu(categorie.nom, categorie.pieces.find((p) => p.id === valeur)!.nom)
    : valeur && (libelleActuel ?? 'Pièce indisponible : choisissez-en une autre')

  const fermer = () => { setOuverte(false); setSaisie(null) }
  // En quittant le champ : un nom écrit en entier vaut un choix, sinon on le dit.
  const quitter = () => {
    const texte = normaliser(saisie?.trim() ?? '')
    const exactes = categories.flatMap((c) => c.pieces
      .filter((p) => [p.nom, lieu(c.nom, p.nom)].some((nom) => normaliser(nom) === texte)))
    if (exactes.length === 1) onChange(exactes[0]!.id)
    else if (texte) setAbandon(true)
    fermer()
  }
  const choisir = (id: string) => {
    setAbandon(false)
    onChange(id)
    fermer()
    champ.current?.focus()
  }
  const options = () => Array.from(liste.current?.querySelectorAll('button') ?? [])

  const clavier = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && ouverte) {
      e.preventDefault()
      fermer()
      champ.current?.focus()
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      if (!ouverte) return setOuverte(true)
      const boutons = options()
      const rang = boutons.indexOf(document.activeElement as HTMLButtonElement) + (e.key === 'ArrowDown' ? 1 : -1)
      if (rang < 0) champ.current?.focus()
      else boutons[Math.min(rang, boutons.length - 1)]?.focus()
    } else if (e.key === 'Enter' && e.target === champ.current) {
      e.preventDefault()
      const premiere = mots.length ? visibles[0]?.pieces[0] : undefined
      if (ouverte && premiere) choisir(premiere.id)
    }
  }

  return (
    <div className={styles.formGroup} onKeyDown={clavier}
      onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget)) quitter() }}>
      <label className={`${styles.formLabel} requis`} htmlFor="travail-piece">Pièce</label>
      <div className={styles.comboLigne}>
        <input
          ref={champ}
          id="travail-piece"
          className={styles.formInput}
          required
          autoComplete="off"
          placeholder="Tapez ou choisissez (ex : chambre 2)"
          value={saisie ?? libelle}
          onFocus={(e) => e.target.select()}
          onClick={(e) => { if (!ouverte) { setOuverte(true); e.currentTarget.select() } }}
          aria-invalid={(abandon && !valeur) || undefined}
          aria-describedby={abandon ? 'travail-piece-erreur' : undefined}
          onChange={(e) => { setSaisie(e.target.value); setOuverte(true); setAbandon(false) }}
        />
        <button type="button" className={styles.comboBouton}
          // Sans cela, le champ perd le focus avant le clic (Safari) et la liste se rouvre aussitôt.
          onMouseDown={(e) => e.preventDefault()}
          // Le focus doit rester dans le composant : c'est sa sortie qui referme la liste.
          onClick={(e) => { e.currentTarget.focus(); if (ouverte) quitter(); else setOuverte(true) }}>
          <span aria-hidden="true">{ouverte ? '▲' : '▼'}</span>
          <span className="sr-only">{ouverte ? 'Masquer' : 'Afficher'} la liste des pièces</span>
        </button>
      </div>
      {abandon && (
        <p id="travail-piece-erreur" role="alert">
          {valeur ? 'Pièce inchangée' : 'Pièce non choisie'} : appuyez sur une pièce de la liste.
        </p>
      )}
      {ouverte && (
        <ul ref={liste} className={styles.comboListe} onMouseDown={(e) => e.preventDefault()}>
          {visibles.map((c) => (
            <li key={c.id}>
              <span className={styles.comboCategorie}>{c.nom}</span>
              <ul>
                {c.pieces.map((p) => (
                  <li key={p.id}>
                    <button type="button" className={styles.comboOption} aria-current={p.id === valeur || undefined}
                      onClick={() => choisir(p.id)}>
                      {p.nom}<span className="sr-only">, {c.nom}</span>
                      {p.id === valeur && <span aria-hidden="true"> ✓</span>}
                    </button>
                  </li>
                ))}
              </ul>
            </li>
          ))}
          {nombre === 0 && <li className={styles.comboCategorie}>Aucune pièce trouvée</li>}
        </ul>
      )}
      <output className="sr-only">{ouverte && mots.length > 0 && `${nombre} pièce(s) proposée(s)`}</output>
    </div>
  )
}
