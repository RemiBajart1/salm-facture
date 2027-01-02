import { useCallback, useEffect, useState } from 'react'
import { useEtatHistorique } from '../../hooks/useEtatHistorique'
import styles from '../gardien/Gardien.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { Photos } from '../common/Photos'
import { AvertissementDacp } from '../common/AvertissementDacp'
import { TravailForm } from './TravailForm'
import { ReponseForm } from './Reponse'
import { STATUTS, lieu } from './statuts'
import { travailApi } from '../../services/api'
import type { TravailDetail } from '../../types'

export function TravailFiche({ travailId, avertissement }: { travailId: string; avertissement?: string }) {
  const [travail, setTravail] = useState<TravailDetail | null>(null)
  const [erreur, setErreur] = useState<string | null>(null)
  const [edition, setEdition] = useEtatHistorique('travailEdition', false, { independant: true })
  const [reponseEditee, setReponseEditee] = useEtatHistorique<string | null>('reponseEditee', null, { independant: true })
  const [message, setMessage] = useState('')
  const [alerte, setAlerte] = useState(avertissement)

  const charger = useCallback(
    () => travailApi.get(travailId).then(setTravail).catch(() => setErreur('Impossible de charger le signalement.')),
    [travailId],
  )
  useEffect(() => { void charger() }, [charger])

  if (!travail) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement..." />

  const dateHeure = (d: string) => new Date(d).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })

  return (
    <>
      {erreur && <ErrorBanner message={erreur} />}
      {alerte && <ErrorBanner message={alerte} />}
      <output>{message}</output>
      {edition ? (
        <TravailForm
          brouillon={travail.id}
          initial={travail}
          libellePiece={lieu(travail.categorie, travail.piece)}
          onAnnuler={() => setEdition(false)}
          onEnregistrer={async (saisie) => { await travailApi.modifier(travail.id, saisie); await charger(); setEdition(false); setMessage('Signalement modifié') }}
        />
      ) : (
        <div className={styles.card}>
          <h2 className={styles.cardTitle}>
            {travail.urgent && <><span aria-hidden="true">🚨</span> <span className="sr-only">Urgent : </span></>}{travail.titre}
          </h2>
          <p><strong>{STATUTS[travail.statut]}</strong></p>
          <p><span aria-hidden="true">📍</span> {lieu(travail.categorie, travail.piece)}{travail.precisionLieu && ` (${travail.precisionLieu})`}</p>
          <p style={{ whiteSpace: 'pre-wrap', margin: '8px 0' }}>{travail.description}</p>
          <p style={{ fontSize: 12 }}>Signalé le {dateHeure(travail.date)}{travail.auteur && ` par ${travail.auteur}`}</p>
          {travail.modifiable && (
            <button type="button" className={styles.libreBtn} onClick={() => { setMessage(''); setEdition(true) }}><span aria-hidden="true">✏️</span> Modifier</button>
          )}
          <Photos
            photos={travail.photos}
            modifiable={travail.modifiable}
            onAjouter={async (images) => { try { await travailApi.ajouterPhotos(travail.id, images); setAlerte('') } finally { await charger() } }}
            onSupprimer={async (id) => { await travailApi.supprimerPhoto(travail.id, id); await charger() }}
          />
        </div>
      )}

      {travail.reponses.map((reponse) => (
        <div key={reponse.id} className={styles.card}>
          <h2 className={styles.cardTitle}>{STATUTS[reponse.statut]}</h2>
          <p style={{ fontSize: 12 }}>{dateHeure(reponse.date)}{reponse.auteur && ` — ${reponse.auteur}`}</p>
          {reponseEditee === reponse.id ? (
            <ReponseForm
              reponse={reponse}
              onAnnuler={() => setReponseEditee(null)}
              onEnregistrer={async (statut, commentaire) => {
                await travailApi.modifierReponse(travail.id, reponse.id, statut, commentaire)
                await charger()
                setReponseEditee(null)
                setMessage('Réponse modifiée')
              }}
            />
          ) : (
            <>
              <p style={{ whiteSpace: 'pre-wrap' }}>{reponse.commentaire}</p>
              <button type="button" className={styles.libreBtn} onClick={() => { setMessage(''); setReponseEditee(reponse.id) }}>
                <span aria-hidden="true">✏️</span> Modifier la réponse<span className="sr-only"> du {dateHeure(reponse.date)}</span>
              </button>
            </>
          )}
        </div>
      ))}

      <div className={styles.card}>
        <h2 className={styles.cardTitle}>Répondre</h2>
        <AvertissementDacp />
        <ReponseForm onEnregistrer={async (statut, commentaire) => {
          await travailApi.repondre(travail.id, statut, commentaire)
          await charger()
        }} />
      </div>
    </>
  )
}
