import { useEffect, useState } from 'react'
import styles from './Desktop.module.css'
import { sejourApi } from '../../services/api'
import type { StatistiquesSejours } from '../../types'
import { formatEuros } from '../../utils/calcul'

/** Totaux de tous les séjours, indépendants des filtres de la liste */
export function StatistiquesSejoursCartes({ version }: { version: number }) {
  const [stats, setStats] = useState<StatistiquesSejours | null>(null)
  const [erreur, setErreur] = useState(false)

  // `version` change quand un séjour a pu être modifié
  useEffect(() => {
    sejourApi.getStatistiques()
      .then((recues) => {
        setStats(recues)
        setErreur(false)
      })
      .catch((err) => {
        console.error('Erreur chargement totaux:', err)
        setErreur(true)
      })
  }, [version])

  if (erreur) return <output className={styles.infoBox}>Les totaux n'ont pas pu être calculés.</output>
  if (!stats) return null

  const { precedent, courant, suivant } = stats.ca
  const cartes = [
    { libelle: `Séjours ${stats.annee}`, valeur: String(stats.sejours) },
    ...stats.planifies.map((p) => ({ libelle: `Planifiés ${p.annee}`, valeur: String(p.nombre) })),
    { libelle: `CA ${precedent.annee} facturé`, valeur: formatEuros(precedent.facture) },
    { libelle: `CA ${courant.annee} facturé`, valeur: formatEuros(courant.facture) },
    { libelle: `CA ${courant.annee} prévisionnel`, valeur: formatEuros(courant.previsionnel) },
    { libelle: `CA ${suivant.annee} prévisionnel`, valeur: formatEuros(suivant.previsionnel) },
  ]

  return (
    <div className={styles.statRow} style={{ flexWrap: 'wrap' }}>
      {cartes.map((carte) => (
        <div key={carte.libelle} className={styles.statCard}>
          <div className={styles.statVal}>{carte.valeur}</div>
          <div className={styles.statLbl}>{carte.libelle}</div>
        </div>
      ))}
    </div>
  )
}
