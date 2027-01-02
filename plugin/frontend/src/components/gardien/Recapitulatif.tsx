import { messageRefus } from '../../services/api'
import { useState, useEffect, useRef } from 'react'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { PhotosCheque } from '../common/PhotosCheque'
import { sejourApi } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import { factureVerrouille } from '../../utils/facture'
import { useAuth } from '../../contexts/AuthContext'
import { HistoriqueFactures } from '../common/HistoriqueFactures'
import type { LigneSejour, Facture, MotifCorrection, Paiement } from '../../types'
import type { GardienStep } from '../../pages/GardienPage'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'

interface RecapitulatifProps {
  onNavigate: (step: GardienStep) => void
  onFactureGenerated?: (facture: Facture) => void
  sejourId?: string
}

/** G4 — Récapitulatif de la facture avant envoi */
export function Recapitulatif({ onNavigate, onFactureGenerated, sejourId }: RecapitulatifProps) {
  const { sejour } = useSejourByIdOrCurrent(sejourId)
  const [lignes, setLignes] = useState<LigneSejour[]>([])
  const [paiements, setPaiements] = useState<Paiement[]>([])
  const [facture, setFacture] = useState<Facture | null>(null)
  // null tant que rien n'a été établi ; sinon : l'envoi par e-mail était-il demandé ?
  const [etablissement, setEtablissement] = useState<{ envoi: boolean } | null>(null)
  const confirmation = useRef<HTMLOutputElement>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [sending, setSending] = useState(false)
  const [sendError, setSendError] = useState<string | null>(null)
  const [motifChoisi, setMotif] = useState<MotifCorrection>('MONTANT')
  const [nom, setNom] = useState('')
  const [adresse, setAdresse] = useState('')
  const [version, setVersion] = useState(0)
  const roles = useAuth().user?.roles ?? []
  const estTresorier = roles.includes('tresorier')

  useEffect(() => {
    if (!sejour) return
    Promise.all([
      sejourApi.getLignes(sejour.id),
      sejourApi.getFacture(sejour.id).catch(() => null),
      sejourApi.getPaiements(sejour.id),
    ])
      .then(([lignesData, factureData, paiements]) => {
        setPaiements(paiements)
        setLignes(lignesData)
        setFacture(factureData)
      })
      .catch((err) => {
        console.error('Erreur chargement facture:', err)
        setError('Impossible de charger la facture')
      })
      .finally(() => setLoading(false))
  }, [sejour, version])

  // Le bouton activé disparaît : le focus va sur la confirmation.
  useEffect(() => { if (etablissement) confirmation.current?.focus() }, [etablissement])

  if (loading) return <LoadingSpinner message="Calcul de la facture..." />
  if (error) return <ErrorBanner message={error} />

  const lignesHeberg = lignes.filter((l) => l.typeLigne === 'HEBERGEMENT')
  const lignesEnergie = lignes.filter((l) => l.typeLigne === 'ENERGIE')
  const lignesTaxe = lignes.filter((l) => l.typeLigne === 'TAXE_SEJOUR')
  const lignesSuppl = lignes.filter(
    (l) => l.typeLigne === 'SUPPLEMENT' || l.typeLigne === 'LIBRE',
  )

  const total = lignes.reduce((s, l) => s + l.montant, 0)
  // Acompte facturé : il est déduit en ligne, son paiement n'est donc pas recompté.
  const lignesAcompte = lignes.filter((l) => l.typeLigne === 'ACOMPTE')
  const totalAcompte = lignesAcompte.reduce((s, l) => s + l.montant, 0)
  const encaisse = paiements
    .filter((p) => lignesAcompte.length === 0 || p.type !== 'ACOMPTE')
    .reduce((s, p) => s + p.montant, 0)

  const enCorrection = !!facture?.correctionOuverte
  const verrouillee = factureVerrouille(facture?.statut, enCorrection)
  const corrigePayee = enCorrection && facture?.statut === 'PAYEE'
  const annule = sejour?.statut === 'ANNULE'
  // Les montants d'une annulation se refont depuis « Annuler la réservation » : ici, le destinataire seul.
  const motif = annule ? 'ADMINISTRATIF' : motifChoisi
  const corrigeDestinataire = enCorrection && (estTresorier || roles.includes('resp_location')) && (!corrigePayee || motif === 'ADMINISTRATIF')
  const aRegler = !!facture && !enCorrection && facture.solde > 0.005

  const executer = async (action: () => Promise<void>, echec: string) => {
    setSending(true)
    setSendError(null)
    try {
      await action()
    } catch (err) {
      console.error('Erreur facturation:', err)
      setSendError(messageRefus(err, [400, 403, 409]) ?? echec)
    } finally {
      setSending(false)
    }
  }

  const etablir = (envoyerEmail: boolean) => executer(async () => {
    if (!sejour) return
    const etablie = await sejourApi.generateFacture(
      sejour.id, envoyerEmail, corrigePayee ? motif : undefined,
      corrigeDestinataire && (nom || adresse) ? { nom, adresse } : undefined,
    )
    onFactureGenerated?.(etablie)
    // Relecture : elle apporte le solde et les liens vers les PDF.
    const relue = await sejourApi.getFacture(sejour.id).catch(() => etablie)
    setFacture({ ...relue, emailEnvoye: etablie.emailEnvoye })
    setLignes(await sejourApi.getLignes(sejour.id))
    setEtablissement({ envoi: envoyerEmail })
  }, "La facture n'a pas pu être établie.")

  const corriger = () => {
    if (!sejour || !facture) return
    const avertissement = facture.correctionTardive
      ? 'Attention : la facture a été établie il y a plus de 4 heures, le locataire a pu la régler ou la transmettre.\n\n'
      : ''
    const consequence = facture.statut === 'PAYEE'
      ? 'Elle est payée : un avoir ou une facture complémentaire sera établi.'
      : "La nouvelle facture l'annulera et la remplacera."
    if (!window.confirm(`${avertissement}Corriger la facture ${facture.numero} ?\n\n${consequence}`)) return
    executer(async () => {
      await sejourApi.ouvrirCorrection(sejour.id)
      // Séjour annulé : rien à ressaisir, seul le destinataire se corrige.
      if (annule) setVersion((v) => v + 1)
      else onNavigate('coordonnees')
    }, "La correction n'a pas pu être ouverte.")
  }

  const abandonner = () => executer(async () => {
    if (!sejour) return
    await sejourApi.abandonnerCorrection(sejour.id)
    setVersion((v) => v + 1)
  }, "La correction n'a pas pu être abandonnée.")

  return (
    <>
      <div className={styles.scrollArea}>
        {sendError && <ErrorBanner message={sendError} onDismiss={() => setSendError(null)} />}

        {/* Hébergement + énergies + taxe */}
        <div className={styles.card}>
          <h2 className={styles.cardTitle}>Hébergement</h2>
          {[...lignesHeberg, ...lignesEnergie, ...lignesTaxe].map((ligne) => (
            <div key={ligne.id} className={styles.recapLine}>
              <span className={styles.recapLbl}>{ligne.designation}</span>
              <span className={styles.recapVal}>{formatEuros(ligne.montant)}</span>
            </div>
          ))}
        </div>

        {/* Suppléments */}
        {lignesSuppl.length > 0 && (
          <div className={styles.card}>
            <h2 className={styles.cardTitle}>Suppléments</h2>
            {lignesSuppl.map((ligne) => (
              <div key={ligne.id} className={styles.recapLine}>
                <span
                  className={styles.recapLbl}
                  style={{ display: 'flex', alignItems: 'center', gap: 6 }}
                >
                  {ligne.quantite > 1 ? `${ligne.quantite} × ` : ''}{ligne.designation}
                  {ligne.statut === 'A_CONFIRMER' && (
                    <span className={styles.warnBadge}><span aria-hidden="true">⚠</span> À confirmer</span>
                  )}
                </span>
                <span className={styles.recapVal}>{formatEuros(ligne.montant)}</span>
              </div>
            ))}
          </div>
        )}

        {/* Total */}
        <div className={styles.calcCard}>
          {lignesAcompte.length > 0 && (
            <>
              <div className={styles.recapLine}>
                <span>Total du séjour</span>
                <span>{formatEuros(total - totalAcompte)}</span>
              </div>
              {lignesAcompte.map((l) => (
                <div key={l.id} className={styles.recapLine}>
                  <span>{l.designation}</span>
                  <span>{formatEuros(l.montant)}</span>
                </div>
              ))}
            </>
          )}
          <div className={`${styles.recapLine} ${styles.recapLineTotal}`}>
            <span>TOTAL DÛ</span>
            <span>{formatEuros(total)}</span>
          </div>
          {encaisse > 0 && (
            <>
              <div className={styles.recapLine}>
                <span>Déjà réglé</span>
                <span>{formatEuros(encaisse)}</span>
              </div>
              <div className={styles.recapLine}>
                <strong>{total - encaisse < -0.005 ? 'Trop-perçu à rembourser' : 'Reste à payer'}</strong>
                <strong>{formatEuros(Math.abs(total - encaisse))}</strong>
              </div>
            </>
          )}
        </div>

        {sejour && paiements.filter((p) => p.nbPhotos).map((p) => (
          <PhotosCheque key={p.id} sejourId={sejour.id} paiementId={p.id} precision={`paiement de ${formatEuros(p.montant)}`} />
        ))}

        {!facture && sejour?.emailLocataire && (
          <div className={styles.infoBox}>
            <span aria-hidden="true">📬</span>
            <span>La facture sera envoyée à <strong>{sejour.emailLocataire}</strong>.</span>
          </div>
        )}
        <output
          ref={confirmation}
          tabIndex={-1}
          className={etablissement && facture ? (etablissement.envoi && !facture.emailEnvoye ? styles.warnBox : styles.infoBox) : undefined}
        >
          {etablissement && facture && (
            <>
              <span aria-hidden="true">{etablissement.envoi ? '📬' : '✅'}</span>
              <span>
                {!etablissement.envoi
                  ? `Facture ${facture.numero} établie, sans envoi par e-mail.`
                  : facture.emailEnvoye
                    ? `Facture envoyée à ${sejour?.emailLocataire}.`
                    : "La facture est établie, mais l'e-mail n'a pas pu être envoyé."}
              </span>
            </>
          )}
        </output>
        {sejour && <HistoriqueFactures sejourId={sejour.id} version={facture} titre="h2" classes={{ bloc: styles.card, titre: styles.cardTitle }} />}

        {corrigePayee && estTresorier && !annule && (
          <fieldset className={styles.card}>
            <legend>Motif de la correction</legend>
            <label>
              <input type="radio" name="motif" checked={motif === 'MONTANT'} onChange={() => setMotif('MONTANT')} />
              {' '}Montant erroné : avoir (trop-perçu) ou facture complémentaire (oubli)
            </label><br />
            <label>
              <input type="radio" name="motif" checked={motif === 'ADMINISTRATIF'} onChange={() => setMotif('ADMINISTRATIF')} />
              {' '}Erreur administrative (nom, adresse, libellé) : avoir total et nouvelle facture
            </label>
            {motif === 'ADMINISTRATIF' && <p>Les montants déjà facturés sont repris tels quels : la saisie affichée est ignorée.</p>}
          </fieldset>
        )}

        {corrigeDestinataire && (
          <fieldset className={styles.card}>
            <legend>Destinataire à corriger (laisser vide pour ne rien changer)</legend>
            <label className={styles.formLabel}>
              Nom
              <input className={styles.formInput} value={nom} onChange={(e) => setNom(e.target.value)} placeholder={sejour?.nomLocataire} />
            </label>
            <label className={styles.formLabel}>
              Adresse
              <input className={styles.formInput} value={adresse} onChange={(e) => setAdresse(e.target.value)} />
            </label>
          </fieldset>
        )}
      </div>

      <div className={styles.bottomBar}>
        {verrouillee || (corrigePayee && !estTresorier) ? (
          <>
            <div className={styles.infoBox} style={{ margin: 0 }}>
              <span aria-hidden="true">🔒</span>
              <span>
                {corrigePayee
                  ? <>Le trésorier corrige la facture <strong>{facture?.numero}</strong>.</>
                  : <>Facture <strong>{facture?.numero}</strong> {facture?.statut === 'PAYEE' ? 'payée' : 'émise, en attente de règlement'}.</>}
                {aRegler && ' Pour un virement, le trésorier confirmera la réception.'}
              </span>
            </div>
            {aRegler && (
              <button className="btn-primary" onClick={() => onNavigate('encaissement')} disabled={sending}>
                Encaisser (chèque ou espèces)
              </button>
            )}
            {verrouillee && (facture?.statut === 'EMISE' || estTresorier) && (
              <button className="btn-secondary" onClick={corriger} disabled={sending}>
                Corriger la facture
              </button>
            )}
          </>
        ) : (
          <>
            {enCorrection && (
              <div className={styles.warnBox} style={{ margin: 0 }}>
                <span aria-hidden="true">✎</span>
                <span>Correction de la facture <strong>{facture?.numero}</strong> : elle reste valable tant que rien n'est établi.</span>
              </div>
            )}
            <button className="btn-primary" onClick={() => etablir(true)} disabled={sending}>
              {sending ? 'Envoi en cours...' : 'Envoyer la facture'}
            </button>
            <button className="btn-secondary" onClick={() => etablir(false)} disabled={sending}>
              Établir sans envoyer
            </button>
            {enCorrection && (
              <button className="btn-secondary" onClick={abandonner} disabled={sending}>
                Abandonner la correction
              </button>
            )}
          </>
        )}
      </div>
    </>
  )
}
