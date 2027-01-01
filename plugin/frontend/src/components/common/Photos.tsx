import { useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from './ErrorBanner'
import { messageRefus } from '../../services/api'
import { FormatPhotoError, reduirePhoto } from '../../utils/photo'
import type { Photo } from '../../types'

interface PhotosProps {
  photos: Photo[]
  modifiable: boolean
  onAjouter: (images: Blob[]) => Promise<unknown>
  onSupprimer: (id: string) => Promise<unknown>
}

/** Vignettes, ajout (appareil photo ou fichiers) et suppression. */
export function Photos({ photos, modifiable, onAjouter, onSupprimer }: PhotosProps) {
  const [envoi, setEnvoi] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)

  const executer = async (action: () => Promise<unknown>) => {
    setErreur(null)
    setEnvoi(true)
    try {
      await action()
    } catch (err) {
      setErreur(err instanceof FormatPhotoError ? err.message : messageRefus(err) ?? "La photo n'a pas pu être traitée, veuillez réessayer.")
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <div className={styles.formGroup}>
      <div className={styles.formLabel}>Photos</div>
      {erreur && <ErrorBanner message={erreur} />}
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 8 }}>
        {photos.map((photo, i) => (
          <div key={photo.id} style={{ position: 'relative' }}>
            <a href={photo.url} target="_blank" rel="noreferrer">
              <img src={photo.url} alt={`Photo ${i + 1}`} style={{ width: 96, height: 96, objectFit: 'cover', borderRadius: 8 }} />
            </a>
            {modifiable && (
              <button
                type="button"
                aria-label={`Supprimer la photo ${i + 1}`}
                style={{ position: 'absolute', top: 2, right: 2, width: 28, height: 28 }}
                onClick={() => { if (window.confirm('Supprimer cette photo ?')) void executer(() => onSupprimer(photo.id)) }}
              >
                ✕
              </button>
            )}
          </div>
        ))}
        {photos.length === 0 && !modifiable && <span>Aucune photo.</span>}
      </div>
      {modifiable && (
        <label className={styles.libreBtn} style={{ display: 'block', textAlign: 'center', cursor: 'pointer' }}>
          {envoi ? 'Envoi…' : '📷 Ajouter des photos'}
          <input
            type="file"
            accept="image/*"
            multiple
            hidden
            disabled={envoi}
            onChange={(e) => {
              const fichiers = Array.from(e.target.files ?? [])
              e.target.value = ''
              if (fichiers.length) void executer(async () => onAjouter(await Promise.all(fichiers.map(reduirePhoto))))
            }}
          />
        </label>
      )}
    </div>
  )
}
