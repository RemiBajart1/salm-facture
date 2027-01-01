import { useState, useEffect, useMemo, useRef } from 'react'
import styles from './Gardien.module.css'
import { NumberInput } from '../common/NumberInput'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'
import { factureVerrouille } from '../../utils/facture'
import type { Sejour, NuitEffectifs, JourneeEffectifs, EffectifCategorie, SejourCategorie } from '../../types'
import { sejourApi, messageRefus } from '../../services/api'
import { calculerHebergement, calculerJournee, estJournee, prixForfaitReference, calculerTaxeSejour, calculerTaxeSejourEnfants, calculerEnergie, formatEuros } from '../../utils/calcul'
import type { GardienStep } from '../../pages/GardienPage'

/** `date` (AAAA-MM-JJ) décalée de `jours`, sans effet de fuseau horaire. */
const ajouterJours = (date: string, jours: number) =>
  new Date(Date.parse(`${date.slice(0, 10)}T00:00:00Z`) + jours * 86_400_000).toISOString().slice(0, 10)

const formatJour = (date: string) =>
  new Date(`${date}T00:00:00Z`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })

const nbDe = (lignes: EffectifCategorie[], id: string) => lignes.find((l) => l.categorieId === id)?.nb ?? 0

const total = (lignes: EffectifCategorie[]) => lignes.reduce((somme, l) => somme + l.nb, 0)

const lignesPour = (categories: SejourCategorie[], nb: (c: SejourCategorie) => number) =>
  categories.map((c) => ({ categorieId: c.id, nb: nb(c) }))

/** Saisie enregistrée, complétée par le prévisionnel pour les nuits non saisies. */
function saisieInitiale(sejour: Sejour): { nuits: NuitEffectifs[]; journees: JourneeEffectifs[] } {
  const nuitees = sejour.categories.filter((c) => !estJournee(c.nom))
  const presences = sejour.categories.filter((c) => estJournee(c.nom))
  const nuits = Array.from({ length: sejour.nbNuits }, (_, i) => {
    const date = ajouterJours(sejour.dateArrivee, i)
    const enregistree = sejour.effectifs?.nuits.find((n) => n.date === date)
    const categories = lignesPour(nuitees, (c) => (enregistree ? nbDe(enregistree.categories, c.id) : c.nbPrevues))
    return {
      date,
      categories,
      nbAdultes: enregistree ? enregistree.nbAdultes : total(categories),
      nbEnfants: enregistree ? enregistree.nbEnfants : 0,
    }
  })
  const journees = presences.length === 0 ? [] : Array.from({ length: sejour.nbNuits + 1 }, (_, i) => {
    const date = ajouterJours(sejour.dateArrivee, i)
    const enregistree = sejour.effectifs?.journees.find((j) => j.date === date)
    // Journée sans nuitée : on part du prévisionnel
    const defaut = (c: SejourCategorie) => (sejour.nbNuits === 0 ? c.nbPrevues : 0)
    return { date, categories: lignesPour(presences, (c) => (enregistree ? nbDe(enregistree.categories, c.id) : defaut(c))) }
  })
  return { nuits, journees }
}

interface SaisiePersonnesProps {
  onNavigate: (step: GardienStep) => void
  sejourId?: string
}

/** G2 — Saisie des effectifs réels par catégorie + calcul temps réel */
export function SaisiePersonnes({ onNavigate, sejourId }: SaisiePersonnesProps) {
  const { sejour, loading, error, refresh } = useSejourByIdOrCurrent(sejourId)
  const [nuits, setNuits] = useState<NuitEffectifs[]>([])
  const [journees, setJournees] = useState<JourneeEffectifs[]>([])
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)
  const [locked, setLocked] = useState(false)
  const initializedForSejourRef = useRef<string | null>(null)

  useEffect(() => {
    if (!sejour || initializedForSejourRef.current === sejour.id) return
    initializedForSejourRef.current = sejour.id
    const saisie = saisieInitiale(sejour)
    setNuits(saisie.nuits)
    setJournees(saisie.journees)
  }, [sejour])

  useEffect(() => {
    if (!sejour) return
    sejourApi.getFacture(sejour.id)
      .then((f) => setLocked(factureVerrouille(f.statut, f.correctionOuverte)))
      .catch(() => setLocked(false))
  }, [sejour])

  const prixReference = useMemo(
    () => (sejour
      ? prixForfaitReference(sejour.categories.filter((c) => !estJournee(c.nom)), sejour.tarifForfaitCategorieId)
      : 0),
    [sejour],
  )

  const calcul = useMemo(
    () => (sejour ? calculerHebergement(sejour.categories, nuits, sejour.minPersonnesTotal, prixReference) : null),
    [sejour, nuits, prixReference],
  )

  const nbAdultes = nuits.reduce((somme, n) => somme + n.nbAdultes, 0)
  const nbEnfants = nuits.reduce((somme, n) => somme + n.nbEnfants, 0)
  const taxeSejour = calculerTaxeSejour(nbAdultes)
  const taxeEnfants = calculerTaxeSejourEnfants(nbEnfants)
  const montantJournees = journees.reduce(
    (somme, j) => somme + (sejour?.categories ?? []).reduce((s, c) => s + nbDe(j.categories, c.id) * c.prixNuit, 0),
    0,
  )
  const incoherente = nuits.some((n) => n.nbAdultes + n.nbEnfants !== total(n.categories))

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
          <span aria-hidden="true">🔒</span>
          <span>
            La facture est établie — la saisie des personnes est verrouillée.
            Voir le récapitulatif pour la corriger.
          </span>
        </div>
        <button className="btn-secondary" onClick={() => onNavigate('recapitulatif')}>
          Voir le récapitulatif
        </button>
      </div>
    )
  }

  /** Un changement d'effectif ou d'enfants recalcule les adultes, qui restent modifiables. */
  const modifierNuit = (date: string, changement: Partial<NuitEffectifs>) => {
    setNuits((prec) => prec.map((n) => {
      if (n.date !== date) return n
      const nuit = { ...n, ...changement }
      if (changement.nbAdultes === undefined) {
        nuit.nbAdultes = Math.max(0, total(nuit.categories) - nuit.nbEnfants)
      }
      return nuit
    }))
  }

  const modifierCategorie = (lignes: EffectifCategorie[], categorieId: string, nb: number) =>
    lignes.map((l) => (l.categorieId === categorieId ? { ...l, nb } : l))

  const recopierNuitPrecedente = (index: number) =>
    setNuits((prec) => prec.map((n, i) => (i === index ? { ...prec[index - 1], date: n.date } : n)))

  const handleSubmit = async () => {
    setSaving(true)
    setSaveError(null)
    try {
      await sejourApi.patchPersonnes(sejour.id, { nuits, journees })
      refresh()
      onNavigate('supplements')
    } catch (err) {
      console.error('Erreur sauvegarde personnes:', err)
      setSaveError(messageRefus(err, [400, 403, 409]) ?? 'Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setSaving(false)
    }
  }

  const nuitees = sejour.categories.filter((c) => !estJournee(c.nom))
  const presences = sejour.categories.filter((c) => estJournee(c.nom))
  const aLaJournee = sejour.nbNuits === 0
  const journee = calculerJournee(sejour.categories, journees, sejour.minPersonnesTotal)

  return (
    <>
      <div className={styles.scrollArea}>
        <div className={styles.tealBox}>
          <span aria-hidden="true">ℹ️</span>
          <span>
            Saisissez les personnes présentes {aLaJournee ? 'ce jour-là' : <strong>pour chaque nuit</strong>}. Le minimum
            facturé est de <strong>{sejour.minPersonnesTotal} personnes</strong>{aLaJournee ? '' : ' par nuit'}.
          </span>
        </div>

        {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}

        {nuits.map((nuit, index) => (
          <fieldset key={nuit.date} className={`${styles.card} ${styles.carteChamps}`}>
            <legend><h2 className={styles.cardTitle}>Nuit du {formatJour(nuit.date)}</h2></legend>
            {index > 0 && (
              <button type="button" className="btn-secondary" onClick={() => recopierNuitPrecedente(index)}>
                Recopier la nuit précédente
              </button>
            )}
            {nuitees.map((cat) => (
              <div key={cat.id} className={styles.formGroup}>
                <div className={styles.formLabel}>
                  {cat.nom} — {formatEuros(cat.prixNuit)} (prévu : {cat.nbPrevues})
                </div>
                <NumberInput
                  value={nbDe(nuit.categories, cat.id)}
                  onChange={(v) => modifierNuit(nuit.date, { categories: modifierCategorie(nuit.categories, cat.id, v) })}
                  max={200}
                  libelle={`Nombre de ${cat.nom}`}
                />
              </div>
            ))}
            <div className={styles.formGroup}>
              <div className={styles.formLabel}>Dont adultes (+18 ans)</div>
              <NumberInput
                value={nuit.nbAdultes}
                onChange={(v) => modifierNuit(nuit.date, { nbAdultes: v })}
                max={200}
                libelle="Nombre d'adultes"
              />
            </div>
            <div className={styles.formGroup}>
              <div className={styles.formLabel}>Dont enfants (-18 ans)</div>
              <NumberInput
                value={nuit.nbEnfants}
                onChange={(v) => modifierNuit(nuit.date, { nbEnfants: v })}
                max={200}
                libelle="Nombre d'enfants"
              />
            </div>
            {nuit.nbAdultes + nuit.nbEnfants !== total(nuit.categories) && (
              <div className={styles.warnBox} role="alert">
                Adultes + enfants doit être égal à {total(nuit.categories)} personnes.
              </div>
            )}
          </fieldset>
        ))}

        {journees.length > 0 && (
          <div className={styles.card}>
            <h2 className={styles.cardTitle}>{aLaJournee ? 'Personnes présentes' : 'Venus à la journée, sans dormir'}</h2>
            {journees.map((journee) => presences.map((cat) => (
              <div key={`${journee.date}-${cat.id}`} className={styles.formGroup}>
                <div className={styles.formLabel}>{formatJour(journee.date)}</div>
                <NumberInput
                  value={nbDe(journee.categories, cat.id)}
                  onChange={(v) => setJournees((prec) => prec.map((j) =>
                    j.date === journee.date ? { ...j, categories: modifierCategorie(j.categories, cat.id, v) } : j))}
                  max={200}
                  libelle={`${cat.nom}, ${formatJour(journee.date)}`}
                />
              </div>
            )))}
          </div>
        )}

        {aLaJournee && (
          <div className={styles.calcCard}>
            <h2 className={styles.cardTitle}>Calcul automatique</h2>
            <div className={`${styles.recapLine} ${journee.forfait ? styles.recapLineForfait : ''}`}>
              <span className={styles.recapLbl}>
                Journée : {journee.total} présents{journee.forfait && ` → forfait ${sejour.minPersonnesTotal}`}
              </span>
              <span className={styles.recapVal} data-testid="montant-journee">{formatEuros(journee.montant)}</span>
            </div>
          </div>
        )}

        {calcul && !aLaJournee && (
          <div className={styles.calcCard}>
            <h2 className={styles.cardTitle}>Calcul automatique</h2>
            {calcul.details.map((d, i) => (
              <div key={d.nuit} className={`${styles.recapLine} ${d.forfait ? styles.recapLineForfait : ''}`}>
                <span className={styles.recapLbl}>
                  Nuit {d.nuit} : {d.totalReel} présents{d.forfait && ` → forfait ${calcul.minPersonnesTotal}`}
                </span>
                <span className={styles.recapVal} data-testid={`montant-nuit-${i + 1}`}>{formatEuros(d.montantFacture)}</span>
              </div>
            ))}
            {montantJournees > 0 && (
              <div className={styles.recapLine}>
                <span className={styles.recapLbl}>Présences à la journée</span>
                <span className={styles.recapVal}>{formatEuros(montantJournees)}</span>
              </div>
            )}
            <div className={styles.recapLine}>
              <span className={styles.recapLbl}>Taxe séjour adultes ({nbAdultes} × 0,88 €)</span>
              <span className={styles.recapVal}>{formatEuros(taxeSejour)}</span>
            </div>
            {nbEnfants > 0 && (
              <div className={styles.recapLine}>
                <span className={styles.recapLbl}>Taxe séjour enfants ({nbEnfants})</span>
                <span className={styles.recapVal}>{formatEuros(taxeEnfants)}</span>
              </div>
            )}
            <div className={styles.recapLine}>
              <span className={styles.recapLbl}>Forfait énergies ({Math.min(sejour.nbNuits, 2)} × 80 €)</span>
              <span className={styles.recapVal}>{formatEuros(energie)}</span>
            </div>
          </div>
        )}
      </div>

      <div className={styles.bottomBar}>
        <button
          className="btn-primary"
          onClick={handleSubmit}
          disabled={saving || incoherente}
        >
          {saving ? 'Enregistrement...' : <>Suivant — Suppléments <span aria-hidden="true">→</span></>}
        </button>
      </div>
    </>
  )
}
