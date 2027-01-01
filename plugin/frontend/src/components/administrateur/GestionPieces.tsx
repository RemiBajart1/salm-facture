import { useCallback, useEffect, useState } from 'react'
import styles from '../responsable/Desktop.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { pieceApi } from '../../services/api'
import { deplacer } from '../../utils/ordre'
import type { PieceCategorie } from '../../types'

interface LigneProps {
  nom: string
  /** Change après chaque écriture : le champ reprend la valeur enregistrée, même en cas d'échec */
  version: number
  premier: boolean
  dernier: boolean
  onRenommer: (nom: string) => void
  onDeplacer: (delta: number) => void
  onRetirer: () => void
}

function Ligne({ nom, version, premier, dernier, onRenommer, onDeplacer, onRetirer }: LigneProps) {
  return (
    <div style={{ display: 'flex', gap: 8, marginBottom: 6 }}>
      <input
        key={`${nom}-${version}`}
        className={styles.dformInput}
        aria-label={`Nom de ${nom}`}
        maxLength={100}
        defaultValue={nom}
        onBlur={(e) => {
          const saisi = e.target.value.trim()
          if (saisi && saisi !== nom) onRenommer(saisi)
        }}
      />
      <button type="button" aria-label={`Monter ${nom}`} disabled={premier} onClick={() => onDeplacer(-1)}>↑</button>
      <button type="button" aria-label={`Descendre ${nom}`} disabled={dernier} onClick={() => onDeplacer(1)}>↓</button>
      <button type="button" aria-label={`Retirer ${nom}`}
        onClick={() => { if (window.confirm(`Retirer « ${nom} » de la liste ?`)) onRetirer() }}>🗑</button>
    </div>
  )
}

function Ajout({ libelle, onAjouter }: { libelle: string; onAjouter: (nom: string) => void }) {
  const [nom, setNom] = useState('')
  return (
    <form style={{ display: 'flex', gap: 8, marginTop: 8 }}
      onSubmit={(e) => { e.preventDefault(); if (nom.trim()) { onAjouter(nom.trim()); setNom('') } }}>
      <input className={styles.dformInput} aria-label={libelle} placeholder={libelle} maxLength={100}
        value={nom} onChange={(e) => setNom(e.target.value)} />
      <button type="submit">Ajouter</button>
    </form>
  )
}

/** Pièces de la maison proposées dans les signalements de travaux. */
export function GestionPieces() {
  const [categories, setCategories] = useState<PieceCategorie[] | null>(null)
  const [erreur, setErreur] = useState<string | null>(null)
  const [version, setVersion] = useState(0)

  const recharger = useCallback(
    () => pieceApi.lister().then(setCategories).catch(() => setErreur('Impossible de charger les pièces.')),
    [],
  )
  useEffect(() => { void recharger() }, [recharger])

  const executer = async (action: () => Promise<unknown>) => {
    setErreur(null)
    try {
      await action()
    } catch {
      setErreur("La modification n'a pas été enregistrée.")
    }
    await recharger()
    setVersion((v) => v + 1)
  }

  if (!categories) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement..." />

  return (
    <>
      {erreur && <ErrorBanner message={erreur} />}
      {categories.map((categorie, i) => (
        <details key={categorie.id} className={styles.dcard}>
          <summary>{categorie.nom} ({categorie.pieces.length})</summary>
          <Ligne
            version={version}
            nom={categorie.nom}
            premier={i === 0}
            dernier={i === categories.length - 1}
            onRenommer={(nom) => void executer(() => pieceApi.renommerCategorie(categorie.id, nom))}
            onDeplacer={(delta) => void executer(() => pieceApi.ordonnerCategories(deplacer(categories, i, delta)))}
            onRetirer={() => void executer(() => pieceApi.retirerCategorie(categorie.id))}
          />
          <div style={{ marginLeft: 24 }}>
            {categorie.pieces.map((piece, j) => (
              <Ligne
                key={piece.id}
                version={version}
                nom={piece.nom}
                premier={j === 0}
                dernier={j === categorie.pieces.length - 1}
                onRenommer={(nom) => void executer(() => pieceApi.renommerPiece(piece.id, nom))}
                onDeplacer={(delta) => void executer(() => pieceApi.ordonnerPieces(deplacer(categorie.pieces, j, delta)))}
                onRetirer={() => void executer(() => pieceApi.retirerPiece(piece.id))}
              />
            ))}
            <Ajout libelle={`Nouvelle pièce dans ${categorie.nom}`}
              onAjouter={(nom) => void executer(() => pieceApi.creerPiece(categorie.id, nom))} />
          </div>
        </details>
      ))}
      <Ajout libelle="Nouvelle catégorie" onAjouter={(nom) => void executer(() => pieceApi.creerCategorie(nom))} />
    </>
  )
}
