import { SansGardien, sansGardien } from '../common/SansGardien'
import { libelleProposition, libellesManques } from '../../utils/garde'
import { adresseComplete } from '../../utils/adresse'
import { messageRefus } from '../../services/api'
import { ChampNombre } from '../common/ChampNombre'
import { formatDuree } from '../../utils/calcul'
import { useState, useEffect, useRef } from 'react'
import styles from './Desktop.module.css'
import modal from './SejourDetail.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { Modale } from '../common/Modale'
import { useRetourFerme } from '../../hooks/useRetourFerme'
import { reservationApi, sejourApi } from '../../services/api'
import type { DocumentFacture, ModePaiement, Sejour, Facture, Paiement } from '../../types'
import { formatEuros } from '../../utils/calcul'
import { useAuth } from '../../contexts/AuthContext'
import { AlerteChevauchement } from './AlerteChevauchement'
import { StatistiquesSejoursCartes } from './StatistiquesSejoursCartes'
import { aujourdhui, formatDateCourt } from '../../utils/dates'
import { AcompteSection } from './AcompteSection'
import { BonReservationSection } from './BonReservationSection'
import { ModifierSejour } from './ModifierSejour'
import { CorrigerSaisie } from './CorrigerSaisie'
import { AnnulerSejour } from './AnnulerSejour'
import { NouveauSejour } from './NouveauSejour'
import { CompteRendu } from '../common/CompteRendu'
import { PhotosCheque } from '../common/PhotosCheque'
import { HistoriqueFactures } from '../common/HistoriqueFactures'
import { statutAffiche, type CleStatut } from '../../utils/statut'
import { Pagination } from '../common/Pagination'

const MODES: Record<ModePaiement, string> = { CHEQUE: 'chèque', VIREMENT: 'virement', ESPECES: 'espèces', CB: 'carte' }

/** RL3 — Liste des séjours et factures */
export function SejoursFactures() {
  const { user } = useAuth()
  const isTresorier = user?.roles.includes('tresorier') ?? false
  // Confirmation et bons de réservation : l'API les réserve au responsable location
  const isRespLocation = user?.roles.includes('resp_location') ?? false

  const [sejours, setSejours]           = useState<Sejour[]>([])
  const [compteRendu, setCompteRendu]   = useState<Sejour | null>(null)
  const [loading, setLoading]           = useState(true)
  const [error, setError]               = useState<string | null>(null)
  const [statutFiltre, setStatutFiltre] = useState('')
  const [recherche, setRecherche]       = useState('')
  const [dateFiltre, setDateFiltre]     = useState('')
  const [version, setVersion]           = useState(0)
  const [futursSeuls, setFutursSeuls]   = useState(true)
  const [triChoisi, setTriChoisi]       = useState<'asc' | 'desc' | null>(null)
  const [page, setPage]                 = useState(0)
  const [taille, setTaille]             = useState(25)
  const [nbPages, setNbPages]           = useState(0)
  // Par défaut : les prochains d'abord, ou les plus récents quand le passé est affiché
  const tri = triChoisi ?? (futursSeuls ? 'asc' : 'desc')
  const [listeError, setListeError]     = useState<string | null>(null)

  // Modale de détail
  const [detail, setDetail]             = useState<Sejour | null>(null)
  const [detailFacture, setDetailFacture] = useState<Facture | null | 'none'>('none')
  const [detailPaiements, setDetailPaiements] = useState<Paiement[]>([])
  const [detailLoading, setDetailLoading] = useState(false)
  const [actionMsg, setActionMsg]         = useState<string | null>(null)
  const [actionError, setActionError]     = useState<string | null>(null)

  // Mode édition séjour
  const [editing, setEditing] = useState(false)
  const [editObjet, setEditObjet] = useState('')
  const [editNomGroupe, setEditNomGroupe] = useState('')
  const [editNotes, setEditNotes] = useState('')
  const [editDateArrivee, setEditDateArrivee] = useState('')
  const [editDateDepart, setEditDateDepart] = useState('')
  const [editHeureArrivee, setEditHeureArrivee] = useState('')
  const [editHeureDepart, setEditHeureDepart] = useState('')
  const [editMinPersonnes, setEditMinPersonnes] = useState(40)
  const [editModePaiement, setEditModePaiement] = useState('')
  const [editOptions, setEditOptions] = useState('')
  const [editSaving, setEditSaving] = useState(false)
  const [correction, setCorrection] = useState(false)
  const [listeMsg, setListeMsg] = useState('')
  const confirmationListe = useRef<HTMLOutputElement>(null)
  // Le bouton « Virement reçu » disparaît : le focus va sur la confirmation.
  useEffect(() => { if (listeMsg) confirmationListe.current?.focus() }, [listeMsg])
  const [remboursements, setRemboursements] = useState<Record<string, { mode?: ModePaiement; date?: string; reference?: string }>>({})

  // Le spinner n'est affiché qu'au premier chargement : la saisie de la recherche garde le focus
  useEffect(() => {
    let perime = false
    const timer = setTimeout(() => {
      sejourApi
        .list(statutFiltre || undefined, page, taille, { q: recherche.trim(), date: dateFiltre, actif: futursSeuls, sort: tri })
        .then((data) => {
          if (perime) return
          // La page demandée a disparu (séjour sorti du filtre) : revenir à la dernière
          if (page > 0 && data.content.length === 0) {
            setPage(Math.max(0, data.totalPages - 1))
            return
          }
          setNbPages(data.totalPages)
          setSejours(data.content ?? [])
          setError(null)
        })
        .catch((err) => {
          console.error('Erreur chargement séjours:', err)
          if (!perime) setError('Impossible de charger les séjours')
        })
        .finally(() => { if (!perime) setLoading(false) })
    }, recherche ? 300 : 0)
    return () => {
      perime = true
      clearTimeout(timer)
    }
  }, [statutFiltre, recherche, dateFiltre, futursSeuls, tri, page, taille, version])

  // Tout changement de filtre ou de tri repart de la première page
  const filtrer = <T,>(appliquer: (valeur: T) => void) => (valeur: T) => {
    appliquer(valeur)
    setPage(0)
  }

  // Relit la liste : un bon ou une facture a pu être établi depuis la fiche
  const fermerDetail = () => {
    setDetail(null)
    setVersion((v) => v + 1)
  }
  useRetourFerme('detailSejour', detail !== null, fermerDetail)
  useRetourFerme('compteRendu', compteRendu !== null, () => setCompteRendu(null))

  const confirmer = async (sejour: Sejour) => {
    const proposes = (sejour.propositions ?? []).map(libelleProposition)
    const message = `Confirmer la réservation de ${sejour.nomLocataire} du ${formatDate(sejour.dateArrivee)} au ${formatDate(sejour.dateDepart)} ? Les gardiens verront alors ses informations.`
      + (proposes.length ? ` ${proposes.join('. ')}.` : '')
    if (!window.confirm(message)) return
    setListeError(null)
    try {
      await reservationApi.confirmer(sejour.id)
      setVersion((v) => v + 1)
    } catch (err) {
      console.error('Erreur confirmation réservation:', err)
      setListeError("La réservation n'a pas pu être confirmée.")
    }
  }

  const virementRecu = async (sejour: Sejour) => {
    setListeError(null)
    setListeMsg('')
    try {
      const facture = await sejourApi.getFacture(sejour.id)
      const message = `Confirmer la réception d'un virement de ${formatEuros(facture.solde)} (${facture.numero}, ${sejour.nomLocataire}) ? La facture sera marquée payée.`
      if (!window.confirm(message)) return
      await sejourApi.reglerFacture(sejour.id, { mode: 'VIREMENT' })
      setListeMsg(`Virement enregistré pour ${sejour.nomLocataire} : facture ${facture.numero} payée.`)
      setVersion((v) => v + 1)
    } catch (err) {
      console.error('Erreur confirmation virement:', err)
      setListeError(messageRefus(err, [400, 403, 409]) ?? "Le règlement n'a pas pu être enregistré.")
    }
  }

  // L'adresse du PDF est demandée au clic : elle expire au bout de quelques minutes
  const telecharger = async (adresse: () => Promise<string | null | undefined>, nom: string) => {
    setListeError(null)
    try {
      const url = await adresse()
      if (!url) throw new Error('PDF absent')
      const lien = document.createElement('a')
      lien.href = url
      lien.download = `${nom}.pdf`
      lien.click()
    } catch (err) {
      console.error('Erreur téléchargement PDF:', err)
      setListeError(`Impossible de télécharger ${nom}.`)
    }
  }

  const openDetail = async (sejour: Sejour) => {
    setDetail(sejour)
    setDetailFacture('none')
    setDetailPaiements([])
    setDetailLoading(true)
    setActionMsg(null)
    setActionError(null)
    setEditing(false)
    setCorrection(false)
    try {
      const [fullSejour, paiements] = await Promise.all([
        sejourApi.getById(sejour.id),
        sejourApi.getPaiements(sejour.id),
      ])
      setDetail(fullSejour)
      setSejours((prev) => prev.map((s) => (s.id === fullSejour.id ? { ...s, ...fullSejour } : s)))
      setDetailPaiements(paiements)
    } catch { /* paiements absents acceptables */ }
    try {
      setDetailFacture(await sejourApi.getFacture(sejour.id))
    } catch {
      setDetailFacture(null)
    } finally {
      setDetailLoading(false)
    }
  }

  const startEdit = () => {
    if (!detail) return
    setEditObjet(detail.objetSejour ?? '')
    setEditNomGroupe(detail.nomGroupe ?? '')
    setEditNotes(detail.notesInternes ?? '')
    setEditDateArrivee(detail.dateArrivee ?? '')
    setEditDateDepart(detail.dateDepart ?? '')
    setEditHeureArrivee(detail.heureArriveePrevue ?? '')
    setEditHeureDepart(detail.heureDepartPrevu ?? '')
    setEditMinPersonnes(detail.minPersonnesTotal ?? 40)
    setEditModePaiement(detail.modePaiement ?? 'CHEQUE')
    setEditOptions(detail.optionsPresaisies ?? '')
    setCorrection(false)
    setEditing(true)
  }

  const handleSaveEdit = async () => {
    if (!detail) return
    setEditSaving(true)
    setActionError(null)
    try {
      const updated = await sejourApi.update(detail.id, {
        objetSejour: editObjet,
        nomGroupe: editNomGroupe,
        notesInternes: editNotes,
        dateArrivee: editDateArrivee || undefined,
        dateDepart: editDateDepart || undefined,
        heureArriveePrevue: editHeureArrivee,
        heureDepartPrevu: editHeureDepart,
        minPersonnesTotal: editMinPersonnes || undefined,
        modePaiement: (editModePaiement || undefined) as 'CHEQUE' | 'VIREMENT' | undefined,
        optionsPresaisies: editOptions,
      })
      terminerEdition(updated)
    } catch (err) {
      console.error('Erreur mise à jour séjour:', err)
      setActionError(messageRefus(err, [400, 403, 409]) ?? 'Une erreur est survenue.')
    } finally {
      setEditSaving(false)
    }
  }

  const terminerEdition = (updated: Sejour) => {
    setDetail(updated)
    setSejours((prev) => prev.map((s) => (s.id === updated.id ? { ...s, ...updated } : s)))
    setEditing(false)
    setActionMsg('Séjour mis à jour.')
  }

  const [referenceManquante, setReferenceManquante] = useState<DocumentFacture['id'] | null>(null)
  const saisieRemboursement = (avoir: DocumentFacture) => ({ mode: 'VIREMENT' as ModePaiement, date: aujourdhui(), reference: '', ...remboursements[avoir.id] })
  const saisirRemboursement = (avoir: DocumentFacture, saisie: { mode?: ModePaiement; date?: string; reference?: string }) =>
    setRemboursements((prev) => ({ ...prev, [avoir.id]: { ...prev[avoir.id], ...saisie } }))

  const rembourser = async (avoir: DocumentFacture) => {
    const { mode, date, reference } = saisieRemboursement(avoir)
    if (!detail) return
    if (mode === 'CB' && !reference.trim()) {
      setReferenceManquante(avoir.id)
      return
    }
    const montant = formatEuros(-avoir.montantTotal)
    if (!window.confirm(`Confirmer le remboursement de ${montant} par ${MODES[mode]} (${avoir.numero}) ?`)) return
    setActionError(null)
    try {
      await sejourApi.rembourserAvoir(detail.id, avoir.id, { mode, date, reference })
      setRemboursements(({ [avoir.id]: _fait, ...reste }) => reste)
      await openDetail(detail)
      setActionMsg('Remboursement enregistré.')
    } catch (err) {
      console.error('Erreur remboursement:', err)
      setActionError(messageRefus(err, [400, 403, 409]) ?? "Le remboursement n'a pas pu être enregistré.")
    }
  }

  const formatDate = (d: string) =>
    new Date(d).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' })

  const statutColor: Record<CleStatut, string> = {
    NON_CONFIRME: 'var(--red)',
    PLANIFIE: 'var(--teal)',
    EN_COURS: 'var(--warm)',
    TERMINE:  'var(--forest)',
    ANNULE:   'var(--red)',
    FACTURE:  'var(--warm)',
    REGLE:    'var(--forest)',
  }

  const totalEffectifPrevu = (s: Sejour) =>
    s.categories.reduce((sum, c) => sum + c.nbPrevues, 0)

  if (loading) return <LoadingSpinner message="Chargement des séjours..." />

  return (
    <>
      <StatistiquesSejoursCartes version={version} />

      <div className={styles.dcard}>
        <div className={styles.dcardTitle}>
          <h2>Séjours &amp; factures</h2>
          <label className="sr-only" htmlFor="filtre-statut">Filtrer par statut</label>
          <select
            className={styles.dformInput}
            style={{ width: 'auto', padding: '6px 12px', fontSize: 13 }}
            value={statutFiltre}
            onChange={(e) => filtrer(setStatutFiltre)(e.target.value)}
            id="filtre-statut"
          >
            <option value="">Tous les statuts</option>
            <option value="NON_CONFIRME">Non confirmé</option>
            <option value="PLANIFIE">À venir</option>
            <option value="EN_COURS">En cours</option>
            <option value="TERMINE">Terminé</option>
          </select>
        </div>

        <div className={styles.formGrid}>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="recherche-sejour">Rechercher</label>
            <input
              id="recherche-sejour"
              className={styles.dformInput}
              type="search"
              value={recherche}
              onChange={(e) => filtrer(setRecherche)(e.target.value)}
              placeholder="N° de bon ou de facture, nom, email, objet..."
            />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="date-sejour">Présent le</label>
            <input
              id="date-sejour"
              className={styles.dformInput}
              type="date"
              value={dateFiltre}
              onChange={(e) => filtrer(setDateFiltre)(e.target.value)}
            />
          </div>
        </div>

        <label style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 12, fontSize: 14, cursor: 'pointer' }}>
          <input
            type="checkbox"
            checked={futursSeuls}
            onChange={(e) => filtrer(setFutursSeuls)(e.target.checked)}
            style={{ width: 24, height: 24, accentColor: 'var(--forest)' }}
          />
          Masquer les séjours passés
        </label>

        {/* Les filtres restent utilisables : un nouveau chargement efface l'erreur */}
        {error && <ErrorBanner message={error} />}
        {listeError && <ErrorBanner message={listeError} onDismiss={() => setListeError(null)} />}
        <output ref={confirmationListe} tabIndex={-1} className={listeMsg ? styles.infoBox : undefined}>{listeMsg}</output>

        <figure className={styles.tableWrap} tabIndex={0}>
        <figcaption className="sr-only">Tableau défilable</figcaption>
          <table className={styles.table}>
          <caption className="sr-only">Séjours et factures</caption>
            <thead>
              <tr>
                <th scope="col">Locataire</th>
                <th scope="col">Objet / Groupe</th>
                <th scope="col" aria-sort={tri === 'asc' ? 'ascending' : 'descending'}>
                  <button
                    type="button"
                    onClick={() => filtrer(setTriChoisi)(tri === 'asc' ? 'desc' : 'asc')}
                    className={styles.triBtn}
                    title="Inverser le tri par date"
                  >
                    Dates <span aria-hidden="true">{tri === 'asc' ? '▲' : '▼'}</span>
                  </button>
                </th>
                <th scope="col">Personnes</th>
                <th scope="col">Gardiens</th>
                <th scope="col">Statut</th>
                <th scope="col">N° bon</th>
                <th scope="col">N° facture</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              {sejours.map((sejour) => (
                <tr key={sejour.id}>
                  <td>
                    <strong>{sejour.nomLocataire}</strong>
                    <div style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                      {sejour.emailLocataire}
                    </div>
                  </td>
                  <td>
                    <div style={{ fontSize: 13 }}>{sejour.objetSejour || '—'}</div>
                    {sejour.nomGroupe && (
                      <div style={{ fontSize: 12, color: 'var(--text-muted)' }}>{sejour.nomGroupe}</div>
                    )}
                  </td>
                  <td>
                    {formatDate(sejour.dateArrivee)} – {formatDate(sejour.dateDepart)}
                    <div style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                      {formatDuree(sejour.nbNuits)}
                    </div>
                  </td>
                  <td>{totalEffectifPrevu(sejour)} prévus</td>
                  <td>
                    {sansGardien(sejour) ? <SansGardien /> : sejour.gardiens?.map((g) => g.nom).join(', ') || '—'}
                    {libellesManques(sejour).map((m) => <div key={m}><span aria-hidden="true">⚠ </span>{m}</div>)}
                    {sejour.statut === 'NON_CONFIRME' && !!sejour.propositions?.length && <div>Un gardien s'est déjà proposé</div>}
                  </td>
                  <td>
                    <span
                      className={styles.actifBadge}
                      style={{
                        background: `${statutColor[statutAffiche(sejour).cle]}18`,
                        color: statutColor[statutAffiche(sejour).cle],
                      }}
                    >
                      {statutAffiche(sejour).libelle}
                    </span>
                  </td>
                  <td>{sejour.bonNumero ?? '—'}</td>
                  <td>{sejour.factureActive ?? '—'}</td>
                  <td style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                    <button
                      type="button"
                      className={styles.tblEdit}
                      onClick={() => openDetail(sejour)}
                    >
                      <span aria-hidden="true">📄</span> Voir<span className="sr-only">, {sejour.nomLocataire}</span>
                    </button>
                    {isRespLocation && sejour.statut !== 'NON_CONFIRME' && sejour.statut !== 'ANNULE'
                      && sejour.dateArrivee <= new Date().toISOString().slice(0, 10) && (
                      <button type="button" className={styles.tblEdit} onClick={() => setCompteRendu(sejour)}>
                        <span aria-hidden="true">📝</span> Compte-rendu<span className="sr-only">, {sejour.nomLocataire}</span>
                      </button>
                    )}
                    {isRespLocation && sejour.statut === 'NON_CONFIRME' && (
                      <button type="button" className={styles.tblEdit} onClick={() => confirmer(sejour)}>
                        <span aria-hidden="true">✓</span> Confirmer la réservation<span className="sr-only">, {sejour.nomLocataire}</span>
                      </button>
                    )}
                    {isRespLocation && sejour.bonNumero && (
                      <button
                        type="button"
                        className={styles.tblEdit}
                        onClick={() => telecharger(async () => (await reservationApi.get(sejour.id)).bons[0]?.pdfUrl, sejour.bonNumero!)}
                      >
                        <span aria-hidden="true">⬇</span> Télécharger le BR<span className="sr-only">, {sejour.nomLocataire}</span>
                      </button>
                    )}
                    {isTresorier && sejour.factureStatut === 'EMISE' && !sejour.factureEnCorrection && (
                      <button type="button" className={styles.tblEdit} onClick={() => virementRecu(sejour)}>
                        <span aria-hidden="true">✓</span> Virement reçu<span className="sr-only">, {sejour.nomLocataire}</span>
                      </button>
                    )}
                    {sejour.factureActive && (
                      <button
                        type="button"
                        className={styles.tblEdit}
                        onClick={() => telecharger(async () => (await sejourApi.getFacture(sejour.id)).pdfUrl, sejour.factureActive!)}
                      >
                        <span aria-hidden="true">⬇</span> Télécharger la facture<span className="sr-only">, {sejour.nomLocataire}</span>
                      </button>
                    )}
                    {!!sejour.factureActive && (
                      <button
                        type="button"
                        className={styles.tblEdit}
                        onClick={() => sejourApi.renvoyerFacture(sejour.id).catch(console.error)}
                      >
                        <span aria-hidden="true">📧</span> Renvoyer{' '}<span className="sr-only">la facture de {sejour.nomLocataire}</span>
                      </button>
                    )}
                  </td>
                </tr>
              ))}
              {sejours.length === 0 && (
                <tr>
                  <td colSpan={9}>
                    Aucun séjour ne correspond.
                    {futursSeuls && ' Pour chercher dans le passé, décochez « Masquer les séjours passés ».'}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </figure>

        <Pagination libelle="Séjours par page" taille={taille} onTaille={filtrer(setTaille)}
          page={page} nbPages={nbPages} onPage={setPage} classeListe={styles.dformInput!} classeBouton={styles.tblEdit!} />
      </div>

      {compteRendu && (
        <Modale className={modal.backdrop} titreId="titre-compte-rendu" onFermer={() => setCompteRendu(null)}>
          <div className={modal.panel}>
            <div className={modal.panelHeader}>
              <h2 className={modal.panelTitle} id="titre-compte-rendu">Compte-rendu — {compteRendu.nomLocataire}</h2>
              <button type="button" className={modal.closeBtn} onClick={() => setCompteRendu(null)}>
                <span className="sr-only">Fermer le compte-rendu</span><span aria-hidden="true">✕</span>
              </button>
            </div>
            <CompteRendu sejourId={compteRendu.id} lectureSeule />
          </div>
        </Modale>
      )}

      {/* Modale de détail */}
      {detail && (
        <Modale className={modal.backdrop} titreId="titre-detail-sejour" onFermer={fermerDetail}>
          <div className={modal.panel}>
            <div className={modal.panelHeader}>
              <div>
                <h2 className={modal.panelTitle} id="titre-detail-sejour">{detail.nomLocataire}</h2>
                <div className={modal.panelSub}>
                  {formatDate(detail.dateArrivee)} – {formatDate(detail.dateDepart)} · {formatDuree(detail.nbNuits)}
                </div>
              </div>
              <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                {detail.statut !== 'ANNULE' && !editing && !detailLoading && (
                  <ModifierSejour
                    sejour={detail}
                    facture={detailFacture === 'none' ? null : detailFacture}
                    onModifier={(corrigee) => {
                      if (corrigee && detailFacture !== 'none' && detailFacture) {
                        const corrige = { ...detail, factureEnCorrection: detailFacture.numero }
                        setDetail(corrige)
                        setSejours((prev) => prev.map((s) => (s.id === corrige.id ? { ...s, ...corrige } : s)))
                        setDetailFacture({ ...detailFacture, correctionOuverte: true })
                      }
                      startEdit()
                    }}
                  />
                )}
                <button type="button" className={modal.closeBtn} onClick={fermerDetail}><span className="sr-only">Fermer le détail</span><span aria-hidden="true">✕</span></button>
              </div>
            </div>

            <output>
              {actionMsg && (
                <span style={{ display: 'block', padding: '8px 16px', background: 'var(--forest)', color: 'white', fontSize: 13 }}>
                  <span aria-hidden="true">✅</span> {actionMsg}
                </span>
              )}
            </output>
            {actionError && <ErrorBanner message={actionError} onDismiss={() => setActionError(null)} />}

            {detailLoading && <LoadingSpinner message="Chargement du détail..." />}

            {/* Avant confirmation, tout est modifiable avec le formulaire de création */}
            {editing && detail.statut === 'NON_CONFIRME' && (
              <NouveauSejour sejour={detail} onEnregistre={terminerEdition} onAnnuler={() => setEditing(false)} />
            )}

            {!detailLoading && !(editing && detail.statut === 'NON_CONFIRME') && (
              <>
                {/* Infos générales */}
                <div className={modal.section}>
                  <h3 className={modal.sectionTitle}>Informations générales</h3>
                  {editing ? (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                      <div className={styles.formGrid}>
                        <div className={styles.dformGroup}>
                          <label className={`${styles.dformLabel} requis`} htmlFor="edit-objet">Objet du séjour</label>
                          <input className={styles.dformInput} id="edit-objet" required value={editObjet} onChange={(e) => setEditObjet(e.target.value)} placeholder="Ex: Anniversaire 40 ans" />
                        </div>
                        <div className={styles.dformGroup}>
                          <label className={styles.dformLabel} htmlFor="edit-groupe">Nom du groupe</label>
                          <input className={styles.dformInput} id="edit-groupe" value={editNomGroupe} onChange={(e) => setEditNomGroupe(e.target.value)} />
                        </div>
                      </div>
                      <div className={styles.formGrid}>
                        <div className={styles.dformGroup}>
                          <label className={styles.dformLabel} htmlFor="edit-arrivee">Date arrivée</label>
                          <input className={styles.dformInput} type="date" id="edit-arrivee" value={editDateArrivee} onChange={(e) => setEditDateArrivee(e.target.value)} />
                        </div>
                        <div className={styles.dformGroup}>
                          <label className={styles.dformLabel} htmlFor="edit-depart">Date départ</label>
                          <input className={styles.dformInput} type="date" id="edit-depart" value={editDateDepart} onChange={(e) => setEditDateDepart(e.target.value)} />
                        </div>
                        <div className={styles.dformGroup}>
                          <label className={styles.dformLabel} htmlFor="edit-h-arrivee">Heure arrivée</label>
                          <input className={styles.dformInput} type="time" id="edit-h-arrivee" value={editHeureArrivee} onChange={(e) => setEditHeureArrivee(e.target.value)} />
                        </div>
                        <div className={styles.dformGroup}>
                          <label className={styles.dformLabel} htmlFor="edit-h-depart">Heure départ</label>
                          <input className={styles.dformInput} type="time" id="edit-h-depart" value={editHeureDepart} onChange={(e) => setEditHeureDepart(e.target.value)} />
                        </div>
                      </div>
                      <AlerteChevauchement dateArrivee={editDateArrivee} dateDepart={editDateDepart} sejourId={detail.id} />
                      <div className={styles.formGrid}>
                        <div className={styles.dformGroup}>
                          <label className={styles.dformLabel} htmlFor="edit-min">Min. personnes</label>
                          <ChampNombre format="entier" className={styles.dformInput} id="edit-min" value={String(editMinPersonnes || '')} onChange={(v) => setEditMinPersonnes(Number(v))} />
                        </div>
                        <div className={styles.dformGroup}>
                          <label className={styles.dformLabel} htmlFor="edit-mode">Mode paiement</label>
                          <select className={styles.dformInput} id="edit-mode" value={editModePaiement} onChange={(e) => setEditModePaiement(e.target.value)}>
                            <option value="CHEQUE">Chèque</option>
                            <option value="VIREMENT">Virement</option>
                          </select>
                        </div>
                      </div>
                      <div className={styles.dformGroup}>
                        <label className={styles.dformLabel} htmlFor="edit-options">Particularités</label>
                        <textarea className={styles.dformInput} rows={2} id="edit-options" value={editOptions} onChange={(e) => setEditOptions(e.target.value)} placeholder="Ex: Linge de maison inclus" />
                      </div>
                      <div className={styles.dformGroup}>
                        <label className={styles.dformLabel} htmlFor="edit-notes">Notes internes</label>
                        <textarea className={styles.dformInput} rows={2} id="edit-notes" value={editNotes} onChange={(e) => setEditNotes(e.target.value)} />
                      </div>
                      <div style={{ display: 'flex', gap: 8 }}>
                        <button
                          type="button"
                          className="btn-primary"
                          style={{ padding: '8px 16px', fontSize: 13 }}
                          onClick={handleSaveEdit}
                          disabled={editSaving || !editObjet}
                        >
                          {editSaving ? 'Enregistrement...' : <><span aria-hidden="true">✓</span> Enregistrer</>}
                        </button>
                        <button
                          type="button"
                          className="btn-secondary"
                          style={{ padding: '8px 16px', fontSize: 13 }}
                          onClick={() => setEditing(false)}
                        >
                          Annuler
                        </button>
                      </div>
                    </div>
                  ) : (
                    <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '6px 16px', fontSize: 13 }}>
                      {detail.objetSejour && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Objet</span>
                          <span>{detail.objetSejour}</span>
                        </>
                      )}
                      {detail.nomGroupe && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Groupe</span>
                          <span>{detail.nomGroupe}</span>
                        </>
                      )}
                      {detail.telephoneLocataire && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Téléphone</span>
                          <span>{detail.telephoneLocataire}</span>
                        </>
                      )}
                      {adresseComplete(detail.adresseLocataire, detail.codePostalLocataire, detail.villeLocataire) && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Adresse</span>
                          <span style={{ whiteSpace: 'pre-wrap' }}>{adresseComplete(detail.adresseLocataire, detail.codePostalLocataire, detail.villeLocataire)}</span>
                        </>
                      )}
                      {detail.heureArriveePrevue && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Arrivée prévue</span>
                          <span>{detail.heureArriveePrevue}</span>
                        </>
                      )}
                      {detail.heureDepartPrevu && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Départ prévu</span>
                          <span>{detail.heureDepartPrevu}</span>
                        </>
                      )}
                      {detail.heureArriveeReelle && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Arrivée réelle</span>
                          <span>{detail.heureArriveeReelle}</span>
                        </>
                      )}
                      {detail.heureDepartReel && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Départ réel</span>
                          <span>{detail.heureDepartReel}</span>
                        </>
                      )}
                      {detail.minPersonnesTotal > 0 && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Forfait min.</span>
                          <span>{detail.minPersonnesTotal} personnes</span>
                        </>
                      )}
                      {detail.modePaiement && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Mode paiement</span>
                          <span>{detail.modePaiement === 'CHEQUE' ? 'Chèque' : 'Virement'}</span>
                        </>
                      )}
                      {detail.optionsPresaisies && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Particularités</span>
                          <span style={{ whiteSpace: 'pre-wrap' }}>{detail.optionsPresaisies}</span>
                        </>
                      )}
                      {detail.notesInternes && (
                        <>
                          <span style={{ color: 'var(--text-muted)' }}>Notes</span>
                          <span style={{ whiteSpace: 'pre-wrap' }}>{detail.notesInternes}</span>
                        </>
                      )}
                    </div>
                  )}
                </div>

                {/* Catégories */}
                <div className={modal.section}>
                  <h3 className={modal.sectionTitle}>Personnes par catégorie</h3>
                  {detail.categories.map((c) => (
                    <div key={c.id} className={modal.catRow}>
                      <div>
                        <strong>{c.nom}</strong>
                        <span className={modal.catPrice}> · {formatEuros(c.prixNuit)}/{detail.nbNuits === 0 ? 'jour' : 'nuit'}</span>
                      </div>
                      <div className={modal.catNbs}>
                        <span>Prévu : <strong>{c.nbPrevues}</strong></span>
                        {c.nbReelles != null && (
                          <span>Réel : <strong>{c.nbReelles}</strong> {detail.nbNuits === 0 ? 'personnes' : 'nuitées'}</span>
                        )}
                      </div>
                    </div>
                  ))}
                </div>

                {isRespLocation && !editing && (
                  <BonReservationSection
                    sejour={detail}
                    onConfirme={() => {
                      const confirme = { ...detail, statut: 'PLANIFIE' as const }
                      setDetail(confirme)
                      setSejours((prev) => prev.map((s) => (s.id === confirme.id ? { ...s, ...confirme } : s)))
                      // La confirmation a pu affecter les gardiens proposés.
                      sejourApi.getById(confirme.id)
                        .then((relu) => {
                          setDetail(relu)
                          setSejours((prev) => prev.map((s) => (s.id === relu.id ? { ...s, ...relu } : s)))
                        })
                        .catch((err) => console.error('Erreur rechargement séjour:', err))
                    }}
                  />
                )}

                {(isRespLocation || isTresorier) && !editing && !detailLoading && (
                  <AcompteSection
                    sejour={detail}
                    estTresorier={isTresorier}
                    estRespLocation={isRespLocation}
                    onChange={() => { sejourApi.getPaiements(detail.id).then(setDetailPaiements).catch(() => {}) }}
                  />
                )}

                {!editing && (
                  <HistoriqueFactures
                    classes={{ bloc: modal.section, titre: modal.sectionTitle }}
                    sejourId={detail.id}
                    version={`${detailPaiements.map((p) => p.id).join()}-${detailLoading}`}
                    actions={(avoir) => isTresorier && avoir.type === 'AVOIR' && avoir.statut === 'EMISE' && (
                      <fieldset>
                        <legend>Remboursement de l'avoir {avoir.numero}</legend>
                        <label>
                          Mode{' '}
                          <select className={styles.dformInput} value={saisieRemboursement(avoir).mode} onChange={(e) => saisirRemboursement(avoir, { mode: e.target.value as ModePaiement })}>
                            <option value="VIREMENT">Virement</option>
                            <option value="CHEQUE">Chèque</option>
                            {detailPaiements.some((p) => p.mode === 'CB' && p.montant > 0) && <option value="CB">Carte (annulée dans HelloAsso)</option>}
                          </select>
                        </label>
                        <label>
                          Date{' '}
                          <input type="date" required max={aujourdhui()} className={styles.dformInput} value={saisieRemboursement(avoir).date} onChange={(e) => saisirRemboursement(avoir, { date: e.target.value })} />
                        </label>
                        <label>
                          {saisieRemboursement(avoir).mode === 'CB' ? "Référence de l'annulation HelloAsso *" : 'Coordonnées du paiement (facultatif)'}{' '}
                          <input className={styles.dformInput} required={saisieRemboursement(avoir).mode === 'CB'} value={saisieRemboursement(avoir).reference}
                            aria-invalid={referenceManquante === avoir.id || undefined}
                            aria-describedby={referenceManquante === avoir.id ? `reference-manquante-${avoir.id}` : undefined}
                            onChange={(e) => { setReferenceManquante(null); saisirRemboursement(avoir, { reference: e.target.value }) }} />
                        </label>
                        {referenceManquante === avoir.id && (
                          <p role="alert" id={`reference-manquante-${avoir.id}`}>Indiquez la référence de l'annulation dans HelloAsso.</p>
                        )}
                        <button type="button" className={styles.tblEdit} onClick={() => rembourser(avoir)}>
                          Noter le remboursement
                        </button>
                      </fieldset>
                    )}
                  />
                )}

                {/* Facture */}
                {!editing && (
                  <div className={modal.section}>
                    <h3 className={modal.sectionTitle}>Facture</h3>
                    {detailFacture !== 'none' && detailFacture && (detail.statut !== 'ANNULE' || detailFacture.correctionOuverte) && !correction && (
                      <button type="button" className={styles.tblEdit} onClick={() => setCorrection(true)}>
                        {detailFacture.correctionOuverte ? 'Reprendre la correction' : 'Encaisser ou corriger la facture'}
                      </button>
                    )}
                    {detailFacture === null && (
                      <div className={modal.emptyNote}>
                        Pas de facture en cours{' '}
                        {detail.statut !== 'NON_CONFIRME' && detail.statut !== 'ANNULE' && !editing
                          && detail.dateArrivee <= new Date().toISOString().slice(0, 10) && (
                          <button type="button" className={styles.tblEdit} onClick={() => setCorrection(true)}>
                            Saisir effectifs et suppléments
                          </button>
                        )}
                      </div>
                    )}
                    {detailFacture && detailFacture !== 'none' && (
                      <div className={modal.factureCard}>
                        <div className={modal.factureRow}>
                          <span>N°</span><strong>{detailFacture.numero}</strong>
                        </div>
                        <div className={modal.factureRow}>
                          <span>Statut</span>
                          <span className={modal.factureBadge} data-statut={detailFacture.statut}>
                            {detailFacture.statut}
                          </span>
                        </div>
                        <div className={modal.factureRow}>
                          <span>Total</span><strong>{formatEuros(detailFacture.montantTotal)}</strong>
                        </div>
                        {detailFacture.dateEcheance && (
                          <div className={modal.factureRow}>
                            <span>Échéance</span>
                            <span>{formatDateCourt(detailFacture.dateEcheance)}</span>
                          </div>
                        )}
                        {detailFacture.pdfUrl && (
                          <div className={modal.factureRow}>
                            <span>PDF</span>
                            <a href={detailFacture.pdfUrl} target="_blank" rel="noreferrer" className={modal.pdfLink}>
                              Télécharger{' '}<span className="sr-only">la facture PDF (nouvel onglet)</span>
                            </a>
                          </div>
                        )}
                        <div className={modal.factureRow}>
                          <span>Email envoyé</span>
                          <span><span aria-hidden="true">{detailFacture.emailEnvoye ? '✅ ' : '❌ '}</span>{detailFacture.emailEnvoye ? 'Oui' : 'Non'}</span>
                        </div>
                      </div>
                    )}
                  </div>
                )}

                {!detailLoading && !editing && (
                  <div className={modal.section}>
                    <AnnulerSejour
                      sejour={detail}
                      facture={detailFacture === 'none' ? null : detailFacture}
                      encaisse={detailPaiements.reduce((s, p) => s + p.montant, 0)}
                      onChange={() => openDetail(detail)}
                    />
                  </div>
                )}

                {correction && !editing && (
                  <div className={modal.section}>
                    <CorrigerSaisie
                      sejourId={detail.id}
                      etapeInitiale={detail.statut === 'ANNULE' || (detailFacture !== 'none' && detailFacture && !detailFacture.correctionOuverte) ? 'recapitulatif' : 'coordonnees'}
                      onClose={() => openDetail(detail)}
                    />
                  </div>
                )}

                {/* Paiements */}
                {detailPaiements.length > 0 && (
                  <div className={modal.section}>
                    <h3 className={modal.sectionTitle}>Paiements</h3>
                    {detailPaiements.map((p) => (
                      <div key={p.id} className={modal.paiementRow}>
                        <div>
                          <strong>{formatEuros(p.montant)}</strong>
                          <span className={modal.paiementMode}>{p.type === 'ACOMPTE' ? `Acompte · ${p.mode}` : p.mode}</span>
                        </div>
                        <div className={modal.paiementDate}>{formatDateCourt(p.dateEncaissement)}</div>
                        {!!p.nbPhotos && <PhotosCheque sejourId={detail.id} paiementId={p.id} precision={`paiement de ${formatEuros(p.montant)}`} />}
                      </div>
                    ))}
                  </div>
                )}
              </>
            )}
          </div>
        </Modale>
      )}
    </>
  )
}
