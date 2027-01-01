import { useCallback, useEffect, useRef, useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { LoadingSpinner } from './LoadingSpinner'
import { ErrorBanner } from './ErrorBanner'
import { Photos } from './Photos'
import { AvertissementDacp } from './AvertissementDacp'
import { ApiError, compteRenduApi } from '../../services/api'
import type { CompteRenduSejour } from '../../types'

/** Compte-rendu d'un séjour : saisie (gardien) ou lecture seule. */
export function CompteRendu({ sejourId, lectureSeule = false }: { sejourId: string; lectureSeule?: boolean }) {
  const [data, setData] = useState<CompteRenduSejour | null>(null)
  const [commentaire, setCommentaire] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)
  const [enregistre, setEnregistre] = useState(false)
  /** Dernier commentaire et version connus du serveur : on n'écrit que s'il a changé. */
  const serveur = useRef<{ texte: string; version: string | null }>({ texte: '', version: null })
  const saisie = useRef('')
  /** Les écritures se suivent : le « blur » et le bouton partent ensemble. */
  const file = useRef(Promise.resolve())
  /** Saisie pas encore enregistrée, gardée sur l'appareil (réseau coupé, session expirée…). */
  const brouillon = `locagest-cr-${sejourId}`

  const charger = useCallback(async () => {
    const recu = await compteRenduApi.get(sejourId)
    setData(recu)
    return recu
  }, [sejourId])

  const afficher = (texte: string) => {
    saisie.current = texte
    setCommentaire(texte)
    setEnregistre(false)
  }

  useEffect(() => {
    charger()
      .then((recu) => {
        serveur.current = { texte: recu.commentaire, version: recu.modifieLe }
        const garde = recu.modifiable && !lectureSeule ? localStorage.getItem(brouillon) : null
        afficher(garde ?? recu.commentaire)
        if (garde !== null && garde !== recu.commentaire) {
          setErreur('Un texte non enregistré a été retrouvé : relisez-le puis appuyez sur « Enregistrer ».')
        }
      })
      .catch(() => setErreur('Impossible de charger le compte-rendu.'))
  }, [charger, brouillon, lectureSeule])

  if (!data) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement du compte-rendu..." />

  const modifiable = data.modifiable && !lectureSeule

  const ecrire = async () => {
    const texte = saisie.current.trim()
    if (texte === serveur.current.texte) {
      localStorage.removeItem(brouillon)
      return
    }
    setErreur(null)
    try {
      const version = await compteRenduApi.enregistrer(sejourId, texte, serveur.current.version)
      serveur.current = { texte, version }
      localStorage.removeItem(brouillon)
      setEnregistre(true)
    } catch (err) {
      if (err instanceof ApiError && err.status === 409) {
        const recu = await charger().catch(() => null)
        if (recu) serveur.current = { texte: recu.commentaire, version: recu.modifieLe }
        setErreur(`Un autre gardien a écrit entre-temps : « ${recu?.commentaire ?? ''} ». Complétez votre texte puis appuyez sur « Enregistrer ».`)
      } else {
        setErreur('Non enregistré. Votre texte est gardé sur cet appareil, veuillez réessayer.')
      }
    }
  }

  const enregistrer = () => {
    file.current = file.current.then(ecrire)
  }

  return (
    <div className={styles.scrollArea}>
      {!modifiable && <div className={styles.infoBox}>Lecture seule.</div>}
      {modifiable && <AvertissementDacp />}
      {erreur && <ErrorBanner message={erreur} />}

      <div className={styles.card}>
        <div className={styles.formGroup}>
          <label className={styles.formLabel} htmlFor="cr-commentaire">Commentaire sur le séjour</label>
          {modifiable ? (
            <textarea
              id="cr-commentaire"
              className={styles.formInput}
              rows={6}
              maxLength={5000}
              value={commentaire}
              onChange={(e) => { localStorage.setItem(brouillon, e.target.value); afficher(e.target.value) }}
              onBlur={enregistrer}
            />
          ) : (
            <p style={{ whiteSpace: 'pre-wrap' }}>{data.commentaire || 'Aucun commentaire.'}</p>
          )}
        </div>
        {modifiable && (
          <button type="button" className={styles.libreBtn} onClick={enregistrer}>
            {enregistre ? '✓ Enregistré' : 'Enregistrer'}
          </button>
        )}
        {data.auteur && <p style={{ fontSize: 12 }}>Dernière saisie : {data.auteur}</p>}

        <Photos
          photos={data.photos}
          modifiable={modifiable}
          // Relire même en cas d'échec : une partie des photos a pu être enregistrée.
          onAjouter={async (images) => { try { await compteRenduApi.ajouterPhotos(sejourId, images) } finally { await charger() } }}
          onSupprimer={async (id) => { await compteRenduApi.supprimerPhoto(sejourId, id); await charger() }}
        />
      </div>

      <div className={styles.card}>
        <div className={styles.cardTitle}>Nombre total de nuitées</div>
        <p>{data.nbNuitees ?? 'Pas encore saisi.'}</p>
      </div>

      {data.checklists.map((liste) => (
        <div key={liste.id} className={styles.card}>
          <div className={styles.cardTitle}>
            {liste.nom} ({liste.items.filter((i) => i.valeur !== '').length}/{liste.items.length})
          </div>
          {liste.items.map((item) => (
            <p key={item.id}>
              {item.type === 'CASE'
                ? `${item.valeur === '1' ? '✅' : '⬜'} ${item.libelle}`
                : `${item.libelle} : ${item.valeur || '—'}`}
            </p>
          ))}
        </div>
      ))}
    </div>
  )
}
