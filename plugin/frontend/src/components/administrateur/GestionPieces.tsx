import { useCallback, useEffect, useId, useState } from 'react'
import styles from '../responsable/Desktop.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { pieceApi } from '../../services/api'
import { deplacer } from '../../utils/ordre'
import type { PieceCategorie } from '../../types'

interface LigneProps {
  nom: string
  /** Change après un échec : le champ reprend la valeur enregistrée */
  version: number
  premier: boolean
  dernier: boolean
  onRenommer: (nom: string) => void
  onDeplacer: (delta: number) => void
  onRetirer: () => void
}

function Ligne({ nom, version, premier, dernier, onRenommer, onDeplacer, onRetirer }: LigneProps) {
  const id = useId()
  return (
    <div style={{ display: 'flex', gap: 8, marginBottom: 6 }}>
      <label className="sr-only" htmlFor={id}>Nom de {nom}</label>
      <input
        key={`${nom}-${version}`}
        id={id}
        className={styles.dformInput}
        maxLength={100}
        defaultValue={nom}
        onBlur={(e) => {
          const saisi = e.target.value.trim()
          if (!saisi) e.target.value = nom
          else if (saisi !== nom) onRenommer(saisi)
        }}
      />
      <button type="button" disabled={premier} onClick={() => onDeplacer(-1)}><span className="sr-only">Monter {nom}</span><span aria-hidden="true">↑</span></button>
      <button type="button" disabled={dernier} onClick={() => onDeplacer(1)}><span className="sr-only">Descendre {nom}</span><span aria-hidden="true">↓</span></button>
      <button type="button"
        onClick={() => { if (window.confirm(`Retirer « ${nom} » de la liste ?`)) onRetirer() }}><span className="sr-only">Retirer {nom}</span><span aria-hidden="true">🗑</span></button>
    </div>
  )
}

function Ajout({ libelle, onAjouter }: { libelle: string; onAjouter: (nom: string) => Promise<boolean> }) {
  const [nom, setNom] = useState('')
  const id = useId()
  return (
    <form style={{ display: 'flex', gap: 8, marginTop: 8 }}
      onSubmit={async (e) => {
        e.preventDefault()
        // En cas d'échec, la saisie reste dans le champ
        if (nom.trim() && await onAjouter(nom.trim())) setNom('')
      }}>
      <label className="sr-only" htmlFor={id}>{libelle}</label>
      <input className={styles.dformInput} id={id} placeholder={libelle} maxLength={100}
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
  const [message, setMessage] = useState('')

  const recharger = useCallback(
    () => pieceApi.lister().then(setCategories).catch(() => setErreur('Impossible de charger les pièces.')),
    [],
  )
  useEffect(() => { void recharger() }, [recharger])

  const executer = async (action: () => Promise<unknown>) => {
    setErreur(null)
    setMessage('')
    let reussi = true
    try {
      await action()
    } catch {
      reussi = false
      setErreur("La modification n'a pas été enregistrée.")
    }
    await recharger()
    if (reussi) setMessage('Modification enregistrée')
    else setVersion((v) => v + 1)
    return reussi
  }

  if (!categories) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement..." />

  return (
    <>
      {erreur && <ErrorBanner message={erreur} />}
      <output>{message}</output>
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
              onAjouter={(nom) => executer(() => pieceApi.creerPiece(categorie.id, nom))} />
          </div>
        </details>
      ))}
      <Ajout libelle="Nouvelle catégorie" onAjouter={(nom) => executer(() => pieceApi.creerCategorie(nom))} />
    </>
  )
}
