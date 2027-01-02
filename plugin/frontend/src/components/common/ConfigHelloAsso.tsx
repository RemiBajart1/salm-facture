import { useState, useEffect, type FormEvent } from 'react'
import styles from '../responsable/Desktop.module.css'
import { ErrorBanner } from './ErrorBanner'
import { LoadingSpinner } from './LoadingSpinner'
import { ApiError, helloAssoApi, messageRefus } from '../../services/api'
import type { ConfigHelloAsso as Config } from '../../types'

/** Identifiants du paiement par carte (trésorier et administrateur). */
export function ConfigHelloAsso() {
  const [config, setConfig] = useState<Config | null>(null)
  const [organisation, setOrganisation] = useState('')
  const [clientId, setClientId] = useState('')
  const [secret, setSecret] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)
  /** Saisie que l'erreur désigne, pour la signaler aux lecteurs d'écran. */
  const [champ, setChamp] = useState<'organisation' | 'identifiants' | null>(null)
  const [succes, setSucces] = useState(false)
  const [envoi, setEnvoi] = useState(false)

  const afficher = (c: Config) => {
    setConfig(c)
    setOrganisation(c.organisation)
    setClientId(c.client_id)
    setSecret('')
  }

  useEffect(() => {
    helloAssoApi
      .lire()
      .then(afficher)
      .catch((err) => {
        console.error('Erreur chargement HelloAsso:', err)
        setErreur('Impossible de charger la configuration HelloAsso')
      })
  }, [])

  const enregistrer = async (e: FormEvent) => {
    e.preventDefault()
    setErreur(null)
    setChamp(null)
    setSucces(false)
    if (!/^[A-Za-z0-9_-]{1,100}$/.test(organisation.trim())) {
      setChamp('organisation')
      setErreur("Identifiant de l'association : lettres sans accent, chiffres et tirets uniquement.")
      return
    }
    setEnvoi(true)
    try {
      afficher(await helloAssoApi.enregistrer({ organisation, client_id: clientId, client_secret: secret }))
      setSucces(true)
    } catch (err) {
      console.error('Erreur enregistrement HelloAsso:', err)
      // 400 : identifiants refusés ; 502 : HelloAsso injoignable, la saisie n'est pas en cause.
      if (err instanceof ApiError && err.status === 400) setChamp('identifiants')
      setErreur(messageRefus(err, [400, 502]) ?? 'Enregistrement impossible. Veuillez réessayer.')
    } finally {
      setEnvoi(false)
    }
  }

  if (!config) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement de HelloAsso..." />

  /** Le secret enregistré ne vaut que pour son client_id. */
  const secretRequis = !config.secret_defini || clientId !== config.client_id

  const signaler = (enCause: boolean) =>
    enCause ? { 'aria-invalid': true, 'aria-describedby': 'ha-erreur' } : {}

  return (
    <form className={styles.dcard} style={{ display: 'grid', gap: 8 }} onSubmit={enregistrer}>
      <h2 className={styles.dcardTitle}>Paiement par carte (HelloAsso)</h2>
      {config.bac_a_sable && <p className={styles.infoBox}>Mode test : aucun argent réel n'est encaissé.</p>}
      {erreur && <div id="ha-erreur"><ErrorBanner message={erreur} onDismiss={() => { setErreur(null); setChamp(null) }} /></div>}

      <label htmlFor="ha-organisation">Identifiant de l'association (obligatoire)</label>
      <input id="ha-organisation" className={styles.dformInput} value={organisation} required autoComplete="off"
        {...signaler(champ === 'organisation')}
        onChange={(e) => setOrganisation(e.target.value)} />

      <label htmlFor="ha-client-id">Client ID (obligatoire)</label>
      <input id="ha-client-id" className={styles.dformInput} value={clientId} required autoComplete="off"
        {...signaler(champ === 'identifiants')}
        onChange={(e) => setClientId(e.target.value)} />

      <label htmlFor="ha-secret">
        Client secret {secretRequis ? '(obligatoire)' : '(enregistré : laisser vide pour le conserver)'}
      </label>
      <input id="ha-secret" type="password" className={styles.dformInput} value={secret} required={secretRequis}
        autoComplete="new-password" {...signaler(champ === 'identifiants')} onChange={(e) => setSecret(e.target.value)} />

      <button type="submit" className={styles.btnValider} style={{ justifySelf: 'start' }} disabled={envoi}>Enregistrer HelloAsso</button>
      <output>{succes && <span className={styles.infoBox} style={{ display: 'block' }}>Configuration HelloAsso enregistrée.</span>}</output>
    </form>
  )
}
