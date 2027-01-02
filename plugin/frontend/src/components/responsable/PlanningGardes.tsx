import { SansGardien, sansGardien } from '../common/SansGardien'
import { useCallback, useEffect, useRef, useState } from 'react'
import styles from './Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { Pagination } from '../common/Pagination'
import { gardeApi, messageRefus, sejourApi } from '../../services/api'
import { formatDateCourt } from '../../utils/dates'
import { PlanningReservations } from '../common/PlanningReservations'
import { formatCreneau, libelleProposition, libellesManques } from '../../utils/garde'
import type { Gardien, Sejour } from '../../types'

const periode = (s: { dateArrivee: string; dateDepart: string }) =>
  `${formatDateCourt(s.dateArrivee)} – ${formatDateCourt(s.dateDepart)}`

/** RL4 — Planning des gardes : affectations par séjour. */
export function PlanningGardes() {
  const [gardiens, setGardiens] = useState<Gardien[]>([])
  const [sejours, setSejours] = useState<Sejour[]>([])
  const [chargement, setChargement] = useState(true)
  const [erreur, setErreur] = useState<string | null>(null)
  const [message, setMessage] = useState('')
  const [masquerPasses, setMasquerPasses] = useState(true)
  const [page, setPage] = useState(0)
  const [taille, setTaille] = useState(25)
  const [nbPages, setNbPages] = useState(0)
  const [choix, setChoix] = useState<Record<string, string>>({})
  const [version, setVersion] = useState(0)
  const confirmation = useRef<HTMLOutputElement>(null)
  // Le bouton actionné disparaît souvent : le focus va sur la confirmation.
  useEffect(() => { if (message) confirmation.current?.focus() }, [message])

  const charger = useCallback(async () => {
    const [comptes, liste] = await Promise.all([
      gardeApi.gardiens(),
      sejourApi.list(undefined, page, taille, { actif: masquerPasses, sort: masquerPasses ? 'asc' : 'desc' }),
    ])
    setGardiens(comptes)
    setSejours(liste.content.filter((s) => s.statut !== 'ANNULE'))
    setNbPages(liste.totalPages)
  }, [page, taille, masquerPasses])

  useEffect(() => {
    charger()
      .then(() => setErreur(null))
      .catch((err) => {
        console.error('Erreur chargement planning:', err)
        setErreur('Impossible de charger le planning.')
      })
      .finally(() => setChargement(false))
  }, [charger])

  /** Bouton à l'origine d'un refus : le focus y revient à la fermeture du message. */
  const origine = useRef<HTMLElement | null>(null)
  const envoi = useRef(false)
  const agir = async (action: () => Promise<void>, fait: string) => {
    if (envoi.current) return
    envoi.current = true
    origine.current = document.activeElement as HTMLElement | null
    setErreur(null)
    setMessage('')
    try {
      await action()
      await charger()
      setVersion((v) => v + 1)
      setMessage(fait)
    } catch (err) {
      console.error('Erreur planning:', err)
      setErreur(messageRefus(err, [400, 403, 404, 409]) ?? "L'action n'a pas abouti, veuillez réessayer.")
    } finally {
      envoi.current = false
    }
  }

  if (chargement) return <LoadingSpinner message="Chargement du planning..." />

  return (
    <>
      {erreur && <ErrorBanner message={erreur} onDismiss={() => { setErreur(null); origine.current?.focus() }} />}
      <output ref={confirmation} tabIndex={-1} className={message ? styles.infoBox : undefined}>{message}</output>

      <div className={styles.dcard}>
        <div className={styles.dcardTitle}><h2>Locations et disponibilités des gardiens</h2></div>
        <PlanningReservations gardien={false} version={version} />
      </div>

      <div className={styles.dcard}>
        <div className={styles.dcardTitle}><h2>Planning des gardes</h2></div>
        <label style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 12, fontSize: 14 }}>
          <input type="checkbox" checked={masquerPasses} style={{ width: 24, height: 24, accentColor: 'var(--forest)' }}
            onChange={(e) => { setMasquerPasses(e.target.checked); setPage(0) }} />
          Masquer les séjours passés
        </label>
        <figure className={styles.tableWrap} tabIndex={0}>
          <figcaption className="sr-only">Tableau défilable</figcaption>
          <table className={styles.table}>
            <caption className="sr-only">Gardiens par séjour</caption>
            <thead>
              <tr><th scope="col">Dates</th><th scope="col">Groupe</th><th scope="col">Gardiens</th><th scope="col">Ajouter un gardien</th></tr>
            </thead>
            <tbody>
              {sejours.map((s) => {
                const affectes = s.gardiens ?? []
                const libres = gardiens.filter((g) => !affectes.some((a) => a.id === g.id))
                const groupe = s.nomGroupe || s.nomLocataire
                const choisi = libres.find((g) => g.id === choix[s.id])
                return (
                  <tr key={s.id}>
                    <td>{periode(s)}</td>
                    <td>{groupe}{s.statut === 'NON_CONFIRME' && ' (non confirmé)'}</td>
                    <td>
                      {affectes.length === 0 && (sansGardien(s) ? <SansGardien /> : 'Aucun')}
                      {affectes.map((g) => (
                        <div key={g.id} style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 4 }}>
                          <span>{g.nom}{g.arrivee && g.depart && ` (${formatCreneau({ arrivee: g.arrivee, depart: g.depart })})`}</span>
                          <button type="button" className={styles.tblEdit}
                            onClick={() => {
                              if (window.confirm(`Retirer ${g.nom} du séjour ${periode(s)} ?`)) {
                                void agir(() => gardeApi.retirer(s.id, g.id), `${g.nom} retiré du séjour ${periode(s)}.`)
                              }
                            }}>
                            Retirer<span className="sr-only"> {g.nom}, {periode(s)}</span>
                          </button>
                        </div>
                      ))}
                      {libellesManques(s).map((m) => <div key={m}><span aria-hidden="true">⚠ </span>{m}</div>)}
                      {s.propositions?.map((p) => <div key={p.nom}>{libelleProposition(p)}</div>)}
                    </td>
                    <td style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                      {s.statut === 'NON_CONFIRME' ? 'Après confirmation' : <>
                      <label className="sr-only" htmlFor={`gardien-${s.id}`}>Gardien à ajouter, {periode(s)}</label>
                      <select id={`gardien-${s.id}`} className={styles.dformInput} style={{ width: 'auto' }}
                        value={choisi?.id ?? ''} onChange={(e) => setChoix((c) => ({ ...c, [s.id]: e.target.value }))}>
                        <option value="">Choisir…</option>
                        {libres.map((g) => <option key={g.id} value={g.id}>{g.nom}</option>)}
                      </select>
                      <button type="button" className={styles.tblEdit} disabled={!choisi}
                        onClick={() => choisi && agir(() => gardeApi.affecter(s.id, choisi.id), `${choisi.nom} ajouté au séjour ${periode(s)}.`)}>
                        Ajouter<span className="sr-only">, {periode(s)}</span>
                      </button>
                      </>}
                    </td>
                  </tr>
                )
              })}
              {sejours.length === 0 && <tr><td colSpan={4}>Aucun séjour.</td></tr>}
            </tbody>
          </table>
        </figure>
        <Pagination libelle="Séjours par page" taille={taille} onTaille={(t) => { setTaille(t); setPage(0) }}
          page={page} nbPages={nbPages} onPage={setPage} classeListe={styles.dformInput!} classeBouton={styles.tblEdit!} />
      </div>

    </>
  )
}
