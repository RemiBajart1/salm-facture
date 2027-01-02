import { useEffect, useRef, useState } from 'react'
import styles from './Desktop.module.css'
import modal from './SejourDetail.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { PhotosCheque } from '../common/PhotosCheque'
import { acompteApi, messageRefus } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import { aujourdhui, formatDateCourt } from '../../utils/dates'
import { FormatPhotoError, reduirePhoto } from '../../utils/photo'
import type { Acompte, Sejour } from '../../types'

interface Props {
  sejour: Sejour
  estTresorier: boolean
  /** La liste des paiements du séjour a changé. */
  onChange: () => void
}

/** Confirmation de la réception de l'acompte (resp. location et trésorier ; virement : trésorier). */
export function AcompteSection({ sejour, estTresorier, onChange }: Props) {
  const [data, setData]           = useState<Acompte | null>(null)
  const [montant, setMontant]     = useState('')
  const [date, setDate]           = useState(aujourdhui)
  const [mode, setMode]           = useState<'CHEQUE' | 'VIREMENT'>('CHEQUE')
  const [reference, setReference] = useState('')
  const [photos, setPhotos]       = useState<File[]>([])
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
    setPhotos([])
  }

  // Rechargé quand le séjour change : le montant proposé et le verrou en dépendent.
  useEffect(() => {
    acompteApi.get(sejour.id)
      .then(afficher)
      .catch(() => setError("Impossible de charger l'acompte."))
  }, [sejour])

  const executer = async (action: () => Promise<Acompte>, succes: string) => {
    setError(null)
    setMessage(null)
    setEnCours(true)
    try {
      afficher(await action())
      setMessage(succes)
      onChange()
      confirmation.current?.focus()
    } catch (err) {
      setError(err instanceof FormatPhotoError ? err.message : messageRefus(err, [400, 403, 409]) ?? "L'acompte n'a pas pu être enregistré.")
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
      async () => acompteApi.enregistrer(sejour.id, {
        montant: saisi, mode, date, reference,
        photos: mode === 'CHEQUE' ? await Promise.all(photos.map(reduirePhoto)) : [],
      }),
      'Acompte enregistré.',
    )
  }

  const supprimer = () => {
    if (!window.confirm("Supprimer la réception de l'acompte ?")) return
    void executer(() => acompteApi.supprimer(sejour.id), 'Acompte supprimé.')
  }

  const recu = data?.acompte
  // Un virement ne se confirme et ne se corrige que par le trésorier.
  const saisissable = !!data?.modifiable && (estTresorier || recu?.mode !== 'VIREMENT')

  return (
    <div className={modal.section}>
      <h3 className={modal.sectionTitle}>Acompte</h3>
      {error && <ErrorBanner message={error} />}
      <output ref={confirmation} tabIndex={-1}>{message}</output>

      {data && (
        <p>
          {recu
            ? `Reçu le ${formatDateCourt(recu.dateEncaissement)} : ${formatEuros(recu.montant)} par ${recu.mode === 'VIREMENT' ? 'virement' : 'chèque'}${recu.numeroCheque ? ` n° ${recu.numeroCheque}` : ''}.`
            : 'Réception non confirmée.'}
        </p>
      )}
      {recu && !!recu.nbPhotos && <PhotosCheque sejourId={sejour.id} paiementId={recu.id} precision="acompte" />}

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
            <>
              <label className={styles.dformLabel} htmlFor="acompte-photo">Photo du chèque (facultative)</label>
              {/* La clé vide le champ après chaque enregistrement. */}
              <input key={recu?.id ?? 'nouveau'} id="acompte-photo" type="file" accept="image/*" multiple style={{ display: 'block', maxWidth: '100%' }}
                onChange={(e) => setPhotos(Array.from(e.target.files ?? []))} />
            </>
          )}

          <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
            <button type="submit" className={styles.tblEdit} disabled={enCours}>
              {recu ? "Modifier l'acompte" : 'Confirmer la réception'}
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
