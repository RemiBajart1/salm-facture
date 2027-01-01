import { useEffect, useState } from 'react'
import styles from './Desktop.module.css'
import { sejourApi } from '../../services/api'
import type { Sejour } from '../../types'

interface Props {
  dateArrivee: string
  dateDepart: string
  /** Séjour en cours de modification, à ne pas compter */
  sejourId?: string
}

const jour = (date: string) => new Date(date).toLocaleDateString('fr-FR')

/** Prévient que les dates sont déjà prises, sans empêcher l'enregistrement. */
export function AlerteChevauchement({ dateArrivee, dateDepart, sejourId }: Props) {
  const [pris, setPris] = useState<{ cle: string; sejours: Sejour[] }>({ cle: '', sejours: [] })
  const cle = dateArrivee && dateDepart && dateDepart >= dateArrivee ? `${dateArrivee}/${dateDepart}` : ''

  useEffect(() => {
    if (!cle) return
    let perime = false
    sejourApi.getChevauchements(dateArrivee, dateDepart, sejourId)
      .then((sejours) => { if (!perime) setPris({ cle, sejours }) })
      .catch((err) => console.error('Erreur contrôle des dates:', err))
    return () => { perime = true }
  }, [cle, dateArrivee, dateDepart, sejourId])

  // Une réponse pour d'anciennes dates n'est pas affichée
  if (pris.cle !== cle || pris.sejours.length === 0) return null

  return (
    <div role="alert" className={styles.infoBox} style={{ marginBottom: 10 }}>
      <span aria-hidden="true">⚠️</span> Dates déjà prises :{' '}
      {pris.sejours.map((s) => (
        `${s.nomLocataire} du ${jour(s.dateArrivee)} au ${jour(s.dateDepart)}${s.statut === 'NON_CONFIRME' ? ' (non confirmé)' : ''}`
      )).join(' ; ')}
      . Vous pouvez enregistrer quand même.
    </div>
  )
}
