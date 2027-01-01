import { useState, useEffect, useRef } from 'react'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { sejourApi } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import type { ModePaiement } from '../../types'
import type { GardienStep } from '../../pages/GardienPage'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'

interface EncaissementProps {
  onNavigate: (step: GardienStep) => void
  sejourId?: string
}

/** G5 — Encaissement du paiement */
export function Encaissement({ onNavigate, sejourId }: EncaissementProps) {
  const { sejour } = useSejourByIdOrCurrent(sejourId)
  const [montantTotal, setMontantTotal] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  const [mode, setMode] = useState<ModePaiement>('CHEQUE')
  const [numeroCheque, setNumeroCheque] = useState('')
  const [banque, setBanque] = useState('')
  const [photoFiles, setPhotoFiles] = useState<File[]>([])
  const fileInputRef = useRef<HTMLInputElement>(null)
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)

  useEffect(() => {
    if (!sejour) return
    sejourApi
      .getFacture(sejour.id)
      .then((f) => setMontantTotal(f.montantTotal))
      .catch((err) => {
        console.error('Erreur chargement facture:', err)
        // Fallback : recalcul depuis les lignes
        sejourApi.getLignes(sejour.id).then((lignes) => {
          setMontantTotal(lignes.reduce((s, l) => s + l.montant, 0))
        }).catch(() => {})
      })
      .finally(() => setLoading(false))
  }, [sejour])

  const handleConfirmer = async () => {
    if (!sejour || montantTotal === null) return
    setSaving(true)
    setSaveError(null)
    try {
      await sejourApi.addPaiement(sejour.id, {
        montant: montantTotal,
        mode,
        numeroCheque: mode === 'CHEQUE' ? numeroCheque : undefined,
        banqueEmettrice: mode === 'CHEQUE' ? banque : undefined,
      })
      // Upload photos chèque si sélectionnées (non bloquant en cas d'échec)
      if (mode === 'CHEQUE' && photoFiles.length > 0) {
        try {
          const paiements = await sejourApi.getPaiements(sejour.id)
          const dernier = paiements[paiements.length - 1]
          if (dernier) {
            await sejourApi.uploadPhotoCheque(sejour.id, dernier.id, photoFiles)
          }
        } catch (photoErr) {
          console.error('Upload photos chèque échoué (non bloquant):', photoErr)
        }
      }
      onNavigate('succes')
    } catch (err) {
      console.error('Erreur encaissement:', err)
      setSaveError('Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingSpinner message="Chargement de la facture..." />

  return (
    <>
      <div className={styles.scrollArea}>
        {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}

        {/* Montant total */}
        <div className={styles.totalMontant}>
          <div className={styles.totalMontantValue}>
            {montantTotal !== null ? formatEuros(montantTotal) : '—'}
          </div>
          <div className={styles.totalMontantLabel}>Montant total dû</div>
        </div>

        {/* Mode de paiement */}
        <fieldset className={styles.payMode}>
          <legend><h2 className={styles.cardTitle}>Mode de paiement</h2></legend>
          <label className={`${styles.payChip} ${mode === 'CHEQUE' ? styles.payChipSelected : ''}`}>
            <input type="radio" className="sr-only" name="mode-paiement" checked={mode === 'CHEQUE'} onChange={() => setMode('CHEQUE')} />
            <span className={styles.payIcon} aria-hidden="true">📝</span>
            <span className={styles.payLabel}>Chèque</span>
          </label>
          <label className={`${styles.payChip} ${mode === 'VIREMENT' ? styles.payChipSelected : ''}`}>
            <input type="radio" className="sr-only" name="mode-paiement" checked={mode === 'VIREMENT'} onChange={() => setMode('VIREMENT')} />
            <span className={styles.payIcon} aria-hidden="true">🏦</span>
            <span className={styles.payLabel}>Virement</span>
          </label>
          <button type="button" className={`${styles.payChip} ${styles.payChipDisabled}`} disabled>
            <span className={styles.payIcon} aria-hidden="true">💳</span>
            <span className={styles.payLabel}>Carte — bientôt</span>
          </button>
        </fieldset>

        {/* Détails chèque */}
        {mode === 'CHEQUE' && (
          <div className={styles.card} style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            <h2 className={styles.cardTitle}>Photo du chèque</h2>
            <input
              ref={fileInputRef}
              type="file"
              accept="image/*"
              capture="environment"
              style={{ display: 'none' }}
              multiple
            onChange={(e) => {
                setPhotoFiles(Array.from(e.target.files ?? []))
              }}
            />
            <button
              type="button"
              className={`${styles.photoArea} ${photoFiles.length > 0 ? styles.photoAreaDone : ''}`}
              onClick={() => fileInputRef.current?.click()}
            >
              {photoFiles.length > 0 ? (
                <>
                  <div style={{ fontSize: 32 }} aria-hidden="true">✅</div>
                  <span className="sr-only">Photos sélectionnées, appuyer pour changer :</span>
                  {photoFiles.map((f) => (
                    <div key={f.name} style={{ fontSize: 13, color: 'var(--forest)' }}>{f.name}</div>
                  ))}
                </>
              ) : (
                <>
                  <div style={{ fontSize: 32 }} aria-hidden="true">📷</div>
                  <div style={{ fontSize: 13, color: 'var(--text-muted)' }}>
                    Appuyer pour prendre une ou plusieurs photos du chèque
                  </div>
                </>
              )}
            </button>
            <div className={styles.formGroup}>
              <label className={styles.formLabel} htmlFor="numero-cheque">
                N° du chèque
              </label>
              <input
                id="numero-cheque"
                className={styles.formInput}
                type="text"
                value={numeroCheque}
                onChange={(e) => setNumeroCheque(e.target.value)}
                placeholder="Ex: 7654321"
              />
            </div>
            <div className={styles.formGroup}>
              <label className={styles.formLabel} htmlFor="banque">
                Banque émettrice
              </label>
              <input
                id="banque"
                className={styles.formInput}
                type="text"
                value={banque}
                onChange={(e) => setBanque(e.target.value)}
                placeholder="Ex: Crédit Agricole"
              />
            </div>
          </div>
        )}

        {mode === 'VIREMENT' && (
          <div className={styles.infoBox}>
            <span aria-hidden="true">🏦</span>
            <span>
              Le locataire doit effectuer un virement. Confirmez la réception avant de valider.
            </span>
          </div>
        )}
      </div>

      <div className={styles.bottomBar}>
        <button
          className="btn-primary"
          onClick={handleConfirmer}
          disabled={saving || montantTotal === null}
        >
          {saving ? 'Confirmation...' : <>Confirmer l'encaissement <span aria-hidden="true">✓</span></>}
        </button>
      </div>
    </>
  )
}
