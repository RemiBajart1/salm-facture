import { useEffect, useState } from 'react'
import { Calendrier } from '../common/Calendrier'
import styles from '../common/Calendrier.module.css'
import { classeOccupation, LEGENDE_OCCUPATION } from '../common/occupation'
import { aujourdhui } from '../../utils/dates'
import { decrire, etatJour, symbole, type Occupation } from '../../utils/disponibilites'

/** Calendrier public en consultation : aucune sélection, aucune donnée de locataire. */
export function CalendrierDisponibilites({ apiBase }: { apiBase: string }) {
  const [occupations, setOccupations] = useState<Occupation[] | null>(null)
  const [erreur, setErreur] = useState(false)
  useEffect(() => {
    fetch(`${apiBase.replace(/\/$/, '')}/disponibilites`)
      .then((r) => (r.ok ? (r.json() as Promise<Occupation[]>) : Promise.reject(new Error(String(r.status)))))
      .then(setOccupations)
      .catch(() => setErreur(true))
  }, [apiBase])

  return (
    <section className={styles.module}>
      <h2>Disponibilités de la maison</h2>
      {erreur && <p role="alert">Le calendrier ne peut pas être affiché pour le moment. Réessayez plus tard.</p>}
      {!erreur && !occupations && <output>Chargement du calendrier…</output>}
      {occupations && (
        <Calendrier
          jourCourant={aujourdhui()}
          legende={LEGENDE_OCCUPATION}
          jour={(date) => {
            const etat = etatJour(date, occupations)
            return { classe: classeOccupation(etat), repere: symbole(etat), description: decrire(etat) }
          }}
        />
      )}
    </section>
  )
}
