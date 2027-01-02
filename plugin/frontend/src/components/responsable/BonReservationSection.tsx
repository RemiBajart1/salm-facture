import { libelleProposition } from '../../utils/garde'
import { useEffect, useState } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import { lireMontant } from '../../utils/saisie'
import styles from './Desktop.module.css'
import modal from './SejourDetail.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { reservationApi } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import type { Reservation, Sejour } from '../../types'

interface Props {
  sejour: Sejour
  onConfirme: () => void
}

/** Confirmation de la réservation et bons de réservation d'un séjour. */
export function BonReservationSection({ sejour, onConfirme }: Props) {
  const [data, setData]     = useState<Reservation | null>(null)
  const [montant, setMontant] = useState('')
  const [error, setError]   = useState<string | null>(null)
  const [enCours, setEnCours] = useState(false)

  const [refus, setRefus] = useState('')

  const afficher = (recu: Reservation) => {
    setData(recu)
    setMontant(String(recu.acompte))
    setRefus('')
  }

  // Rechargé quand le séjour est modifié : l'acompte proposé en dépend.
  useEffect(() => {
    reservationApi.get(sejour.id)
      .then(afficher)
      .catch(() => setError('Impossible de charger les bons de réservation.'))
  }, [sejour])

  const executer = async (action: () => Promise<void>, message: string) => {
    setError(null)
    setEnCours(true)
    try {
      await action()
    } catch {
      setError(message)
    } finally {
      setEnCours(false)
    }
  }

  const generer = () => {
    const saisi = lireMontant(montant)
    if (saisi === null) {
      setRefus("Indiquez un montant d'acompte valide.")
      return
    }
    // Montant non modifié : on ne l'impose pas, il suivra les changements du séjour.
    void executer(
      async () => afficher(await reservationApi.generer(sejour.id, saisi === data?.acompte ? undefined : saisi)),
      "Le bon de réservation n'a pas pu être généré.",
    )
  }

  return (
    <div className={modal.section}>
      <h3 className={modal.sectionTitle}>Réservation</h3>
      {error && <ErrorBanner message={error} />}

      {sejour.statut === 'NON_CONFIRME' && (
        <div className={styles.infoBox} style={{ marginBottom: 8 }}>
          Réservation non confirmée : les gardiens ne voient que les dates.{' '}
          {sejour.propositions?.map((g) => <strong key={g.nom} style={{ display: 'block' }}>{libelleProposition(g)}.</strong>)}
          <button type="button" className={styles.btnValider} disabled={enCours}
            onClick={() => executer(async () => { await reservationApi.confirmer(sejour.id); onConfirme() },
              "La réservation n'a pas pu être confirmée.")}>
            Confirmer la réservation
          </button>
        </div>
      )}

      {data && (
        <>
          <label className={styles.dformLabel} htmlFor="acompte">
            Acompte à verser (€) — proposé : {formatEuros(data.acompteDefaut)}
          </label>
          <div style={{ display: 'flex', gap: 8, marginBottom: 8 }}>
            <div style={{ flex: 1 }}>
              <ChampNombre format="montant" id="acompte" className={styles.dformInput}
                value={montant} erreur={refus}
                onChange={(v) => { setMontant(v); setRefus('') }} />
            </div>
            <button type="button" className={styles.tblEdit} disabled={enCours} onClick={generer}>
              Générer un bon
            </button>
          </div>
          {data.bons.map((bon) => (
            <div key={bon.numero} className={modal.factureRow} style={bon.valide ? undefined : { textDecoration: 'line-through' }}>
              <span>{bon.numero} · {new Date(bon.dateGeneration.replace(' ', 'T')).toLocaleString('fr-FR')}</span>
              <span>{bon.valide ? 'Valide' : 'Remplacé'}</span>
              <a href={bon.pdfUrl} target="_blank" rel="noreferrer" className={modal.pdfLink}>Télécharger{' '}<span className="sr-only">le bon {bon.numero} (nouvel onglet)</span></a>
            </div>
          ))}
        </>
      )}
    </div>
  )
}
