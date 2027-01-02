import { useEffect, useRef, useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from './ErrorBanner'
import { gardeApi, messageRefus } from '../../services/api'

/**
 * Compte-rendu et checklist en lecture seule : explique pourquoi et propose de prendre le séjour.
 * Reste monté une fois la saisie ouverte, pour que la confirmation garde le focus.
 */
export function SaisieReservee({ sejourId, modifiable, peutPrendre, onPris }: {
  sejourId: string
  modifiable: boolean
  peutPrendre?: boolean
  onPris: () => unknown
}) {
  const [erreur, setErreur] = useState<string | null>(null)
  const [pris, setPris] = useState(false)
  const envoi = useRef(false)
  const bouton = useRef<HTMLButtonElement>(null)
  const confirmation = useRef<HTMLOutputElement>(null)
  useEffect(() => { if (pris) confirmation.current?.focus() }, [pris])

  const prendre = async () => {
    if (envoi.current) return
    envoi.current = true
    setErreur(null)
    try {
      await gardeApi.prendre(sejourId)
      setPris(true)
      // La garde est acquise : un échec du rechargement ne doit pas faire croire le contraire.
      await Promise.resolve(onPris()).catch(() => setErreur("L'écran n'a pas pu être actualisé : rouvrez-le."))
    } catch (err) {
      setErreur(messageRefus(err, [403, 409]) ?? "Le séjour n'a pas pu être pris, veuillez réessayer.")
    } finally {
      envoi.current = false
    }
  }

  return (
    <>
      <output ref={confirmation} tabIndex={-1} className={pris ? styles.infoBox : undefined}>
        {pris && (modifiable
          ? 'Vous êtes de garde : vous pouvez remplir ce séjour.'
          : "Vous êtes de garde. La saisie ouvrira à l'arrivée du groupe.")}
      </output>
      {!modifiable && (
        <div className={styles.infoBox}>
          Lecture seule. La saisie est réservée aux gardiens du séjour, de leur arrivée jusqu'à l'arrivée du groupe suivant.
        </div>
      )}
      {erreur && <ErrorBanner message={erreur} onDismiss={() => { setErreur(null); bouton.current?.focus() }} />}
      {peutPrendre && (
        <button ref={bouton} type="button" className="btn-primary" onClick={prendre}>
          <span aria-hidden="true">✋ </span>Prendre ce séjour
        </button>
      )}
    </>
  )
}
