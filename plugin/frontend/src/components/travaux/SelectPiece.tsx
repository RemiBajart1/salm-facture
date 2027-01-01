import { useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import type { PieceCategorie } from '../../types'

const normaliser = (texte: string) => texte.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

interface SelectPieceProps {
  categories: PieceCategorie[]
  valeur: string
  /** Libellé de la pièce actuelle : elle reste proposée même retirée de la liste */
  libelleActuel?: string
  onChange: (pieceId: string) => void
}

/** Liste déroulante des pièces par catégorie, filtrée par une saisie texte. */
export function SelectPiece({ categories, valeur, libelleActuel, onChange }: SelectPieceProps) {
  const [filtre, setFiltre] = useState('')
  const recherche = normaliser(filtre.trim())
  const visibles = categories
    .map((c) => ({
      ...c,
      pieces: c.pieces.filter((p) => p.id === valeur || normaliser(`${p.nom} ${c.nom}`).includes(recherche)),
    }))
    .filter((c) => c.pieces.length > 0)
  const retiree = valeur !== '' && !categories.some((c) => c.pieces.some((p) => p.id === valeur))

  return (
    <div className={styles.formGroup}>
      <label className="sr-only" htmlFor="travail-filtre-piece">Filtrer les pièces</label>
      <input
        className={styles.formInput}
        id="travail-filtre-piece"
        type="search"
        placeholder="Tapez pour filtrer (ex : chambre 2)"
        value={filtre}
        onChange={(e) => setFiltre(e.target.value)}
      />
      <label className={`${styles.formLabel} requis`} htmlFor="travail-piece">Pièce</label>
      <select id="travail-piece" required className={styles.formInput} value={valeur} onChange={(e) => onChange(e.target.value)}>
        <option value="">— Choisir —</option>
        {retiree && <option value={valeur}>{libelleActuel ?? 'Pièce indisponible : choisissez-en une autre'}</option>}
        {visibles.map((c) => (
          <optgroup key={c.id} label={c.nom}>
            {c.pieces.map((p) => <option key={p.id} value={p.id}>{p.nom}</option>)}
          </optgroup>
        ))}
      </select>
      <output className="sr-only">
        {recherche && `${visibles.reduce((n, c) => n + c.pieces.length, 0)} pièce(s) proposée(s)`}
      </output>
    </div>
  )
}
