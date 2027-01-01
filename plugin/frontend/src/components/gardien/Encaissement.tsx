import { useState, useEffect, useRef } from 'react'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { messageRefus, sejourApi } from '../../services/api'
import { reduirePhoto } from '../../utils/photo'
import { formatEuros } from '../../utils/calcul'
import type { Facture, ModePaiement } from '../../types'
import type { GardienStep } from '../../pages/GardienPage'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'

interface EncaissementProps {
  onNavigate: (step: GardienStep) => void
  sejourId?: string
  onReglee?: (facture: Facture) => void
}

/** G5 — Encaissement du paiement */
export function Encaissement({ onNavigate, sejourId, onReglee }: EncaissementProps) {
  const { sejour } = useSejourByIdOrCurrent(sejourId)
  const [solde, setSolde] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  const [mode, setMode] = useState<ModePaiement>('CHEQUE')
  const [numeroCheque, setNumeroCheque] = useState('')
  const [photoFiles, setPhotoFiles] = useState<File[]>([])
  const fileInputRef = useRef<HTMLInputElement>(null)
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)

  useEffect(() => {
    if (!sejour) return
    Promise.all([sejourApi.getFacture(sejour.id), sejourApi.getPaiements(sejour.id)])
      .then(([facture, paiements]) => {
        if (facture.statut !== 'PROFORMA') return
        setSolde(Math.max(0, facture.montantTotal - paiements.reduce((s, p) => s + p.montant, 0)))
      })
      .catch((err) => console.error('Erreur chargement proforma:', err))
      .finally(() => setLoading(false))
  }, [sejour])

  const photoManquante = mode === 'CHEQUE' && photoFiles.length === 0 && solde !== 0

  const handleConfirmer = async () => {
    if (!sejour) return
    const confirme = window.confirm(
      'Transformer la proforma en facture définitive réglée ?\n\nElle ne sera plus modifiable.',
    )
    if (!confirme) return
    setSaving(true)
    setSaveError(null)
    try {
      const facture = await sejourApi.reglerFacture(sejour.id, {
        mode,
        reference: mode === 'CHEQUE' ? numeroCheque : undefined,
        photos: mode === 'CHEQUE' ? await Promise.all(photoFiles.map(reduirePhoto)) : undefined,
      })
      onReglee?.(facture)
      onNavigate('succes')
    } catch (err) {
      console.error('Erreur encaissement:', err)
      setSaveError(messageRefus(err) ?? 'Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingSpinner message="Chargement de la facture..." />
  if (solde === null) return <ErrorBanner message="Aucune facture proforma à encaisser pour ce séjour." />

  return (
    <>
      <div className={styles.scrollArea}>
        {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}

        {/* Montant total */}
        <div className={styles.totalMontant}>
          <div className={styles.totalMontantValue}>
            {formatEuros(solde)}
          </div>
          <div className={styles.totalMontantLabel}>Montant à encaisser</div>
        </div>

        {/* Mode de paiement */}
        <div className={styles.cardTitle} style={{ marginBottom: 4 }}>
          Mode de paiement
        </div>
        <div className={styles.payMode}>
          <button
            type="button"
            className={`${styles.payChip} ${mode === 'CHEQUE' ? styles.payChipSelected : ''}`}
            onClick={() => setMode('CHEQUE')}
            aria-pressed={mode === 'CHEQUE'}
          >
            <div className={styles.payIcon}>📝</div>
            <div className={styles.payLabel}>Chèque</div>
          </button>
          <button
            type="button"
            className={`${styles.payChip} ${mode === 'ESPECES' ? styles.payChipSelected : ''}`}
            onClick={() => setMode('ESPECES')}
            aria-pressed={mode === 'ESPECES'}
          >
            <div className={styles.payIcon}>💶</div>
            <div className={styles.payLabel}>Espèces</div>
          </button>
          <div className={`${styles.payChip} ${styles.payChipDisabled}`} aria-disabled="true">
            <div className={styles.payIcon}>💳</div>
            <div className={styles.payLabel}>Carte — bientôt</div>
          </div>
        </div>

        {/* Détails chèque */}
        {mode === 'CHEQUE' && (
          <div className={styles.card} style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            <div className={styles.cardTitle}>Photo du chèque</div>
            <input
              ref={fileInputRef}
              type="file"
              accept="image/*"
              style={{ display: 'none' }}
              multiple
            onChange={(e) => {
                setPhotoFiles(Array.from(e.target.files ?? []))
              }}
              aria-label="Sélectionner les photos du chèque"
            />
            <button
              type="button"
              className={`${styles.photoArea} ${photoFiles.length > 0 ? styles.photoAreaDone : ''}`}
              onClick={() => fileInputRef.current?.click()}
              aria-label="Prendre une photo du chèque"
            >
              {photoFiles.length > 0 ? (
                <>
                  <div style={{ fontSize: 32 }}>✅</div>
                  {photoFiles.map((f) => (
                    <div key={f.name} style={{ fontSize: 13, color: 'var(--forest)' }}>{f.name}</div>
                  ))}
                </>
              ) : (
                <>
                  <div style={{ fontSize: 32 }}>📷</div>
                  <div style={{ fontSize: 13, color: 'var(--text-muted)' }}>
                    Appuyer pour prendre une ou plusieurs photos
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
          </div>
        )}

        <div className={styles.infoBox}>
          <span>🏦</span>
          <span>Paiement par virement : rien à saisir ici, le trésorier confirmera la réception.</span>
        </div>
      </div>

      <div className={styles.bottomBar}>
        <button
          className="btn-primary"
          onClick={handleConfirmer}
          disabled={saving || photoManquante}
        >
          {saving ? 'Confirmation...' : photoManquante ? 'Ajoutez la photo du chèque' : 'Confirmer l\'encaissement ✓'}
        </button>
      </div>
    </>
  )
}
