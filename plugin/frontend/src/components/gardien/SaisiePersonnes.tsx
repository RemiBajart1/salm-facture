import { useState, useEffect, useMemo, useCallback, useRef } from 'react'
import styles from './Gardien.module.css'
import { NumberInput } from '../common/NumberInput'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'
import type { Sejour } from '../../types'
import { sejourApi } from '../../services/api'
import { calculerHebergement, prixForfaitReference, calculerTaxeSejour, calculerTaxeSejourEnfants, calculerEnergie, formatEuros } from '../../utils/calcul'
import type { GardienStep } from '../../pages/GardienPage'

/** Les effectifs réels valent 0 tant que rien n'a été enregistré. */
const dejaSaisi = (sejour: Sejour) => (sejour.nbAdultes ?? 0) + (sejour.nbEnfants ?? 0) > 0

interface SaisiePersonnesProps {
  onNavigate: (step: GardienStep) => void
  sejourId?: string
}

/** G2 — Saisie des effectifs réels par catégorie + calcul temps réel */
export function SaisiePersonnes({ onNavigate, sejourId }: SaisiePersonnesProps) {
  const { sejour, loading, error, refresh } = useSejourByIdOrCurrent(sejourId)
  const [effectifs, setEffectifs] = useState<Record<string, number>>({})
  const [nbAdultes, setNbAdultes] = useState(0)
  const [nbEnfants, setNbEnfants] = useState(0)
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)
  const [locked, setLocked] = useState(false)
  const initializedForSejourRef = useRef<string | null>(null)

  useEffect(() => {
    if (!sejour || initializedForSejourRef.current === sejour.id) return
    initializedForSejourRef.current = sejour.id
    if (dejaSaisi(sejour)) {
      setNbAdultes(sejour.nbAdultes ?? 0)
      setNbEnfants(sejour.nbEnfants ?? 0)
      setEffectifs(Object.fromEntries(sejour.categories.map((c) => [c.id, c.nbReelles ?? 0])))
      return
    }
    setNbAdultes(sejour.categories.reduce((sum, c) => sum + c.nbPrevues, 0))
  }, [sejour])

  useEffect(() => {
    if (!sejour) return
    sejourApi.getFacture(sejour.id)
      .then((f) => setLocked(f.statut === 'EMISE' || f.statut === 'PAYEE'))
      .catch(() => setLocked(false))
  }, [sejour])

  // Initialise les effectifs avec les valeurs prévues (si pas encore saisis)
  const getEffectif = useCallback(
    (catId: string, nbPrevues: number) => {
      if (effectifs[catId] !== undefined) return effectifs[catId]
      return nbPrevues
    },
    [effectifs],
  )

  const prixReference = useMemo(
    () => (sejour ? prixForfaitReference(sejour.categories, sejour.tarifForfaitCategorieId) : 0),
    [sejour],
  )

  const calcul = useMemo(() => {
    if (!sejour) return null
    const catsAvecReel = sejour.categories.map((c) => ({
      ...c,
      nbReelles: getEffectif(c.id, c.nbPrevues),
    }))
    return calculerHebergement(catsAvecReel, sejour.nbNuits, sejour.minPersonnesTotal, prixReference)
  }, [sejour, getEffectif, prixReference])

  const taxeSejour = useMemo(() => {
    if (!sejour) return 0
    return calculerTaxeSejour(nbAdultes, sejour.nbNuits)
  }, [nbAdultes, sejour])

  const taxeEnfants = useMemo(() => {
    if (!sejour) return 0
    return calculerTaxeSejourEnfants(nbEnfants, sejour.nbNuits)
  }, [nbEnfants, sejour])

  const energie = useMemo(() => {
    if (!sejour) return 0
    return calculerEnergie(sejour.nbNuits)
  }, [sejour])

  if (loading) return <LoadingSpinner message="Chargement du séjour..." />
  if (error) return <ErrorBanner message={error} />
  if (!sejour) return null

  if (locked) {
    return (
      <div className={styles.scrollArea}>
        <div className={styles.warnBox}>
          <span>🔒</span>
          <span>
            La facture a été émise — la saisie des personnes est verrouillée.
            Pour modifier, invalidez la facture depuis le récapitulatif.
          </span>
        </div>
        <button className="btn-secondary" onClick={() => onNavigate('recapitulatif')}>
          Voir le récapitulatif
        </button>
      </div>
    )
  }

  const handleSubmit = async () => {
    setSaving(true)
    setSaveError(null)
    try {
      const categories = sejour.categories.map((c) => ({
        categorieId: c.id,
        nbReelles: getEffectif(c.id, c.nbPrevues),
      }))
      await sejourApi.patchPersonnes(sejour.id, { categories, nbAdultes, nbEnfants })
      refresh()
      onNavigate('supplements')
    } catch (err) {
      console.error('Erreur sauvegarde personnes:', err)
      setSaveError('Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setSaving(false)
    }
  }

  const catColors = ['var(--forest)', 'var(--teal)', 'var(--blue)', 'var(--warm)']

  return (
    <>
      <div className={styles.scrollArea}>
        <div className={styles.tealBox}>
          <span>ℹ️</span>
          <span>
            Saisissez le nombre réel par catégorie. Le minimum total est de{' '}
            <strong>{sejour.minPersonnesTotal} personnes</strong> facturées.
          </span>
        </div>

        {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}

        {/* Catégories */}
        <div className={styles.categorieBlock}>
          {sejour.categories.map((cat, idx) => (
            <div key={cat.id} className={styles.catEntry}>
              <div
                className={styles.catHeader}
                style={{ background: catColors[idx % catColors.length] }}
              >
                <div>
                  <div className={styles.catHeaderName}>{cat.nom}</div>
                  <div className={styles.catHeaderPrice}>
                    {formatEuros(cat.prixNuit)} / personne / nuit
                  </div>
                </div>
              </div>
              <div className={styles.catBody}>
                <div className={styles.catPrevue}>
                  Prévu par le responsable : <strong>{cat.nbPrevues} personnes</strong>
                </div>
                <div className={styles.formLabel}>Présents réels</div>
                <NumberInput
                  value={getEffectif(cat.id, cat.nbPrevues)}
                  onChange={(v) => setEffectifs((prev) => ({ ...prev, [cat.id]: v }))}
                  min={0}
                  max={200}
                  aria-label={`Nombre de ${cat.nom}`}
                />
              </div>
            </div>
          ))}
        </div>

        {/* Taxe de séjour */}
        <div className={styles.card}>
          <div className={styles.cardTitle}>Taxe de séjour</div>
          <div className={styles.formGroup}>
            <div className={styles.formLabel}>Dont adultes (+18 ans) · toutes catégories</div>
            <NumberInput
              value={nbAdultes}
              onChange={setNbAdultes}
              min={0}
              max={200}
              aria-label="Nombre d'adultes"
            />
          </div>
          <div className={styles.formGroup}>
            <div className={styles.formLabel}>Dont enfants (-18 ans) · toutes catégories</div>
            <NumberInput
              value={nbEnfants}
              onChange={setNbEnfants}
              min={0}
              max={200}
              aria-label="Nombre d'enfants"
            />
          </div>
        </div>

        {/* Calcul automatique */}
        {calcul && (
          <div className={styles.calcCard}>
            <div className={styles.cardTitle}>Calcul automatique</div>

            {sejour.categories.map((cat) => {
              const eff = getEffectif(cat.id, cat.nbPrevues)
              const montant = eff * cat.prixNuit * sejour.nbNuits
              return (
                <div key={cat.id} className={styles.recapLine}>
                  <span className={styles.recapLbl}>
                    {cat.nom} ({eff})
                  </span>
                  <span className={styles.recapVal}>
                    {eff} × {cat.prixNuit} × {sejour.nbNuits} = {formatEuros(montant)}
                  </span>
                </div>
              )
            })}

            {calcul.forfaitApplique && (
              <>
                <div className={`${styles.recapLine} ${styles.recapLineForfait}`}>
                  <span className={styles.recapLbl}>
                    Total présents : {calcul.totalReelParNuit} &lt; min {calcul.minPersonnesTotal}
                  </span>
                </div>
                <div className={`${styles.recapLine} ${styles.recapLineForfait}`}>
                  <span className={styles.recapLbl}>
                    Forfait min. {calcul.minPersonnesTotal} × {formatEuros(prixReference)} × {sejour.nbNuits} nuits
                  </span>
                  <span className={styles.recapVal}>
                    {formatEuros(calcul.montantTotal - sejour.categories.reduce(
                      (s, c) => s + getEffectif(c.id, c.nbPrevues) * c.prixNuit * sejour.nbNuits,
                      0,
                    ))}
                  </span>
                </div>
              </>
            )}

            <div className={styles.recapLine}>
              <span className={styles.recapLbl}>
                Taxe séjour adultes ({nbAdultes} × {sejour.nbNuits} × 0,88 €)
              </span>
              <span className={styles.recapVal}>{formatEuros(taxeSejour)}</span>
            </div>
            {nbEnfants > 0 && (
              <div className={styles.recapLine}>
                <span className={styles.recapLbl}>
                  Taxe séjour enfants ({nbEnfants} × {sejour.nbNuits} nuits)
                </span>
                <span className={styles.recapVal}>{formatEuros(taxeEnfants)}</span>
              </div>
            )}
            <div className={styles.recapLine}>
              <span className={styles.recapLbl}>
                Forfait énergies ({Math.min(sejour.nbNuits, 2)} × 80 €)
              </span>
              <span className={styles.recapVal}>{formatEuros(energie)}</span>
            </div>
          </div>
        )}
      </div>

      <div className={styles.bottomBar}>
        <button
          className="btn-primary"
          onClick={handleSubmit}
          disabled={saving}
        >
          {saving ? 'Enregistrement...' : 'Suivant — Suppléments →'}
        </button>
      </div>
    </>
  )
}
