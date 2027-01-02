import { useState } from 'react'
import { useLocation } from 'react-router'
import { messageRefus, signalementApi } from '../../services/api'
import { ErrorBanner } from './ErrorBanner'
import { useRetourFerme } from '../../hooks/useRetourFerme'
import { Modale } from './Modale'
import styles from './SignalementBug.module.css'

const CHAMPS = [
  { nom: 'etapes', libelle: 'Ce que vous faisiez' },
  { nom: 'constate', libelle: "Ce qui s'est passé" },
  { nom: 'attendu', libelle: 'Ce qui aurait dû se passer' },
] as const

function Formulaire({ onFermer }: { onFermer: () => void }) {
  const { pathname, search } = useLocation()
  const [textes, setTextes] = useState({ etapes: '', constate: '', attendu: '' })
  const [confirmation, setConfirmation] = useState(false)
  const [envoi, setEnvoi] = useState(false)
  const [numero, setNumero] = useState<number | null>(null)
  const [erreur, setErreur] = useState<string | null>(null)

  const envoyer = async (e: React.FormEvent) => {
    e.preventDefault()
    if (envoi) return
    setEnvoi(true)
    setErreur(null)
    try {
      const recu = await signalementApi.creer({ ...textes, page: pathname + search, confirmation })
      setNumero(recu.numero)
    } catch (err) {
      setErreur(messageRefus(err, [400, 429, 502, 503]) ?? "Le signalement n'a pas pu être envoyé, veuillez réessayer.")
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <Modale className={styles.modale!} titreId="signalement-titre" onFermer={onFermer}>
      <div className={styles.panneau}>
        <h2 id="signalement-titre">Signaler un problème</h2>
        {numero !== null ? (
          <output>Merci, votre signalement n° {numero} est envoyé.</output>
        ) : (
          <form onSubmit={envoyer} className={styles.formulaire}>
            <p className={styles.avertissement}>
              <span aria-hidden="true">⚠️</span> N'écrivez <strong>aucune donnée personnelle</strong> (nom, téléphone,
              e-mail, adresse, IBAN) : ce signalement peut être lu publiquement.
            </p>
            {CHAMPS.map(({ nom, libelle }) => (
              <div key={nom}>
                <label htmlFor={`signalement-${nom}`} className="requis">{libelle}</label>
                <textarea
                  id={`signalement-${nom}`}
                  rows={3}
                  maxLength={2000}
                  required
                  value={textes[nom]}
                  onChange={(e) => setTextes({ ...textes, [nom]: e.target.value })}
                />
              </div>
            ))}
            <label className={styles.confirmation}>
              <input type="checkbox" required checked={confirmation} onChange={(e) => setConfirmation(e.target.checked)} />
              <span className="requis">Je confirme n'avoir écrit aucune donnée personnelle</span>
            </label>
            {erreur && <ErrorBanner message={erreur} />}
            <button type="submit" className="btn-primary">{envoi ? 'Envoi…' : 'Envoyer'}</button>
          </form>
        )}
        <button type="button" className="btn-secondary" onClick={onFermer}>Fermer</button>
      </div>
    </Modale>
  )
}

/** Accès au signalement, proposé quand le serveur est réglé pour créer des issues. */
export function SignalementBug() {
  const [ouvert, setOuvert] = useState(false)
  useRetourFerme('signalement', ouvert, () => setOuvert(false))
  if (!window.locagestConfig?.signalement) return null

  return (
    <div className={styles.barre}>
      <button type="button" className={styles.lien} onClick={() => setOuvert(true)}>Signaler un problème</button>
      {ouvert && <Formulaire onFermer={() => setOuvert(false)} />}
    </div>
  )
}
