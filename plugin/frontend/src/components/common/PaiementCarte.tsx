import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { ChampNombre } from './ChampNombre'
import { ErrorBanner } from './ErrorBanner'
import { messageRefus, paiementCarteApi } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import { lireMontant } from '../../utils/saisie'
import styles from '../gardien/Gardien.module.css'
import resp from '../responsable/Desktop.module.css'
import type { EtatPaiementCarte, LienPaiementCarte, ObjetPaiementCarte } from '../../types'

interface Props {
  sejourId: string
  objet: ObjetPaiementCarte
  /** Acompte : resp. location. Solde : gardien. Les autres ne peuvent que vérifier. */
  peutProposer: boolean
  /** Un paiement vient d'être confirmé par HelloAsso. */
  onPaiement: () => void
}

/** Paiement par carte : lien et QR code à montrer ou envoyer, puis vérification. */
export function PaiementCarte({ sejourId, objet, peutProposer, onPaiement }: Props) {
  const [etat, setEtat] = useState<EtatPaiementCarte | null>(null)
  const [montant, setMontant] = useState('')
  const [lien, setLien] = useState<LienPaiementCarte | null>(null)
  const [message, setMessage] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)
  const [refus, setRefus] = useState('')
  const [enCours, setEnCours] = useState(false)

  const charger = useCallback(async () => {
    const recu = await paiementCarteApi.etat(sejourId)
    const reste = objet === 'ACOMPTE' ? recu.resteAcompte : recu.resteSolde
    setEtat(recu)
    setMontant(reste > 0 ? reste.toFixed(2).replace('.', ',') : '')
    return reste
  }, [sejourId, objet])

  // Sans réponse, le paiement par carte n'est simplement pas proposé.
  useEffect(() => { charger().catch(() => setEtat(null)) }, [charger])

  const executer = async (action: () => Promise<void>) => {
    setErreur(null)
    setMessage('')
    setEnCours(true)
    try {
      await action()
    } catch (err) {
      setErreur(messageRefus(err, [400, 403, 409, 502]) ?? 'Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setEnCours(false)
    }
  }

  if (!etat?.disponible) return null
  const reste = objet === 'ACOMPTE' ? etat.resteAcompte : etat.resteSolde
  // Titre, champs et boutons de l'écran hôte : encaissement du gardien, ou détail d'un séjour.
  const gardien = objet === 'SOLDE'
  const Titre = gardien ? 'h2' : 'h4'
  const libelle = gardien ? styles.formLabel : resp.dformLabel
  const saisie = gardien ? styles.formInput : resp.dformInput
  const bouton = gardien ? 'btn-primary' : resp.tblEdit

  const creer = (e: FormEvent) => {
    e.preventDefault()
    const saisi = lireMontant(montant)
    if (saisi === null || saisi <= 0 || saisi > reste + 0.005) {
      setRefus(`Indiquez un montant entre 0 et ${formatEuros(reste)}.`)
      return
    }
    void executer(async () => {
      setLien(await paiementCarteApi.creer(sejourId, objet, saisi))
      setMessage('QR code affiché.')
    })
  }

  const envoyer = (demande: LienPaiementCarte) => executer(async () => {
    await paiementCarteApi.envoyer(sejourId, objet, demande.montant)
    setMessage('E-mail envoyé au locataire.')
  })

  const verifier = () => executer(async () => {
    const avant = reste
    const nouveaux = await paiementCarteApi.verifier(sejourId)
    // La notification HelloAsso a pu l'enregistrer avant : c'est alors le reste dû qui a baissé.
    const apres = await charger()
    const recu = nouveaux > 0 || apres < avant - 0.005
    if (recu) setLien(null)
    setMessage(recu ? 'Paiement par carte reçu.' : "Aucun nouveau paiement pour l'instant.")
    // Solde : la facture est toujours relue, le paiement ayant pu arriver avant l'ouverture du panneau.
    // Acompte : relire effacerait une saisie manuelle en cours.
    if (recu || objet === 'SOLDE') onPaiement()
  })

  return (
    <section style={{ display: 'flex', flexDirection: 'column', gap: 10, marginTop: 12 }}>
      <Titre className={styles.cardTitle}>Paiement par carte</Titre>
      {erreur && <ErrorBanner message={erreur} />}

      {peutProposer && reste > 0 && (
        <form onSubmit={creer} noValidate style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
          <label className={libelle} htmlFor={`carte-${objet}`}>Montant à payer par carte (€)</label>
          <ChampNombre format="montant" className={saisie} id={`carte-${objet}`} value={montant} erreur={refus} required
            onChange={(v) => { setMontant(v); setRefus(''); setLien(null); setMessage('') }} />
          <button type="submit" className={bouton} disabled={enCours}>Afficher le QR code</button>
        </form>
      )}

      {lien && (
        <>
          <img src={lien.qr} alt={`QR code pour payer ${formatEuros(lien.montant)} par carte`}
            width={220} height={220} style={{ alignSelf: 'center', background: 'white' }} />
          <a href={lien.lien} target="_blank" rel="noreferrer">
            Ouvrir la page de paiement de {formatEuros(lien.montant)}<span className="sr-only"> (nouvel onglet)</span>
          </a>
          <button type="button" className={bouton} disabled={enCours} onClick={() => envoyer(lien)}>
            Envoyer le lien par e-mail
          </button>
        </>
      )}

      <output>{message}</output>
      <button type="button" className={bouton} disabled={enCours} onClick={verifier}>Vérifier le paiement</button>
    </section>
  )
}
