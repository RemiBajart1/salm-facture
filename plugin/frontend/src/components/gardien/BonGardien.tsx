import { useState } from 'react'
import styles from './Gardien.module.css'
import { reservationApi } from '../../services/api'

/** Accès du gardien au bon de réservation valide d'un séjour confirmé. */
export function BonGardien({ sejourId }: { sejourId: string }) {
  const [lien, setLien]       = useState<{ numero: string; url: string } | null>(null)
  const [message, setMessage] = useState<string | null>(null)

  // Rechargé à chaque clic : un nouveau bon remplace l'ancien et le lien signé expire.
  const chercher = async () => {
    setMessage(null)
    setLien(null)
    try {
      const bon = (await reservationApi.get(sejourId)).bons[0]
      if (bon) setLien({ numero: bon.numero, url: bon.pdfUrl })
      else setMessage("Aucun bon de réservation n'a encore été établi.")
    } catch {
      setMessage('Impossible de charger le bon, veuillez réessayer.')
    }
  }

  return (
    <>
      <button type="button" className={styles.libreBtn} onClick={chercher}>📄 Bon de réservation</button>
      {lien && (
        <a className={styles.libreBtn} href={lien.url} target="_blank" rel="noreferrer">
          ⬇️ Ouvrir le bon {lien.numero}
        </a>
      )}
      {message && <div role="status" className={styles.infoBox}>{message}</div>}
    </>
  )
}
