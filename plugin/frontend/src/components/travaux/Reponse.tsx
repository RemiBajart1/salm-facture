import { useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { STATUTS_REPONSE } from './statuts'
import { messageRefus } from '../../services/api'
import type { ReponseTravail, StatutReponse } from '../../types'

interface ReponseFormProps {
  reponse?: ReponseTravail
  onEnregistrer: (statut: StatutReponse, commentaire: string) => Promise<unknown>
  onAnnuler?: () => void
}

/** Nouvelle réponse, ou modification d'une réponse existante. */
export function ReponseForm({ reponse, onEnregistrer, onAnnuler }: ReponseFormProps) {
  const [statut, setStatut] = useState<StatutReponse | ''>(reponse?.statut ?? '')
  const [commentaire, setCommentaire] = useState(reponse?.commentaire ?? '')
  const [erreur, setErreur] = useState<string | null>(null)
  const [envoi, setEnvoi] = useState(false)
  const [message, setMessage] = useState('')
  const id = reponse?.id ?? 'nouvelle'

  const enregistrer = async () => {
    if (!statut) return
    setErreur(null)
    setMessage('')
    setEnvoi(true)
    try {
      await onEnregistrer(statut, commentaire)
      if (!reponse) { setStatut(''); setCommentaire(''); setMessage('Réponse ajoutée') }
    } catch (err) {
      setErreur(messageRefus(err, [400, 409]) ?? 'Non enregistré, veuillez réessayer.')
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <div className={styles.formGroup}>
      {erreur && <ErrorBanner message={erreur} />}
      <label className={`${styles.formLabel} requis`} htmlFor={`statut-${id}`}>Statut</label>
      <select id={`statut-${id}`} required className={styles.formInput} value={statut}
        onChange={(e) => setStatut(e.target.value as StatutReponse)}>
        <option value="">— Choisir —</option>
        {Object.entries(STATUTS_REPONSE).map(([valeur, libelle]) => <option key={valeur} value={valeur}>{libelle}</option>)}
      </select>
      <label className={styles.formLabel} htmlFor={`commentaire-${id}`}>Commentaire</label>
      <textarea id={`commentaire-${id}`} className={styles.formInput} rows={3} maxLength={5000}
        value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
      <button type="button" className={styles.libreBtn} disabled={!statut || envoi} onClick={enregistrer}>
        {reponse ? 'Enregistrer la modification' : 'Ajouter la réponse'}
      </button>
      {onAnnuler && <button type="button" className={styles.libreBtn} onClick={onAnnuler}>Annuler</button>}
      <output>{message}</output>
    </div>
  )
}
