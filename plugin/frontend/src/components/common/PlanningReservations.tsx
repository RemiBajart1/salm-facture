import { useCallback, useEffect, useRef, useState } from 'react'
import { useEtatHistorique } from '../../hooks/useEtatHistorique'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from './ErrorBanner'
import { FormulaireCreneau } from './FormulaireCreneau'
import { messageRefus, reservationGardeApi, sejourApi } from '../../services/api'
import { aujourdhui, formatDateCourt } from '../../utils/dates'
import { formatCreneau, libellesManques, rappelPresence } from '../../utils/garde'
import type { Creneau, ReservationGarde, Sejour } from '../../types'

/** Le prochain week-end : les dates sont proposées, les heures restent à saisir. */
function prochainWeekEnd(): Partial<Creneau> {
  const jour = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  const vendredi = new Date(`${aujourdhui()}T12:00:00`)
  vendredi.setDate(vendredi.getDate() + ((5 - vendredi.getDay() + 7) % 7))
  const dimanche = new Date(vendredi)
  dimanche.setDate(dimanche.getDate() + 2)
  return { arrivee: jour(vendredi), depart: jour(dimanche) }
}

/** Locations à venir et créneaux réservés par les gardiens, par date. */
export function PlanningReservations({ gardien, version, onChange }: {
  gardien: boolean
  /** Change quand les gardes ont été modifiées ailleurs sur l'écran : tout est relu. */
  version?: number
  onChange?: () => void
}) {
  const [reservations, setReservations] = useState<ReservationGarde[]>([])
  const [sejours, setSejours] = useState<Sejour[]>([])
  const [formulaire, setFormulaire] = useEtatHistorique<ReservationGarde | 'nouveau' | null>('reservationGarde', null, { independant: true })
  const [erreur, setErreur] = useState<string | null>(null)
  const [message, setMessage] = useState('')
  const confirmation = useRef<HTMLOutputElement>(null)
  const origine = useRef<HTMLElement | null>(null)
  const ouvreur = useRef<HTMLElement | null>(null)
  const envoi = useRef(false)
  useEffect(() => { if (message) confirmation.current?.focus() }, [message])

  const charger = useCallback(async () => {
    const [creneaux, liste] = await Promise.all([
      reservationGardeApi.list(),
      sejourApi.list(undefined, 0, 100, { actif: true, sort: 'asc' }),
    ])
    setReservations(creneaux)
    setSejours(liste.content.filter((s) => s.statut !== 'ANNULE'))
  }, [])

  useEffect(() => {
    charger().catch((err) => {
      console.error('Erreur chargement réservations:', err)
      setErreur('Impossible de charger les réservations de garde.')
    })
  }, [charger, version])

  const agir = async (action: () => Promise<void>, fait: string) => {
    if (envoi.current) return
    envoi.current = true
    origine.current = document.activeElement as HTMLElement | null
    setErreur(null)
    setMessage('')
    try {
      await action()
      setFormulaire(null)
      await charger()
      onChange?.()
      setMessage(fait)
    } catch (err) {
      console.error('Erreur réservation de garde:', err)
      setErreur(messageRefus(err, [400, 403, 404, 409]) ?? "L'action n'a pas abouti, veuillez réessayer.")
    } finally {
      envoi.current = false
    }
  }

  const ouvrir = (choix: ReservationGarde | 'nouveau') => {
    ouvreur.current = document.activeElement as HTMLElement | null
    setMessage('')
    setFormulaire(choix)
  }
  const fermer = () => {
    setFormulaire(null)
    ouvreur.current?.focus()
  }

  /** Premier rappel parmi les locations que le créneau touche. */
  const rappel = (c: Creneau) => sejours
    .filter((s) => s.statut === 'PLANIFIE'
      && [s.dateArrivee, s.dateDepart].some((d) => c.arrivee.slice(0, 10) <= d && d <= c.depart.slice(0, 10)))
    .map((s) => rappelPresence(c, s))
    .find(Boolean) ?? null

  const entrees = [
    ...sejours.map((s) => ({ date: s.dateArrivee, sejour: s, reservation: null })),
    ...reservations.map((r) => ({ date: r.arrivee.slice(0, 10), sejour: null, reservation: r })),
  ].sort((a, b) => a.date.localeCompare(b.date))

  return (
    <>
      {erreur && <ErrorBanner message={erreur} onDismiss={() => { setErreur(null); origine.current?.focus() }} />}
      <output ref={confirmation} tabIndex={-1} className={message ? styles.infoBox : undefined}>{message}</output>

      {gardien && (
        <button type="button" className={styles.libreBtn} onClick={() => ouvrir('nouveau')}>
          <span aria-hidden="true">➕</span> Réserver une date de garde
        </button>
      )}
      {formulaire && (
        <FormulaireCreneau
          key={formulaire === 'nouveau' ? 'nouveau' : formulaire.id}
          titre={formulaire === 'nouveau' ? 'Mes dates de garde' : 'Modifier mes dates de garde'}
          initial={formulaire === 'nouveau' ? prochainWeekEnd() : formulaire}
          libelleValider="Enregistrer mes dates"
          rappel={rappel}
          onValider={(c) => void agir(
            () => formulaire === 'nouveau' ? reservationGardeApi.creer(c) : reservationGardeApi.modifier(formulaire.id, c),
            `Dates enregistrées : ${formatCreneau(c)}.`)}
          onAnnuler={fermer}
        />
      )}

      {entrees.length === 0 && <p>Aucune location ni réservation à venir.</p>}
      <ul>
        {entrees.map(({ sejour, reservation }) => sejour ? (
          <li key={`s${sejour.id}`}>
            <strong>Location</strong> du {formatDateCourt(sejour.dateArrivee)} au {formatDateCourt(sejour.dateDepart)}
            {sejour.statut === 'NON_CONFIRME' ? ' (non confirmée)' : ''}
            {sejour.gardiens && ` — ${sejour.gardiens.length ? `Garde : ${sejour.gardiens.map((g) => g.nom).join(', ')}` : 'Pas encore de gardien'}`}
            {libellesManques(sejour).map((m) => <div key={m}><span aria-hidden="true">⚠ </span>{m}</div>)}
            {sejour.statut === 'NON_CONFIRME' && !!sejour.propositions?.length && <div>Un gardien s'est déjà proposé</div>}
          </li>
        ) : reservation && (
          <li key={`r${reservation.id}`}>
            <strong>{reservation.nom} disponible</strong> {formatCreneau(reservation)}
            {reservation.modifiable && (
              <div>
                <button type="button" className={styles.libreBtn} onClick={() => ouvrir(reservation)}>
                  Modifier<span className="sr-only"> mes dates {formatCreneau(reservation)}</span>
                </button>
                <button type="button" className={styles.libreBtn} onClick={() => {
                  if (window.confirm(`Annuler votre réservation ${formatCreneau(reservation)} ?`)) {
                    void agir(() => reservationGardeApi.annuler(reservation.id), 'Réservation annulée.')
                  }
                }}>
                  Annuler<span className="sr-only"> ma réservation {formatCreneau(reservation)}</span>
                </button>
              </div>
            )}
          </li>
        ))}
      </ul>
    </>
  )
}
