import { useEffect, useState } from 'react'
import { adresseComplete } from '../../utils/adresse'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { reservationApi, sejourApi } from '../../services/api'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'
import { formatDuree, formatEuros } from '../../utils/calcul'
import type { LigneSejour, Reservation } from '../../types'

const formatDate = (d: string) =>
  new Date(d).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' })

/** Toutes les données du bon de réservation, en consultation seule. */
export function ReservationGardien({ sejourId }: { sejourId: string }) {
  const { sejour, loading, error } = useSejourByIdOrCurrent(sejourId)
  const [reservation, setReservation] = useState<Reservation | null>(null)
  const [supplements, setSupplements] = useState<LigneSejour[]>([])
  const [erreurBon, setErreurBon]     = useState<string | null>(null)

  useEffect(() => {
    reservationApi.get(sejourId)
      .then(setReservation)
      .catch(() => setErreurBon('Impossible de charger le bon de réservation.'))
    sejourApi.getLignes(sejourId)
      .then((lignes) => setSupplements(lignes.filter((l) => l.typeLigne === 'SUPPLEMENT' || l.typeLigne === 'LIBRE')))
      .catch(() => setErreurBon('Impossible de charger les suppléments.'))
  }, [sejourId])

  if (loading) return <LoadingSpinner message="Chargement de la réservation..." />
  if (error || !sejour) return <ErrorBanner message={error ?? 'Séjour introuvable'} />

  const bon = reservation?.bons[0]
  const horaire = (date: string, heure?: string) => `${formatDate(date)}${heure ? ` à ${heure.slice(0, 5)}` : ''}`

  const informations: [string, string | null | undefined][] = [
    ['Groupe', sejour.nomGroupe],
    ['Nom', sejour.nomLocataire],
    ['Email', sejour.emailLocataire],
    ['Téléphone', sejour.telephoneLocataire],
    ['Adresse', adresseComplete(sejour.adresseLocataire, sejour.codePostalLocataire, sejour.villeLocataire)],
    ['Objet', sejour.objetSejour],
    ['Arrivée', horaire(sejour.dateArrivee, sejour.heureArriveePrevue)],
    ['Départ', horaire(sejour.dateDepart, sejour.heureDepartPrevu)],
    ['Durée', formatDuree(sejour.nbNuits)],
    ['Forfait minimum', `${sejour.minPersonnesTotal} personnes`],
    ['Mode de paiement', sejour.modePaiement && { CHEQUE: 'Chèque', VIREMENT: 'Virement', ESPECES: 'Espèces', CB: 'Carte' }[sejour.modePaiement]],
    ['Particularités', sejour.optionsPresaisies],
    ['Notes internes', sejour.notesInternes],
  ]

  return (
    <div className={styles.scrollArea}>
      {erreurBon && <ErrorBanner message={erreurBon} />}

      <div className={styles.card}>
        <h2 className={styles.cardTitle}>Informations</h2>
        {informations.filter(([, valeur]) => valeur).map(([libelle, valeur]) => (
          <div key={libelle} className={styles.recapLine}>
            <span className={styles.recapLbl}>{libelle}</span>
            <span className={styles.recapVal} style={{ whiteSpace: 'pre-wrap' }}>{valeur}</span>
          </div>
        ))}
      </div>

      <div className={styles.card}>
        <h2 className={styles.cardTitle}>Personnes prévues</h2>
        {sejour.categories.map((c) => (
          <div key={c.id} className={styles.recapLine}>
            <span className={styles.recapLbl}>{c.nom} · {formatEuros(c.prixNuit)}/{sejour.nbNuits === 0 ? 'jour' : 'nuit'}</span>
            <span className={styles.recapVal}>{c.nbPrevues}</span>
          </div>
        ))}
      </div>

      {supplements.length > 0 && (
        <div className={styles.card}>
          <h2 className={styles.cardTitle}>Suppléments</h2>
          {supplements.map((l) => (
            <div key={l.id} className={styles.recapLine}>
              <span className={styles.recapLbl}>{l.quantite} × {l.designation}</span>
              <span className={styles.recapVal}>{formatEuros(l.montant)}</span>
            </div>
          ))}
        </div>
      )}

      {reservation && (
        <div className={styles.card}>
          <h2 className={styles.cardTitle}>Bon de réservation</h2>
          <div className={styles.recapLine}>
            <span className={styles.recapLbl}>Acompte à verser</span>
            <span className={styles.recapVal}>{formatEuros(bon?.montantAcompte ?? reservation.acompte)}</span>
          </div>
          {bon ? (
            <a className={styles.libreBtn} href={bon.pdfUrl} target="_blank" rel="noreferrer">
              <span aria-hidden="true">⬇️</span> Ouvrir le bon {bon.numero} <span className="sr-only">(nouvel onglet)</span>
            </a>
          ) : (
            <output className={styles.infoBox}>Aucun bon de réservation n'a encore été établi.</output>
          )}
        </div>
      )}
    </div>
  )
}
