import { useState, useEffect } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import styles from './Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { adminApi, messageRefus } from '../../services/api'
import { lireMontant } from '../../utils/saisie'
import type { LigneSejour } from '../../types'
import { formatEuros } from '../../utils/calcul'

/** RL2 — Saisies libres gardien en attente de validation */
export function LignesLibres() {
  const [lignes, setLignes] = useState<LigneSejour[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [montantsValides, setMontantsValides] = useState<Record<string, string>>({})
  const [actionError, setActionError] = useState<string | null>(null)
  /** Saisies dont le montant validé a été refusé */
  const [refus, setRefus] = useState<Record<string, string>>({})
  const [processing, setProcessing] = useState<string | null>(null)

  const chargerLignes = () => {
    setLoading(true)
    adminApi
      .getLignesLibres()
      .then((data) => {
        setLignes(data)
        const initial: Record<string, string> = {}
        data.forEach((l) => { initial[l.id] = l.montant.toFixed(2).replace('.', ',') })
        setMontantsValides(initial)
      })
      .catch((err) => {
        console.error('Erreur chargement lignes libres:', err)
        setError('Impossible de charger les saisies en attente')
      })
      .finally(() => setLoading(false))
  }

  useEffect(() => { chargerLignes() }, [])

  const handlePromouvoir = async (ligne: LigneSejour) => {
    const montant = lireMontant(montantsValides[ligne.id] ?? '')
    if (!ligne.montantVerrouille && montant === null) {
      setRefus((prev) => ({ ...prev, [ligne.id]: 'Indiquez un montant (exemple : 12,50).' }))
      return
    }
    setProcessing(ligne.id)
    setActionError(null)
    try {
      await adminApi.promouvoirLigne(ligne.id, {
        categorieItem: 'CASSE',
        unite: 'UNITE',
        nomCatalogue: ligne.designation,
        montant: ligne.montantVerrouille ? undefined : montant!,
      })
      setLignes((prev) => prev.filter((l) => l.id !== ligne.id))
    } catch (err) {
      console.error('Erreur promotion ligne:', err)
      setActionError(messageRefus(err, [400, 403, 409]) ?? 'Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setProcessing(null)
    }
  }

  if (loading) return <LoadingSpinner message="Chargement des saisies..." />
  if (error) return <ErrorBanner message={error} />

  return (
    <div className={styles.dcard}>
      <h2 className={styles.dcardTitle}>Saisies libres gardien — en attente</h2>

      {actionError && <ErrorBanner message={actionError} onDismiss={() => setActionError(null)} />}

      <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
        {lignes.length === 0 && (
          <div
            style={{
              fontSize: 13,
              color: 'var(--text-muted)',
              textAlign: 'center',
              padding: 16,
            }}
          >
            Aucun élément en attente.
          </div>
        )}

        {lignes.map((ligne) => (
          <div key={ligne.id} className={styles.ligneLibreItem}>
            <div>
              <div
                style={{
                  display: 'flex',
                  alignItems: 'center',
                  gap: 8,
                  marginBottom: 4,
                }}
              >
                <span className={styles.warnBadge}><span aria-hidden="true">⚠</span> À confirmer</span>
                <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                  Ligne libre
                </span>
              </div>
              <div style={{ fontSize: 15, fontWeight: 600 }}>{ligne.designation}</div>
              <div style={{ fontSize: 13, color: 'var(--text-muted)', marginTop: 2 }}>
                Montant proposé par le gardien :{' '}
                <strong>{formatEuros(ligne.montant)}</strong>
              </div>
            </div>

            <div className={styles.ligneLibreActions}>
              <div className={styles.dformGroup}>
                <label className={styles.dformLabel} htmlFor={`montant-${ligne.id}`}>Montant validé{' '}<span className="sr-only">pour {ligne.designation}</span></label>
                <ChampNombre
                  format="montant"
                  id={`montant-${ligne.id}`}
                  className={styles.dformInput}
                  value={montantsValides[ligne.id] ?? ''}
                  onChange={(v) => {
                    setMontantsValides((prev) => ({ ...prev, [ligne.id]: v }))
                    setRefus((prev) => ({ ...prev, [ligne.id]: '' }))
                  }}
                  erreur={refus[ligne.id]}
                  disabled={ligne.montantVerrouille}
                  aria-describedby={ligne.montantVerrouille ? `fige-${ligne.id}` : undefined}
                  style={{ width: 90, padding: '8px 10px' }}
                />
                {ligne.montantVerrouille && (
                  <span id={`fige-${ligne.id}`} style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                    Facture établie : montant figé.
                  </span>
                )}
              </div>
              <button
                type="button"
                className={styles.btnValider}
                onClick={() => handlePromouvoir(ligne)}
                disabled={processing === ligne.id}
              >
                {processing === ligne.id ? '...' : <><span aria-hidden="true">✓</span> Valider</>}
              </button>
              <button
                type="button"
                className={styles.btnRejeter}
                disabled={processing === ligne.id}
              >
                <span aria-hidden="true">✕</span> Rejeter
              </button>
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}
