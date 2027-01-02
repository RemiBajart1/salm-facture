import { useState, useEffect } from 'react'
import styles from '../responsable/Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { tableauBordApi } from '../../services/api'
import type { TableauBord, TypeDocument, StatutFacture } from '../../types'
import { formatDateCourt } from '../../utils/dates'
import { formatEuros } from '../../utils/calcul'
import { StatistiquesSejoursCartes } from './StatistiquesSejoursCartes'
import { GrapheFioul } from './GrapheFioul'

const TYPES: Record<TypeDocument, string> = {
  FACTURE: 'Facture', ACOMPTE: "Facture d'acompte", AVOIR: 'Avoir', COMPLEMENT: 'Complément',
}
const STATUTS: Partial<Record<StatutFacture, string>> = { EMISE: 'Émise', PAYEE: 'Payée' }

const nomDuMois = (mois: string) =>
  new Date(`${mois}-15T12:00:00`).toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })

/** TR4 — Tableau de bord trésorier */
export function Dashboard() {
  const [tableau, setTableau] = useState<TableauBord | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    tableauBordApi
      .get()
      .then(setTableau)
      .catch((err) => {
        console.error('Erreur chargement tableau de bord:', err)
        setError('Impossible de charger le tableau de bord')
      })
  }, [])

  return (
    <>
      <StatistiquesSejoursCartes />
      {error && <ErrorBanner message={error} />}
      {!error && !tableau && <LoadingSpinner message="Chargement du tableau de bord..." />}
      {tableau && (
        <>
          <div className={styles.dcard}>
            <h2 className={styles.dcardTitle}>Dernières factures émises ou payées</h2>
            {tableau.factures.length === 0 ? <p>Aucune facture pour le moment.</p> : (
              <figure className={styles.tableWrap} tabIndex={0}>
                <figcaption className="sr-only">Tableau défilable</figcaption>
                <table className={styles.table}>
                  <caption className="sr-only">Dernières factures, par date de séjour</caption>
                  <thead>
                    <tr>
                      <th scope="col">Séjour du</th>
                      <th scope="col">Numéro</th>
                      <th scope="col">Type</th>
                      <th scope="col">Locataire</th>
                      <th scope="col">Montant</th>
                      <th scope="col">Statut</th>
                    </tr>
                  </thead>
                  <tbody>
                    {tableau.factures.map((f) => (
                      <tr key={f.id}>
                        <td>{formatDateCourt(f.dateSejour)}</td>
                        <td>{f.numero}</td>
                        <td>{TYPES[f.type]}</td>
                        <td>{f.locataire}</td>
                        <td>{formatEuros(f.montant)}</td>
                        <td>{STATUTS[f.statut] ?? f.statut}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </figure>
            )}
          </div>

          <div className={styles.dcard}>
            <h2 className={styles.dcardTitle}>Poubelles vidées par la collecte en {nomDuMois(tableau.poubelles.mois)}</h2>
            <div className={styles.statRow}>
              <div className={styles.statCard}>
                <div className={styles.statVal}>{tableau.poubelles.ordures}</div>
                <div className={styles.statLbl}>Ordures ménagères</div>
              </div>
              <div className={styles.statCard}>
                <div className={styles.statVal}>{tableau.poubelles.recyclable}</div>
                <div className={styles.statLbl}>Recyclable</div>
              </div>
            </div>
          </div>

          <div className={styles.dcard}>
            <h2 className={styles.dcardTitle}>Stock de fioul relevé</h2>
            <GrapheFioul releves={tableau.fioul} />
          </div>
        </>
      )}
    </>
  )
}
