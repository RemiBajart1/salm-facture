import { useEffect, useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { AvertissementDacp } from '../common/AvertissementDacp'
import { SelectPiece } from './SelectPiece'
import { messageRefus, pieceApi, sejourApi } from '../../services/api'
import type { PieceCategorie, SaisieTravail, Sejour } from '../../types'

const VIDE: SaisieTravail = { titre: '', pieceId: '', precisionLieu: '', description: '', urgent: false, sejourId: null }

interface TravailFormProps {
  /** Clé du brouillon gardé sur l'appareil tant que la saisie n'est ni enregistrée ni annulée */
  brouillon: string
  initial?: Partial<SaisieTravail>
  libellePiece?: string
  onEnregistrer: (saisie: SaisieTravail) => Promise<unknown>
  onAnnuler: () => void
}

export function TravailForm({ brouillon, initial, libellePiece, onEnregistrer, onAnnuler }: TravailFormProps) {
  const cle = `locagest-travail-${brouillon}`
  const [saisie, setSaisie] = useState<SaisieTravail>(() => {
    const garde = localStorage.getItem(cle)
    return garde ? (JSON.parse(garde) as SaisieTravail) : { ...VIDE, ...initial }
  })
  const [categories, setCategories] = useState<PieceCategorie[]>([])
  const [sejours, setSejours] = useState<Sejour[]>([])
  const [erreur, setErreur] = useState<string | null>(null)
  const [envoi, setEnvoi] = useState(false)

  useEffect(() => {
    pieceApi.lister().then(setCategories).catch(() => setErreur('Impossible de charger la liste des pièces.'))
    // Le lien avec un séjour est facultatif : son échec ne bloque pas la saisie.
    sejourApi.list(undefined, 0, 100, { sort: 'desc' })
      .then((page) => setSejours(page.content.filter((s) => s.statut !== 'NON_CONFIRME' && s.statut !== 'ANNULE')))
      .catch(() => {})
  }, [])

  const changer = (champs: Partial<SaisieTravail>) => {
    const suivante = { ...saisie, ...champs }
    localStorage.setItem(cle, JSON.stringify(suivante))
    setSaisie(suivante)
  }
  const annuler = () => {
    localStorage.removeItem(cle)
    onAnnuler()
  }
  const complet = saisie.titre.trim() && saisie.pieceId && saisie.description.trim()
  const jour = (d: string) => new Date(d).toLocaleDateString('fr-FR')

  const enregistrer = async () => {
    setErreur(null)
    setEnvoi(true)
    try {
      await onEnregistrer(saisie)
      localStorage.removeItem(cle)
    } catch (err) {
      setErreur(messageRefus(err, [400, 409]) ?? 'Non enregistré, veuillez réessayer.')
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <div className={styles.card}>
      <AvertissementDacp />
      {erreur && <ErrorBanner message={erreur} />}
      <div className={styles.formGroup}>
        <label className={styles.formLabel} htmlFor="travail-titre">Titre *</label>
        <input id="travail-titre" className={styles.formInput} maxLength={200} value={saisie.titre}
          onChange={(e) => changer({ titre: e.target.value })} />
      </div>
      <SelectPiece categories={categories} valeur={saisie.pieceId} libelleActuel={libellePiece}
        onChange={(pieceId) => changer({ pieceId })} />
      <div className={styles.formGroup}>
        <label className={styles.formLabel} htmlFor="travail-precision">Précision du lieu</label>
        <input id="travail-precision" className={styles.formInput} maxLength={200} placeholder="Ex : sous la fenêtre"
          value={saisie.precisionLieu} onChange={(e) => changer({ precisionLieu: e.target.value })} />
      </div>
      <div className={styles.formGroup}>
        <label className={styles.formLabel} htmlFor="travail-description">Description du problème *</label>
        <textarea id="travail-description" className={styles.formInput} rows={4} maxLength={5000}
          value={saisie.description} onChange={(e) => changer({ description: e.target.value })} />
      </div>
      <label style={{ display: 'flex', gap: 12, alignItems: 'center', padding: '8px 0' }}>
        <input type="checkbox" style={{ width: 24, height: 24 }} checked={saisie.urgent}
          onChange={(e) => changer({ urgent: e.target.checked })} />
        <span>Urgent (fuite d'eau, panne de chauffage en hiver…)</span>
      </label>
      <div className={styles.formGroup}>
        <label className={styles.formLabel} htmlFor="travail-sejour">Séjour lié</label>
        <select id="travail-sejour" className={styles.formInput} value={saisie.sejourId ?? ''}
          onChange={(e) => changer({ sejourId: e.target.value || null })}>
          <option value="">Aucun</option>
          {saisie.sejourId && !sejours.some((s) => s.id === saisie.sejourId) && (
            <option value={saisie.sejourId}>Séjour n° {saisie.sejourId}</option>
          )}
          {sejours.map((s) => (
            <option key={s.id} value={s.id}>{jour(s.dateArrivee)} → {jour(s.dateDepart)}</option>
          ))}
        </select>
      </div>
      <button type="button" className="btn-primary" disabled={!complet || envoi} onClick={enregistrer}>
        {envoi ? 'Enregistrement…' : '✓ Enregistrer'}
      </button>
      <button type="button" className={styles.libreBtn} onClick={annuler}>Annuler</button>
    </div>
  )
}
