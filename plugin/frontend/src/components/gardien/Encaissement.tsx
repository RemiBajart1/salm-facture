import { useState, useEffect, useRef } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { messageRefus, sejourApi } from '../../services/api'
import { FormatPhotoError, reduirePhoto } from '../../utils/photo'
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
  const [photos, setPhotos] = useState<{ id: number; file: File }[]>([])
  const [annoncePhotos, setAnnoncePhotos] = useState('')
  const prochainId = useRef(0)
  const appareilRef = useRef<HTMLInputElement>(null)
  const galerieRef = useRef<HTMLInputElement>(null)
  const [saving, setSaving] = useState(false)
  const [chargementKo, setChargementKo] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)

  useEffect(() => {
    if (!sejour) return
    sejourApi.getFacture(sejour.id)
      .then((facture) => {
        if (!facture.correctionOuverte && facture.solde > 0.005) setSolde(facture.solde)
      })
      .catch((err) => {
        console.error('Erreur chargement facture:', err)
        setChargementKo(true)
      })
      .finally(() => setLoading(false))
  }, [sejour])

  const photoManquante = mode === 'CHEQUE' && photos.length === 0

  // Les photos s'ajoutent les unes aux autres : l'appareil photo n'en rend qu'une à la fois.
  const ajouterPhotos = (input: HTMLInputElement) => {
    const ajoutees = Array.from(input.files ?? [], (file) => ({ id: prochainId.current++, file }))
    input.value = ''
    majPhotos([...photos, ...ajoutees])
  }

  const majPhotos = (suivantes: typeof photos) => {
    setPhotos(suivantes)
    setAnnoncePhotos(suivantes.length ? `Photos du chèque : ${suivantes.length}` : 'Aucune photo du chèque')
  }

  const handleConfirmer = async () => {
    if (!sejour) return
    const confirme = window.confirm(
      'Confirmer le règlement ?\n\nLa facture sera marquée payée : seul le trésorier pourra la corriger.',
    )
    if (!confirme) return
    setSaving(true)
    setSaveError(null)
    try {
      const facture = await sejourApi.reglerFacture(sejour.id, {
        mode,
        reference: mode === 'CHEQUE' ? numeroCheque : undefined,
        photos: mode === 'CHEQUE' ? await Promise.all(photos.map((p) => reduirePhoto(p.file))) : undefined,
      })
      onReglee?.(facture)
      onNavigate('succes')
    } catch (err) {
      console.error('Erreur encaissement:', err)
      setSaveError(err instanceof FormatPhotoError ? err.message : messageRefus(err, [400, 403, 409]) ?? 'Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingSpinner message="Chargement de la facture..." />
  if (chargementKo) return <ErrorBanner message="Impossible de charger la facture. Vérifiez la connexion, puis revenez sur cet écran." />
  if (solde === null) return <ErrorBanner message="Aucune facture à encaisser pour ce séjour." />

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
        <fieldset className={styles.payMode}>
          <legend><h2 className={styles.cardTitle}>Mode de paiement</h2></legend>
          <label className={`${styles.payChip} ${mode === 'CHEQUE' ? styles.payChipSelected : ''}`}>
            <input type="radio" className="sr-only" name="mode-paiement" checked={mode === 'CHEQUE'} onChange={() => setMode('CHEQUE')} />
            <span className={styles.payIcon} aria-hidden="true">📝</span>
            <span className={styles.payLabel}>Chèque</span>
          </label>
          <label className={`${styles.payChip} ${mode === 'ESPECES' ? styles.payChipSelected : ''}`}>
            <input type="radio" className="sr-only" name="mode-paiement" checked={mode === 'ESPECES'} onChange={() => setMode('ESPECES')} />
            <span className={styles.payIcon} aria-hidden="true">💶</span>
            <span className={styles.payLabel}>Espèces</span>
          </label>
          <button type="button" className={`${styles.payChip} ${styles.payChipDisabled}`} disabled>
            <span className={styles.payIcon} aria-hidden="true">💳</span>
            <span className={styles.payLabel}>Carte — bientôt</span>
          </button>
        </fieldset>

        {/* Détails chèque */}
        {mode === 'CHEQUE' && (
          <div className={styles.card} style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            <h2 className={styles.cardTitle}>Photo du chèque (obligatoire)</h2>
            {/* `capture` sans `multiple` : sinon le téléphone peut ne pas proposer l'appareil photo. */}
            <input
              ref={appareilRef}
              data-testid="photo-appareil"
              type="file"
              accept="image/*"
              capture="environment"
              hidden
              onChange={(e) => ajouterPhotos(e.target)}
            />
            <input
              ref={galerieRef}
              data-testid="photo-galerie"
              type="file"
              accept="image/*"
              multiple
              hidden
              onChange={(e) => ajouterPhotos(e.target)}
            />
            {photos.length > 0 && (
              <ul style={{ listStyle: 'none', padding: 0, display: 'flex', flexDirection: 'column', gap: 8 }}>
                {photos.map(({ id, file }, i) => (
                  <li key={id} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, color: 'var(--forest)' }}>
                    <span aria-hidden="true">✅</span>
                    <span style={{ flex: 1, overflowWrap: 'anywhere' }}>Photo {i + 1} : {file.name}</span>
                    <button
                      type="button"
                      style={{ minHeight: 32 }}
                      onClick={() => majPhotos(photos.filter((p) => p.id !== id))}
                    >
                      Retirer <span className="sr-only">la photo {i + 1}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
            <output className="sr-only">{annoncePhotos}</output>
            <button type="button" className={styles.photoArea} onClick={() => appareilRef.current?.click()}>
              <span style={{ fontSize: 32 }} aria-hidden="true">📷</span>
              <span style={{ fontSize: 13 }}>Prendre une photo</span>
            </button>
            <button
              type="button"
              className={styles.libreBtn}
              style={{ justifyContent: 'center' }}
              onClick={() => galerieRef.current?.click()}
            >
              <span aria-hidden="true">🖼️</span> Choisir dans la galerie
            </button>
            <div className={styles.formGroup}>
              <label className={styles.formLabel} htmlFor="numero-cheque">
                N° du chèque
              </label>
              <ChampNombre format="entier"
                id="numero-cheque"
                className={styles.formInput}
                value={numeroCheque}
                onChange={setNumeroCheque}
                placeholder="Ex: 7654321"
              />
            </div>
          </div>
        )}

        <div className={styles.infoBox}>
          <span aria-hidden="true">🏦</span>
          <span>Paiement par virement : rien à saisir ici, le trésorier confirmera la réception.</span>
        </div>
      </div>

      <div className={styles.bottomBar}>
        <button
          className="btn-primary"
          onClick={handleConfirmer}
          disabled={saving || photoManquante}
        >
          {saving ? 'Confirmation...' : photoManquante ? 'Ajoutez la photo du chèque' : <>Confirmer l'encaissement <span aria-hidden="true">✓</span></>}
        </button>
      </div>
    </>
  )
}
