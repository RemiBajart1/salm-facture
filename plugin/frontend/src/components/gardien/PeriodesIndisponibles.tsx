import { useEffect, useState } from 'react'
import styles from './Gardien.module.css'
import { indisponibiliteApi } from '../../services/api'
import { formatDateCourt } from '../../utils/dates'
import type { PeriodeIndisponible } from '../../types'

/** Périodes fermées à la location, avec leur motif. */
export function PeriodesIndisponibles() {
  const [periodes, setPeriodes] = useState<PeriodeIndisponible[]>([])
  const [erreur, setErreur] = useState(false)

  useEffect(() => {
    indisponibiliteApi.lister().then(setPeriodes).catch(() => setErreur(true))
  }, [])

  if (erreur) return <p role="alert">Impossible de charger les dates indisponibles.</p>
  if (periodes.length === 0) return null

  return (
    <section className={styles.periodes}>
      <h2>Dates indisponibles</h2>
      <ul>
        {periodes.map((p) => (
          <li key={p.id}>
            {p.dateDebut === p.dateFin
              ? formatDateCourt(p.dateDebut)
              : `Du ${formatDateCourt(p.dateDebut)} au ${formatDateCourt(p.dateFin)}`} : {p.motif}
          </li>
        ))}
      </ul>
    </section>
  )
}
