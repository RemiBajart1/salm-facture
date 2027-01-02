import { useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from './ErrorBanner'
import { ChoixPhotos } from './ChoixPhotos'
import { Vignettes } from './Vignettes'
import { useFocusApresRetrait } from '../../hooks/useFocusApresRetrait'
import { EnvoiPartielError, messageRefus } from '../../services/api'
import { FormatPhotoError, reduirePhotos } from '../../utils/photo'
import { MAX_PHOTOS, messageLimite } from '../../utils/limites'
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

  const { zone, retenir } = useFocusApresRetrait(photos.length)

  const executer = async (action: () => Promise<unknown>, enCours: string, fait: string) => {
    setErreur(null)
    setEnvoi(true)
    setMessage(enCours)
    try {
      await action()
      setMessage(fait)
    } catch (err) {
      setMessage('')
      setErreur(err instanceof FormatPhotoError || err instanceof EnvoiPartielError ? err.message : messageRefus(err, [400, 409]) ?? "La photo n'a pas pu être traitée, veuillez réessayer.")
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <div ref={zone} className={styles.formGroup}>
      <h2 className={styles.cardTitle}>Photos</h2>
      {erreur && <ErrorBanner message={erreur} />}
      <Vignettes
        photos={photos}
        action="Supprimer"
        onRetirer={modifiable ? (id, rang) => {
          if (!window.confirm('Supprimer cette photo ?')) return
          retenir(rang)
          void executer(() => onSupprimer(String(id)), 'Suppression de la photo…', 'Photo supprimée')
        } : undefined}
      />
      {photos.length === 0 && !modifiable && <p>Aucune photo.</p>}
      <output className="sr-only">{message}</output>
      {modifiable && (
        <>
          {envoi && <p aria-hidden="true">Envoi…</p>}
          {photos.length >= MAX_PHOTOS ? (
            <p>Maximum de {MAX_PHOTOS} photos atteint.</p>
          ) : (
            <ChoixPhotos envoi={envoi} onChoisir={(fichiers) =>
              void executer(async () => {
                const retenus = fichiers.slice(0, MAX_PHOTOS - photos.length)
                const { images, erreur } = await reduirePhotos(retenus)
                if (images.length) await onAjouter(images)
                if (retenus.length < fichiers.length) throw new EnvoiPartielError(messageLimite(fichiers.length - retenus.length))
                if (erreur) throw erreur
              }, 'Envoi des photos…', 'Photos ajoutées')} />
          )}
        </>
      )}
    </div>
  )
}
