import { useState } from 'react'
import styles from './Gardien.module.css'
import { sejourApi } from '../../services/api'

/** Consultation de la facture établie d'un séjour. */
export function FactureGardien({ sejourId, numero }: { sejourId: string; numero: string }) {
  const [url, setUrl]         = useState<string | null>(null)
  const [message, setMessage] = useState<string | null>(null)

  // Rechargé à chaque clic : le lien signé expire.
  const chercher = async () => {
    setMessage(null)
    setUrl(null)
    try {
      const facture = await sejourApi.getFacture(sejourId)
      if (facture.pdfUrl) setUrl(facture.pdfUrl)
      else setMessage("Le PDF de la facture n'est pas disponible.")
    } catch {
      setMessage('Impossible de charger la facture, veuillez réessayer.')
    }
  }

  return (
    <>
      <button type="button" className={styles.libreBtn} onClick={chercher}>🧾 Facture {numero}</button>
      {url && (
        <a className={styles.libreBtn} href={url} target="_blank" rel="noreferrer">
          ⬇️ Ouvrir la facture {numero}
        </a>
      )}
      {message && <div role="status" className={styles.infoBox}>{message}</div>}
    </>
  )
}
