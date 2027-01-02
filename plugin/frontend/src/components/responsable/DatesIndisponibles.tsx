import { useCallback, useEffect, useRef, useState } from 'react'
import styles from './Desktop.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { indisponibiliteApi, messageRefus } from '../../services/api'
import { aujourdhui, formatDateCourt } from '../../utils/dates'
import type { PeriodeIndisponible } from '../../types'

const VIDE = { dateDebut: '', dateFin: '', motif: '' }

/** Dates où la maison n'est pas à louer. Le motif n'apparaît jamais sur le calendrier public. */
export function DatesIndisponibles() {
  const [periodes, setPeriodes] = useState<PeriodeIndisponible[] | null>(null)
  const [saisie, setSaisie] = useState(VIDE)
  const [modifiee, setModifiee] = useState<number | null>(null)
  const [erreur, setErreur] = useState<string | null>(null)
  const [message, setMessage] = useState('')
  const [motifVide, setMotifVide] = useState(false)
  const [enCours, setEnCours] = useState(false)
  const verrou = useRef(false)
  const titre = useRef<HTMLHeadingElement>(null)

  /** Une seule écriture à la fois : un double clic ne crée pas deux périodes. */
  const ecrire = async (action: () => Promise<void>) => {
    if (verrou.current) return
    verrou.current = true
    setEnCours(true)
    setErreur(null)
    setMessage('')
    try {
      await action()
    } finally {
      verrou.current = false
      setEnCours(false)
    }
  }

  const recharger = useCallback(
    () => indisponibiliteApi.lister().then(setPeriodes).catch(() => setErreur('Impossible de charger les périodes.')),
    [],
  )
  useEffect(() => { void recharger() }, [recharger])

  const vider = () => { setSaisie(VIDE); setModifiee(null); setMotifVide(false) }
  const premierChamp = () => document.getElementById('indispo-dateDebut')?.focus()

  const enregistrer = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!saisie.motif.trim()) {
      setMotifVide(true)
      document.getElementById('indispo-motif')?.focus()
      return
    }
    await ecrire(async () => {
      try {
        const { sejoursConcernes } = await indisponibiliteApi.enregistrer(modifiee, saisie)
        setMessage(sejoursConcernes
          ? `Période enregistrée. Attention : ${sejoursConcernes} séjour(s) déjà réservé(s) sur ces dates, non modifié(s).`
          : 'Période enregistrée.')
        vider()
        await recharger()
      } catch (err) {
        setErreur(messageRefus(err, [400, 404]) ?? 'Enregistrement impossible.')
      }
    })
  }

  const supprimer = async (p: PeriodeIndisponible) => {
    if (!window.confirm(`Rouvrir à la location les dates « ${p.motif} » ?`)) return
    await ecrire(async () => {
      try {
        await indisponibiliteApi.supprimer(p.id)
        if (modifiee === p.id) vider()
        setMessage('Période supprimée.')
        // La ligne et son bouton disparaissent : le focus revient au titre de l'écran
        titre.current?.focus()
        await recharger()
      } catch (err) {
        setErreur(messageRefus(err, [404]) ?? 'Suppression impossible.')
      }
    })
  }

  const champ = (cle: keyof typeof VIDE) => ({
    id: `indispo-${cle}`,
    className: styles.dformInput,
    required: true,
    value: saisie[cle],
    onChange: (e: React.ChangeEvent<HTMLInputElement>) => setSaisie({ ...saisie, [cle]: e.target.value }),
  })
  const libelle = (p: PeriodeIndisponible) => `${formatDateCourt(p.dateDebut)} au ${formatDateCourt(p.dateFin)}`

  return (
    <>
      <section className={styles.dcard}>
        <div className={styles.dcardTitle}><h2 ref={titre} tabIndex={-1}>Dates indisponibles</h2></div>
        <form onSubmit={enregistrer}>
          <div className={styles.formGrid}>
            <div className={styles.dformGroup}>
              <label className={styles.dformLabel} htmlFor="indispo-dateDebut">Du *</label>
              <input type="date" min={modifiee === null ? aujourdhui() : undefined} {...champ('dateDebut')} />
            </div>
            <div className={styles.dformGroup}>
              <label className={styles.dformLabel} htmlFor="indispo-dateFin">Au *</label>
              <input type="date" min={saisie.dateDebut > aujourdhui() ? saisie.dateDebut : aujourdhui()} {...champ('dateFin')} />
            </div>
            <div className={styles.dformGroup}>
              <label className={styles.dformLabel} htmlFor="indispo-motif">Motif * (jamais visible du public)</label>
              <input
                type="text"
                maxLength={200}
                {...champ('motif')}
                aria-invalid={motifVide || undefined}
                aria-describedby={motifVide ? 'indispo-motif-erreur' : undefined}
              />
              {motifVide && <p id="indispo-motif-erreur" role="alert">Saisissez un motif.</p>}
            </div>
          </div>
          <div className={styles.formActions}>
            <button type="submit" className="btn-primary" disabled={enCours}>
              {modifiee === null ? 'Bloquer ces dates' : 'Enregistrer la modification'}
            </button>
            {modifiee !== null && (
              <button type="button" className="btn-secondary" onClick={() => { vider(); premierChamp() }}>Annuler la modification</button>
            )}
          </div>
        </form>
      </section>

      {erreur && <ErrorBanner message={erreur} />}
      <output>{message}</output>

      {!periodes && !erreur && <LoadingSpinner message="Chargement des périodes..." />}
      {periodes && periodes.length === 0 && <p>Aucune période indisponible à venir.</p>}
      {periodes && periodes.length > 0 && (
        <div className={styles.tableWrap}>
        <table className={styles.table}>
          <caption className="sr-only">Périodes indisponibles à venir</caption>
          <thead>
            <tr><th scope="col">Période</th><th scope="col">Motif</th><th scope="col">Actions</th></tr>
          </thead>
          <tbody>
            {periodes.map((p) => (
              <tr key={p.id}>
                <td>{libelle(p)}</td>
                <td>{p.motif}</td>
                <td>
                  <button type="button" className={styles.tblEdit} onClick={() => { setModifiee(p.id); setSaisie(p); setMotifVide(false); premierChamp() }}>
                    Modifier{' '}<span className="sr-only">la période du {libelle(p)}</span>
                  </button>
                  {' '}
                  <button type="button" className={styles.tblDel} disabled={enCours} onClick={() => void supprimer(p)}>
                    Supprimer{' '}<span className="sr-only">la période du {libelle(p)}</span>
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      )}
    </>
  )
}
