import { useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from './ErrorBanner'
import { ChoixPhotos } from './ChoixPhotos'
import { messageRefus } from '../../services/api'
import { FormatPhotoError, reduirePhotos } from '../../utils/photo'
import type { Photo } from '../../types'

interface PhotosProps {
  photos: Photo[]
  modifiable: boolean
  onAjouter: (images: Blob[]) => Promise<unknown>
  onSupprimer: (id: string) => Promise<unknown>
}

/** Vignettes, ajout (appareil photo ou galerie) et suppression. */
export function Photos({ photos, modifiable, onAjouter, onSupprimer }: PhotosProps) {
  const [envoi, setEnvoi] = useState(false)
  const [message, setMessage] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)

  const executer = async (action: () => Promise<unknown>, enCours: string, fait: string) => {
    setErreur(null)
    setEnvoi(true)
    setMessage(enCours)
    try {
      await action()
      setMessage(fait)
    } catch (err) {
      setMessage('')
      setErreur(err instanceof FormatPhotoError ? err.message : messageRefus(err, [400, 409]) ?? "La photo n'a pas pu être traitée, veuillez réessayer.")
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <div className={styles.formGroup}>
      <h2 className={styles.cardTitle}>Photos</h2>
      {erreur && <ErrorBanner message={erreur} />}
      <ul style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 8, listStyle: 'none', padding: 0 }}>
        {photos.map((photo, i) => (
          <li key={photo.id} style={{ position: 'relative' }}>
            <a href={photo.url} target="_blank" rel="noreferrer">
              <img src={photo.url} alt={`Photo ${i + 1}`} style={{ width: 96, height: 96, objectFit: 'cover', borderRadius: 8 }} />
            </a>
            {modifiable && (
              <button
                type="button"
                style={{ position: 'absolute', top: 2, right: 2, width: 28, height: 28 }}
                onClick={() => { if (window.confirm('Supprimer cette photo ?')) void executer(() => onSupprimer(photo.id), 'Suppression de la photo…', 'Photo supprimée') }}
              >
                <span aria-hidden="true">✕</span><span className="sr-only">Supprimer la photo {i + 1}</span>
              </button>
            )}
          </li>
        ))}
      </ul>
      {photos.length === 0 && !modifiable && <p>Aucune photo.</p>}
      <output className="sr-only">{message}</output>
      {modifiable && (
        <>
          {envoi && <p aria-hidden="true">Envoi…</p>}
          <ChoixPhotos envoi={envoi} onChoisir={(fichiers) =>
            void executer(async () => onAjouter(await reduirePhotos(fichiers)), 'Envoi des photos…', 'Photos ajoutées')} />
        </>
      )}
    </div>
  )
}
