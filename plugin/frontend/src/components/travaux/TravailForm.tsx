import { useEffect, useRef, useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { AvertissementDacp } from '../common/AvertissementDacp'
import { ChoixPhotos } from '../common/ChoixPhotos'
import { SelectPiece } from './SelectPiece'
import { FormatPhotoError, reduirePhotos } from '../../utils/photo'
import { messageRefus, pieceApi, sejourApi } from '../../services/api'
import type { PieceCategorie, SaisieTravail, Sejour } from '../../types'

const VIDE: SaisieTravail = { titre: '', pieceId: '', precisionLieu: '', description: '', urgent: false, sejourId: null }

interface Brouillon {
  saisie: SaisieTravail
  /** Version enregistrée au moment de la saisie, pour un signalement existant */
  origine: string
}

function lireBrouillon(cle: string): Brouillon | null {
  try {
    const garde = JSON.parse(localStorage.getItem(cle) ?? 'null')
    // Un brouillon d'un ancien format ne doit pas non plus faire planter l'écran
    if (garde === null || (typeof garde.saisie?.titre === 'string' && typeof garde.saisie.description === 'string')) return garde
  } catch { /* illisible */ }
  localStorage.removeItem(cle)
  return null
}

const signature = (s: Partial<SaisieTravail>) =>
  JSON.stringify([s.titre, s.pieceId, s.precisionLieu, s.description, s.urgent, s.sejourId])

interface TravailFormProps {
  /** Clé du brouillon gardé sur l'appareil tant que la saisie n'est ni enregistrée ni annulée */
  brouillon: string
  initial?: Partial<SaisieTravail>
  libellePiece?: string
  /** Les photos ne sont proposées qu'à la création : ensuite elles se gèrent sur la fiche. */
  onEnregistrer: (saisie: SaisieTravail, photos: Blob[]) => Promise<unknown>
  onAnnuler: () => void
}

export function TravailForm({ brouillon, initial, libellePiece, onEnregistrer, onAnnuler }: TravailFormProps) {
  const cle = `locagest-travail-${brouillon}`
  // Seul un signalement existant (dont la pièce a un libellé) peut avoir changé entre-temps
  const origine = libellePiece ? signature(initial ?? {}) : ''
  const [garde] = useState(() => lireBrouillon(cle))
  const [saisie, setSaisie] = useState<SaisieTravail>(garde?.saisie ?? { ...VIDE, ...initial })
  const perime = garde !== null && garde.origine !== origine
  const [categories, setCategories] = useState<PieceCategorie[]>([])
  const [sejours, setSejours] = useState<Sejour[]>([])
  const [erreur, setErreur] = useState<string | null>(null)
  const [envoi, setEnvoi] = useState(false)
  // Les photos ne font pas partie du brouillon : trop lourdes pour le stockage de l'appareil.
  const [photos, setPhotos] = useState<{ image: Blob; url: string }[]>([])
  const [preparation, setPreparation] = useState(false)
  const apercus = useRef<string[]>([])
  useEffect(() => () => apercus.current.forEach((url) => URL.revokeObjectURL(url)), [])

  useEffect(() => {
    pieceApi.lister().then(setCategories).catch(() => setErreur('Impossible de charger la liste des pièces.'))
    // Le lien avec un séjour est facultatif : son échec ne bloque pas la saisie.
    sejourApi.list(undefined, 0, 100, { sort: 'desc' })
      .then((page) => setSejours(page.content.filter((s) => s.statut !== 'NON_CONFIRME' && s.statut !== 'ANNULE')))
      .catch(() => {})
  }, [])

  const changer = (champs: Partial<SaisieTravail>) => {
    const suivante = { ...saisie, ...champs }
    localStorage.setItem(cle, JSON.stringify({ saisie: suivante, origine: garde?.origine ?? origine }))
    setSaisie(suivante)
  }
  const annuler = () => {
    localStorage.removeItem(cle)
    onAnnuler()
  }
  const complet = saisie.titre.trim() && saisie.pieceId && saisie.description.trim()
  const jour = (d: string) => new Date(d).toLocaleDateString('fr-FR')

  const ajouterPhotos = async (fichiers: File[]) => {
    setErreur(null)
    setPreparation(true)
    try {
      const ajoutees = (await reduirePhotos(fichiers)).map((image) => ({ image, url: URL.createObjectURL(image) }))
      apercus.current.push(...ajoutees.map((p) => p.url))
      setPhotos((deja) => [...deja, ...ajoutees])
    } catch (err) {
      setErreur(err instanceof FormatPhotoError ? err.message : "La photo n'a pas pu être traitée, veuillez réessayer.")
    } finally {
      setPreparation(false)
    }
  }

  const enregistrer = async () => {
    setErreur(null)
    setEnvoi(true)
    try {
      await onEnregistrer(saisie, photos.map((p) => p.image))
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
      {perime && (
        <div role="alert" className={styles.warnBox}>
          Ce signalement a été modifié depuis votre saisie interrompue. Appuyez sur « Annuler » pour repartir de la version actuelle.
        </div>
      )}
      {erreur && <ErrorBanner message={erreur} />}
      <div className={styles.formGroup}>
        <label className={`${styles.formLabel} requis`} htmlFor="travail-titre">Titre</label>
        <input id="travail-titre" required className={styles.formInput} maxLength={200} value={saisie.titre}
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
        <label className={`${styles.formLabel} requis`} htmlFor="travail-description">Description du problème</label>
        <textarea id="travail-description" required className={styles.formInput} rows={4} maxLength={5000}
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
      {!libellePiece && (
        <fieldset className={styles.formGroup} style={{ border: 'none', padding: 0 }}>
          <legend className={styles.formLabel}>Photos</legend>
          {photos.length > 0 && (
            <ul style={{ display: 'flex', flexWrap: 'wrap', gap: 8, listStyle: 'none', padding: 0 }}>
              {photos.map((photo, i) => (
                <li key={photo.url} style={{ position: 'relative' }}>
                  <img src={photo.url} alt={`Photo ${i + 1}`} style={{ width: 96, height: 96, objectFit: 'cover', borderRadius: 8 }} />
                  <button type="button" style={{ position: 'absolute', top: 2, right: 2, width: 28, height: 28 }}
                    onClick={() => setPhotos(photos.filter((p) => p !== photo))}>
                    <span aria-hidden="true">✕</span><span className="sr-only">Retirer la photo {i + 1}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
          <output>{preparation ? 'Préparation des photos…' : photos.length > 0 && `${photos.length} photo(s) à envoyer`}</output>
          <ChoixPhotos envoi={preparation || envoi} onChoisir={(fichiers) => void ajouterPhotos(fichiers)} />
        </fieldset>
      )}
      <button type="button" className="btn-primary" disabled={!complet || envoi || preparation} onClick={enregistrer}>
        {envoi ? 'Enregistrement…' : <><span aria-hidden="true">✓</span> Enregistrer</>}
      </button>
      <button type="button" className={styles.libreBtn} onClick={annuler}>Annuler</button>
    </div>
  )
}
