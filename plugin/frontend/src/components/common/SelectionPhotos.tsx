import { ChoixPhotos } from './ChoixPhotos'
import { ErrorBanner } from './ErrorBanner'
import { Vignettes } from './Vignettes'
import { useFocusApresRetrait } from '../../hooks/useFocusApresRetrait'
import type { usePhotosEnAttente } from '../../hooks/usePhotosEnAttente'

/** Choix des photos à joindre avant envoi : chèque, nouveau signalement. */
export function SelectionPhotos({ selection, desactive = false }: {
  selection: ReturnType<typeof usePhotosEnAttente>
  desactive?: boolean
}) {
  const { photos, plein, maximum, preparation, erreur, annonce, ajouter, retirer } = selection
  const { zone, retenir } = useFocusApresRetrait(photos.length)

  return (
    <div ref={zone}>
      {erreur && <ErrorBanner message={erreur} />}
      <Vignettes photos={photos} desactive={preparation || desactive}
        onRetirer={(id, rang) => { retenir(rang); retirer(Number(id)) }} />
      <output>{preparation ? 'Préparation des photos…' : annonce}</output>
      {plein
        ? <p>Maximum de {maximum} photos atteint.</p>
        : <ChoixPhotos envoi={preparation || desactive} onChoisir={(fichiers) => void ajouter(fichiers)} />}
    </div>
  )
}
