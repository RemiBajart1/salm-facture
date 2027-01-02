import { useEffect, useRef, useState } from 'react'
import styles from './Desktop.module.css'
import modal from './SejourDetail.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { PhotosCheque } from '../common/PhotosCheque'
import { PaiementCarte } from '../common/PaiementCarte'
import { acompteApi, messageRefus } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import { aujourdhui, formatDateCourt } from '../../utils/dates'
import { SelectionPhotos } from '../common/SelectionPhotos'
import { usePhotosEnAttente } from '../../hooks/usePhotosEnAttente'
import type { Acompte, Sejour } from '../../types'

interface Props {
  sejour: Sejour
  estTresorier: boolean
  /** Seul le resp. location propose un paiement de l'acompte par carte. */
  estRespLocation?: boolean
  /** La liste des paiements du séjour a changé. */
  onChange: () => void
}

/** Confirmation de la réception de l'acompte (resp. location et trésorier ; virement : trésorier). */
export function AcompteSection({ sejour, estTresorier, estRespLocation = false, onChange }: Props) {
  const [data, setData]           = useState<Acompte | null>(null)
  const [montant, setMontant]     = useState('')
  const [date, setDate]           = useState(aujourdhui)
  const [mode, setMode]           = useState<'CHEQUE' | 'VIREMENT'>('CHEQUE')
  const [reference, setReference] = useState('')
  const selection                 = usePhotosEnAttente()
  const [envoyerEmail, setEnvoyerEmail] = useState(true)
  const [message, setMessage]     = useState<string | null>(null)
  const [error, setError]         = useState<string | null>(null)
  const [enCours, setEnCours]     = useState(false)
  const confirmation = useRef<HTMLOutputElement>(null)

  const afficher = (recu: Acompte) => {
    const a = recu.acompte
    setData(recu)
    setMontant(a ? String(a.montant) : recu.montantPropose > 0 ? String(recu.montantPropose) : '')
    setDate(a?.dateEncaissement || aujourdhui())
    setMode(a?.mode === 'VIREMENT' ? 'VIREMENT' : 'CHEQUE')
    setReference(a?.numeroCheque ?? '')
    selection.vider()
  }

  // Rechargé quand le séjour change : le montant proposé et le verrou en dépendent.
  useEffect(() => {
    acompteApi.get(sejour.id)
      .then(afficher)
      .catch(() => setError("Impossible de charger l'acompte."))
  }, [sejour])

  const executer = async (action: () => Promise<Acompte>, succes: (recu: Acompte) => string) => {
    setError(null)
    setMessage(null)
    setEnCours(true)
    try {
      const resultat = await action()
      afficher(resultat)
      setMessage(succes(resultat))
      onChange()
      confirmation.current?.focus()
    } catch (err) {
      setError(messageRefus(err, [400, 403, 409]) ?? "L'acompte n'a pas pu être enregistré.")
    } finally {
      setEnCours(false)
    }
  }

  const enregistrer = (e: React.FormEvent) => {
    e.preventDefault()
    const saisi = Number(montant.replace(',', '.'))
    if (!(saisi > 0)) {
      setError("Indiquez un montant d'acompte supérieur à 0.")
      return
    }
    void executer(
      () => acompteApi.enregistrer(sejour.id, {
        montant: saisi, mode, date, reference, envoyerEmail,
        photos: mode === 'CHEQUE' ? selection.images : [],
      }),
      (r) => `Acompte enregistré : facture ${r.facture}.${envoyerEmail && !r.emailEnvoye ? " L'e-mail n'a pas été envoyé." : ''}`,
    )
  }

  const supprimer = () => {
    if (!window.confirm("Supprimer l'acompte ? Un avoir annulera la facture d'acompte.")) return
    void executer(() => acompteApi.supprimer(sejour.id), () => 'Acompte supprimé par un avoir.')
  }

  const recu = data?.acompte
  // Une facture d'acompte émise ne se corrige que par le trésorier.
  const saisissable = !!data?.modifiable && !data.recuCarte && sejour.statut !== 'ANNULE' && (estTresorier || !recu)

  const recharger = () => {
    acompteApi.get(sejour.id).then(afficher).catch(() => setError("Impossible de charger l'acompte."))
    onChange()
  }

  return (
    <div className={modal.section}>
      <h3 className={modal.sectionTitle}>Acompte</h3>
      {error && <ErrorBanner message={error} />}
      <output ref={confirmation} tabIndex={-1}>{message}</output>

      {data && (
        <p>
          {recu
            ? `Reçu le ${formatDateCourt(recu.dateEncaissement)} : ${formatEuros(recu.montant)} par ${recu.mode === 'VIREMENT' ? 'virement' : 'chèque'}${recu.numeroCheque ? ` n° ${recu.numeroCheque}` : ''}. Facture ${data.facture}.`
            : data.recuCarte
              ? `Reçu par carte : ${formatEuros(data.recuCarte)}.${data.facture ? ` Facture ${data.facture}.` : ''}${!data.facture && data.modifiable && sejour.statut !== 'ANNULE' ? " La facture d'acompte sera établie quand la somme demandée sera atteinte." : ''}`
              : 'Réception non confirmée.'}
        </p>
      )}
      {recu && !!recu.nbPhotos && <PhotosCheque sejourId={sejour.id} paiementId={recu.id} precision="acompte" />}
      {/* Sans objet quand l'acompte est saisi à la main ou le séjour facturé. */}
      {data?.modifiable && !recu && sejour.statut !== 'ANNULE' && (
        <PaiementCarte sejourId={sejour.id} objet="ACOMPTE" peutProposer={estRespLocation} onPaiement={recharger} />
      )}

      {saisissable && (
        <form onSubmit={enregistrer}>
          <label className={styles.dformLabel} htmlFor="acompte-montant">Montant reçu (€)</label>
          <input id="acompte-montant" className={styles.dformInput} inputMode="decimal" required
            value={montant} onChange={(e) => setMontant(e.target.value)} />

          <label className={styles.dformLabel} htmlFor="acompte-date">Date de réception</label>
          <input id="acompte-date" className={styles.dformInput} type="date" required max={aujourdhui()}
            value={date} onChange={(e) => setDate(e.target.value)} />

          <label className={styles.dformLabel} htmlFor="acompte-mode">Mode de versement</label>
          <select id="acompte-mode" className={styles.dformInput} value={mode}
            onChange={(e) => setMode(e.target.value as 'CHEQUE' | 'VIREMENT')}>
            <option value="CHEQUE">Chèque</option>
            {estTresorier && <option value="VIREMENT">Virement</option>}
          </select>

          <label className={styles.dformLabel} htmlFor="acompte-reference">
            N° du {mode === 'VIREMENT' ? 'virement' : 'chèque'} (facultatif)
          </label>
          <input id="acompte-reference" className={styles.dformInput} maxLength={100}
            value={reference} onChange={(e) => setReference(e.target.value)} />

          {mode === 'CHEQUE' && (
            <fieldset style={{ border: 'none', padding: 0 }}>
              <legend className={styles.dformLabel}>Photo du chèque (facultative)</legend>
              <SelectionPhotos selection={selection} desactive={enCours} />
            </fieldset>
          )}

          <label style={{ display: 'block' }}>
            <input type="checkbox" checked={envoyerEmail} onChange={(e) => setEnvoyerEmail(e.target.checked)} />
            {' '}Envoyer la facture d'acompte au locataire
          </label>

          <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
            <button type="submit" className={styles.tblEdit} disabled={enCours || selection.preparation}>
              {recu ? 'Annuler et remplacer la facture' : 'Confirmer la réception'}
            </button>
            {recu && (
              <button type="button" className={styles.tblEdit} disabled={enCours} onClick={supprimer}>
                Supprimer l'acompte
              </button>
            )}
          </div>
        </form>
      )}
    </div>
  )
}
