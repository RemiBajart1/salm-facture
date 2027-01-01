import { useState } from 'react'
import { ErrorBanner } from './ErrorBanner'
import { sejourApi } from '../../services/api'

/** Consultation des photos du chèque d'un paiement. */
export function PhotosCheque({ sejourId, paiementId }: { sejourId: string; paiementId: string }) {
  const [urls, setUrls]     = useState<string[] | null>(null)
  const [error, setError]   = useState<string | null>(null)

  // Rechargé à chaque ouverture : les liens signés expirent.
  const basculer = async () => {
    setError(null)
    if (urls) return setUrls(null)
    try {
      setUrls(await sejourApi.getPhotosCheque(sejourId, paiementId))
    } catch {
      setError('Impossible de charger la photo du chèque.')
    }
  }

  return (
    <div>
      <button type="button" className="btn-secondary" onClick={basculer}>
        {urls ? 'Masquer la photo du chèque' : '📷 Voir la photo du chèque'}
      </button>
      {error && <ErrorBanner message={error} />}
      {urls?.map((url, i) => (
        <a key={url} href={url} target="_blank" rel="noreferrer">
          <img src={url} alt={`Photo du chèque ${i + 1}`} style={{ display: 'block', maxWidth: '100%', marginTop: 8 }} />
        </a>
      ))}
    </div>
  )
}
