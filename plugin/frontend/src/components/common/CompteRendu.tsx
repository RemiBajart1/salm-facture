import { useCallback, useEffect, useRef, useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { LoadingSpinner } from './LoadingSpinner'
import { ErrorBanner } from './ErrorBanner'
import { Photos } from './Photos'
import { AvertissementDacp } from './AvertissementDacp'
import { SaisieReservee } from './SaisieReservee'
import { TravailForm } from '../travaux/TravailForm'
import { messagePhotos } from '../travaux/statuts'
import { ApiError, compteRenduApi, travailApi } from '../../services/api'
import type { CompteRenduSejour } from '../../types'
import { libelleAvecUnite } from '../../utils/checklist'

function lireBrouillon(cle: string): { texte: string; version: number | null } | null {
  try {
    const garde = JSON.parse(localStorage.getItem(cle) ?? 'null')
    return typeof garde?.texte === 'string' ? garde : null
  } catch {
    localStorage.removeItem(cle)
    return null
  }
}

/** Compte-rendu d'un séjour : saisie (gardien) ou lecture seule. */
export function CompteRendu({ sejourId, lectureSeule = false }: { sejourId: string; lectureSeule?: boolean }) {
  const [data, setData] = useState<CompteRenduSejour | null>(null)
  const [commentaire, setCommentaire] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)
  const [enregistre, setEnregistre] = useState(false)
  const [travail, setTravail] = useState<'non' | 'saisie' | 'ajoute'>('non')
  const [photosPerdues, setPhotosPerdues] = useState(0)
  /** Dernier commentaire et version connus du serveur. */
  const serveur = useRef<{ texte: string; version: number | null }>({ texte: '', version: null })
  /** Version sur laquelle repose le texte affiché : elle ne bouge pas quand un autre gardien écrit. */
  const base = useRef<number | null>(null)
  /** Après un conflit, seul un clic sur « Enregistrer » fait en connaissance de cause peut écrire. */
  const conflit = useRef(false)
  const saisie = useRef('')
  /** Les écritures se suivent : le « blur » et le bouton partent ensemble. */
  const file = useRef(Promise.resolve())
  /** Saisie pas encore enregistrée, gardée sur l'appareil (réseau coupé, session expirée…). */
  const cle = `locagest-cr-${sejourId}`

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

  const signalerConflit = (texteServeur: string) => {
    conflit.current = true
    setErreur(`Un autre gardien a écrit entre-temps : « ${texteServeur} ». Complétez votre texte puis appuyez sur « Enregistrer ».`)
  }

  useEffect(() => {
    charger()
      .then((recu) => {
        serveur.current = { texte: recu.commentaire, version: recu.version }
        base.current = recu.version
        const garde = recu.modifiable && !lectureSeule ? lireBrouillon(cle) : null
        afficher(garde?.texte ?? recu.commentaire)
        if (!garde || garde.texte.trim() === recu.commentaire) return
        if (garde.version === recu.version) {
          setErreur('Un texte non enregistré a été retrouvé : relisez-le puis appuyez sur « Enregistrer ».')
        } else {
          base.current = garde.version
          signalerConflit(recu.commentaire)
        }
      })
      .catch(() => setErreur('Impossible de charger le compte-rendu.'))
  }, [charger, cle, lectureSeule])

  if (!data) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement du compte-rendu..." />

  const modifiable = data.modifiable && !lectureSeule

  const saisir = (texte: string) => {
    localStorage.setItem(cle, JSON.stringify({ texte, version: base.current }))
    afficher(texte)
  }

  const ecrire = async (confirme: boolean) => {
    if (conflit.current && !confirme) return
    const texte = saisie.current.trim()
    if (texte !== serveur.current.texte) {
      setErreur(null)
      try {
        const version = await compteRenduApi.enregistrer(sejourId, texte, serveur.current.version)
        serveur.current = { texte, version }
        base.current = version
        setEnregistre(true)
      } catch (err) {
        if (!(err instanceof ApiError) || err.status !== 409) {
          setErreur('Non enregistré. Votre texte est gardé sur cet appareil, veuillez réessayer.')
          return
        }
        const recu = await charger().catch(() => null)
        if (recu && !recu.modifiable) {
          setErreur(`La période de saisie est terminée, ce texte n'a pas été enregistré : « ${texte} »`)
          return
        }
        if (recu) serveur.current = { texte: recu.commentaire, version: recu.version }
        signalerConflit(serveur.current.texte)
        return
      }
    }
    conflit.current = false
    localStorage.removeItem(cle)
  }

  const enregistrer = (clic: boolean) => {
    // Figé au moment du geste : un clic parti avant que le conflit soit connu ne vaut pas confirmation.
    const confirme = clic && conflit.current
    file.current = file.current.then(() => ecrire(confirme))
  }

  return (
    <div className={styles.scrollArea}>
      {lectureSeule && <div className={styles.infoBox}>Lecture seule.</div>}
      {!lectureSeule && <SaisieReservee sejourId={sejourId} modifiable={data.modifiable} peutPrendre={data.peutPrendre} onPris={charger} />}
      {modifiable && <AvertissementDacp />}
      {erreur && <ErrorBanner message={erreur} />}

      <div className={styles.card}>
        <div className={styles.formGroup}>
          {modifiable
            ? <label className={styles.formLabel} htmlFor="cr-commentaire">Commentaire sur le séjour</label>
            : <h2 className={styles.cardTitle}>Commentaire sur le séjour</h2>}
          {modifiable ? (
            <textarea
              id="cr-commentaire"
              className={styles.formInput}
              rows={6}
              maxLength={5000}
              value={commentaire}
              onChange={(e) => saisir(e.target.value)}
              onBlur={() => enregistrer(false)}
            />
          ) : (
            <p style={{ whiteSpace: 'pre-wrap' }}>{data.commentaire || 'Aucun commentaire.'}</p>
          )}
        </div>
        {modifiable && (
          <button type="button" className={styles.libreBtn} onClick={() => enregistrer(true)}>
            {enregistre ? <><span aria-hidden="true">✓</span> Enregistré</> : 'Enregistrer'}
          </button>
        )}
        <output className="sr-only">{enregistre && 'Commentaire enregistré'}</output>
        {data.auteur && <p style={{ fontSize: 12 }}>Dernière saisie : {data.auteur}</p>}

        <Photos
          photos={data.photos}
          modifiable={modifiable}
          // Relire même en cas d'échec : une partie des photos a pu être enregistrée.
          onAjouter={async (images) => { try { await compteRenduApi.ajouterPhotos(sejourId, images) } finally { await charger() } }}
          onSupprimer={async (id) => { await compteRenduApi.supprimerPhoto(sejourId, id); await charger() }}
        />
      </div>

      {modifiable && (
        <>
          <label style={{ display: 'flex', gap: 12, alignItems: 'center', padding: '8px 0' }}>
            <input type="checkbox" style={{ width: 24, height: 24 }} checked={travail === 'saisie'}
              onChange={(e) => setTravail(e.target.checked ? 'saisie' : 'non')} />
            <span>Ajouter un travail à prévoir</span>
          </label>
          <output>
            {travail === 'ajoute' && (
              <span className={styles.infoBox} style={{ display: 'block' }}>
                <span aria-hidden="true">✓</span> Travail ajouté. {messagePhotos(photosPerdues)}
              </span>
            )}
          </output>
          {travail === 'saisie' && (
            <TravailForm
              brouillon={`cr-${sejourId}`}
              initial={{ description: commentaire.trim(), sejourId }}
              onAnnuler={() => setTravail('non')}
              onEnregistrer={async (saisie, photos, suivi) => {
                setPhotosPerdues((await travailApi.creer(saisie, photos, suivi)).nonEnvoyees)
                setTravail('ajoute')
              }}
            />
          )}
        </>
      )}

      <div className={styles.card}>
        <h2 className={styles.cardTitle}>Nombre total de nuitées</h2>
        <p>{data.nbNuitees ?? 'Pas encore saisi.'}</p>
      </div>

      {data.checklists.map((liste) => (
        <div key={liste.id} className={styles.card}>
          <h2 className={styles.cardTitle}>
            {liste.nom} ({liste.items.filter((i) => i.valeur !== '').length}/{liste.items.length})
          </h2>
          <ul style={{ listStyle: 'none', padding: 0 }}>
            {liste.items.map((item) => (
              <li key={item.id}>
                {item.type === 'CASE' ? (
                  <>
                    <span aria-hidden="true">{item.valeur === '1' ? '✅' : '⬜'}</span>{' '}
                    <span className="sr-only">{item.valeur === '1' ? 'Fait : ' : 'Non fait : '}</span>
                    {item.libelle}
                  </>
                ) : `${libelleAvecUnite(item)} : ${item.valeur || '—'}`}
              </li>
            ))}
          </ul>
        </div>
      ))}
    </div>
  )
}
