import { useState, useEffect } from 'react'
import styles from './Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { sejourApi, messageRefus, acompteApi } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import { factureVerrouille } from '../../utils/facture'
import type { Facture, Sejour } from '../../types'

type Facturation = 'SANS_FRAIS' | 'ACOMPTE' | 'BASE'

/** Sans frais proposé par défaut quand l'arrivée est dans plus de deux mois. */
function facturationParDefaut(dateArrivee: string): Facturation {
  const limite = new Date()
  const jour = limite.getDate()
  limite.setMonth(limite.getMonth() + 2)
  if (limite.getDate() !== jour) limite.setDate(0) // 31/12 + 2 mois = fin février, pas début mars
  return dateArrivee > limite.toISOString().slice(0, 10) ? 'SANS_FRAIS' : 'ACOMPTE'
}

interface Props {
  sejour: Sejour
  facture: Facture | null
  /** Total des paiements déjà reçus, à rembourser si l'annulation est sans frais. */
  encaisse?: number
  /** Appelé après tout changement, pour recharger le détail. */
  onChange: () => void
}

/** Annulation d'une réservation confirmée : sans frais, à l'acompte ou à la base forfaitaire. */
export function AnnulerSejour({ sejour, facture, encaisse = 0, onChange }: Props) {
  const [ouvert, setOuvert]             = useState(false)
  const [referme, setReferme]           = useState(false)
  const [facturation, setFacturation]   = useState<Facturation>('ACOMPTE')
  const [avecEnergie, setAvecEnergie]   = useState(false)
  const [envoyerEmail, setEnvoyerEmail] = useState(false)
  const [saving, setSaving]             = useState(false)
  const [error, setError]               = useState<string | null>(null)

  const annule = sejour.statut === 'ANNULE'
  const figee = !facture?.annuleeParAvoir && factureVerrouille(facture?.statut, facture?.correctionOuverte)
  // Rien à proposer si l'avoir d'annulation existe déjà.
  const [avoirEtabli, setAvoirEtabli] = useState(false)
  useEffect(() => {
    if (!annule || facture) return
    acompteApi.historique(sejour.id)
      .then((documents) => setAvoirEtabli(documents.some((d) => d.annulation)))
      .catch(() => {})
  }, [sejour.id, annule, facture])

  const annulerDemande = async () => {
    if (!window.confirm("Annuler la demande ? Si un acompte est facturé, un avoir sera établi.")) return
    setSaving(true)
    setError(null)
    try {
      await sejourApi.annuler(sejour.id, { facturation: 'SANS_FRAIS', avecEnergie: false, envoyerEmail: false })
      onChange()
    } catch (err) {
      setError(messageRefus(err, [400, 403, 409]) ?? "L'annulation n'a pas pu être enregistrée.")
    } finally {
      setSaving(false)
    }
  }

  if (sejour.annuleNonConfirme || (annule && avoirEtabli)) return null
  if (sejour.statut === 'NON_CONFIRME') {
    return (
      <>
        {error && <ErrorBanner message={error} />}
        <button type="button" className={styles.tblEdit} onClick={annulerDemande} disabled={saving}>
          Annuler la demande
        </button>
      </>
    )
  }
  // Facture émise : elle se réouvre avant l'annulation. Payée : un avoir sera établi.
  if (figee && !annule && facture?.statut !== 'PAYEE') return null

  const reouvrir = async () => {
    if (!window.confirm(`Corriger la facture d'annulation ${facture!.numero} ? Elle reste valable jusqu'à l'établissement de la suivante.`)) return
    try {
      await sejourApi.ouvrirCorrection(sejour.id)
      onChange()
    } catch {
      setError("La correction n'a pas pu être ouverte.")
    }
  }

  const confirmer = async () => {
    setSaving(true)
    setError(null)
    try {
      await sejourApi.annuler(sejour.id, { facturation, avecEnergie: facturation === 'BASE' && avecEnergie, envoyerEmail })
      setOuvert(false)
      onChange()
    } catch (err) {
      setError(messageRefus(err, [400, 403, 409]) ?? "L'annulation n'a pas pu être enregistrée.")
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      {error && <ErrorBanner message={error} />}
      {figee && annule ? (
        <button type="button" className={styles.tblEdit} onClick={reouvrir}>
          <span aria-hidden="true">🔓</span> Corriger la facture d'annulation
        </button>
      ) : !ouvert ? (
        <button type="button" className={styles.tblEdit} autoFocus={referme} onClick={() => { setFacturation(annule ? 'ACOMPTE' : facturationParDefaut(sejour.dateArrivee)); setOuvert(true) }}>
          {annule ? "Établir la facture d'annulation" : 'Annuler la réservation'}
        </button>
      ) : (
        <fieldset>
          <legend>Facturation de l'annulation (sans suppléments ni taxe de séjour)</legend>
          <label>
            <input type="radio" name="facturation" autoFocus={facturation === 'SANS_FRAIS'} checked={facturation === 'SANS_FRAIS'} onChange={() => setFacturation('SANS_FRAIS')} />
            {' '}Sans frais
          </label><br />
          {facturation === 'SANS_FRAIS' && encaisse > 0 && (
            <p role="alert">Un avoir sera établi. Paiements reçus : {formatEuros(encaisse)}, que le trésorier remboursera.</p>
          )}
          <label>
            <input type="radio" name="facturation" autoFocus={facturation === 'ACOMPTE'} checked={facturation === 'ACOMPTE'} onChange={() => setFacturation('ACOMPTE')} />
            {' '}Acompte seul
          </label><br />
          {sejour.nbNuits !== 0 && (
            <><label>
              <input type="radio" name="facturation" autoFocus={facturation === 'BASE'} checked={facturation === 'BASE'} onChange={() => setFacturation('BASE')} />
              {' '}Base forfaitaire (annulation tardive)
            </label><br /></>
          )}
          {facturation === 'BASE' && (
            <><label>
              <input type="checkbox" checked={avecEnergie} onChange={(e) => setAvecEnergie(e.target.checked)} />
              {' '}Ajouter l'énergie
            </label><br /></>
          )}
          {(facturation !== 'SANS_FRAIS' || encaisse > 0 || !!facture) && (
            <><label>
              <input type="checkbox" checked={envoyerEmail} onChange={(e) => setEnvoyerEmail(e.target.checked)} />
              {' '}Envoyer le document au locataire
            </label><br /></>
          )}
          <button type="button" className="btn-primary" onClick={confirmer} disabled={saving}>
            {saving ? 'Annulation...' : "Confirmer l'annulation"}
          </button>
          <button type="button" className="btn-secondary" onClick={() => { setReferme(true); setOuvert(false) }}>Fermer</button>
        </fieldset>
      )}
    </>
  )
}
