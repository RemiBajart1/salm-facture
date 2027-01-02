import { useState, useEffect, useMemo } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import styles from './Desktop.module.css'
import { focaliser } from '../../utils/focaliser'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { NumberInput } from '../common/NumberInput'
import { AlerteChevauchement } from './AlerteChevauchement'
import { adminApi, locataireApi, messageRefus, sejourApi } from '../../services/api'
import type { TarifPersonne, Locataire, ModePaiement, ConfigItem, LigneSejour, Sejour } from '../../types'
import { estChauffage, formatEuros } from '../../utils/calcul'

// Libellé exact du tarif de présence journée tel qu'inséré en base par Migration100.
// Si ce libellé est modifié en base par le trésorier, ce mécanisme se désactivera silencieusement.
const NOM_TARIF_PRESENCE = 'Présence journée sans nuitée (par jour)'

interface CategorieSelectionnee {
  tarifId: string
  active: boolean
  nbPrevues: number
  isPresenceJournee: boolean
}

interface Props {
  /** Réservation non confirmée à modifier ; absente à la création */
  sejour?: Sejour
  onEnregistre?: (sejour: Sejour) => void
  onAnnuler?: () => void
}

/** RL1 — Formulaire de création d'un séjour, ou de modification avant confirmation */
export function NouveauSejour({ sejour, onEnregistre, onAnnuler }: Props = {}) {
  const [tarifs, setTarifs] = useState<TarifPersonne[]>([])
  const [adhesionItems, setAdhesionItems] = useState<ConfigItem[]>([])
  const [loadError, setLoadError] = useState<string | null>(null)
  const [chargement, setChargement] = useState(true)

  // Locataire
  const [searchQuery, setSearchQuery] = useState('')
  const [searchResults, setSearchResults] = useState<Locataire[]>([])
  const [locataireNom, setLocataireNom] = useState(sejour?.nomLocataire ?? '')
  const [locataireEmail, setLocataireEmail] = useState(sejour?.emailLocataire ?? '')
  const [locataireTel, setLocataireTel] = useState(sejour?.telephoneLocataire ?? '')
  const [locataireAdresse, setLocataireAdresse] = useState(sejour?.adresseLocataire ?? '')

  const [locataireCodePostal, setLocataireCodePostal] = useState(sejour?.codePostalLocataire ?? '')
  const [locataireVille, setLocataireVille] = useState(sejour?.villeLocataire ?? '')

  // Dates
  const [dateArrivee, setDateArrivee] = useState(sejour?.dateArrivee ?? '')
  const [dateDepart, setDateDepart] = useState(sejour?.dateDepart ?? '')
  // null = heure non saisie : 15:00 / 10:00 avec nuits, vide pour une journée
  const [arriveeSaisie, setHeureArrivee] = useState<string | null>(sejour ? sejour.heureArriveePrevue ?? '' : null)
  const [departSaisi, setHeureDepart] = useState<string | null>(sejour ? sejour.heureDepartPrevu ?? '' : null)

  // Infos séjour
  const [objetSejour, setObjetSejour] = useState(sejour?.objetSejour ?? '')
  const [nomGroupe, setNomGroupe] = useState(sejour?.nomGroupe ?? '')

  // Catégories
  const [categories, setCategories] = useState<CategorieSelectionnee[]>([])
  const [minimums, setMinimums] = useState({ nuit: 40, journee: 40, prixJournee: 10 })
  // Valeur saisie par le responsable ; null = le minimum par défaut du type de séjour
  // Vaut pour le type de séjour (journée ou nuits) sur lequel il a été saisi
  const [minSaisi, setMinSaisi] = useState<{ valeur: number; journee: boolean } | null>(
    sejour ? { valeur: sejour.minPersonnesTotal, journee: sejour.nbNuits === 0 } : null,
  )
  const [tarifForfaitCategorieId, setTarifForfaitCategorieId] = useState<string | null>(sejour?.tarifForfaitCategorieId ?? null)

  // Items adhésion déjà membres
  const [dejaMembreIds, setDejaMembreIds] = useState<Set<string>>(new Set())

  // Suppléments prévus : quantité par article
  const [quantites, setQuantites] = useState<Record<string, number>>({})
  const [catalogueItems, setCatalogueItems] = useState<ConfigItem[]>([])

  // Paiement
  const [modePaiement, setModePaiement] = useState<ModePaiement>(sejour?.modePaiement ?? 'CHEQUE')
  const [dateLimitePaiement, setDateLimitePaiement] = useState(sejour?.dateLimitePaiement ?? '')
  const [particularites, setParticularites] = useState(sejour?.optionsPresaisies ?? '')
  const [notes, setNotes] = useState(sejour?.notesInternes ?? '')

  // Submit
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)
  const [saveSuccess, setSaveSuccess] = useState(false)

  useEffect(() => {
    sejourApi.getMinimums().then(setMinimums).catch((err) => console.error('Erreur chargement minimums:', err))
  }, [])

  useEffect(() => {
    Promise.all([
      adminApi.getTarifs(),
      adminApi.getItems(),
      sejour ? sejourApi.getLignes(sejour.id) : Promise.resolve<LigneSejour[]>([]),
    ])
      .then(([tarifsData, itemsData, lignes]) => {
        // En modification : nom et prix figés à la réservation, même pour un tarif désactivé depuis
        const figee = (id: string) => sejour?.categories.find((c) => c.tarifPersonneId === id)
        const proposables = tarifsData
          .filter((t) => t.actif || figee(t.id))
          .map((t) => {
            const cat = figee(t.id)
            return cat ? { ...t, nom: cat.nom, prixNuit: cat.prixNuit } : t
          })
        setTarifs(proposables)
        setCategories(
          proposables.map((t) => ({
            tarifId: t.id,
            active: t.nom === NOM_TARIF_PRESENCE || figee(t.id) !== undefined,
            nbPrevues: figee(t.id)?.nbPrevues ?? 0,
            isPresenceJournee: t.nom === NOM_TARIF_PRESENCE,
          })),
        )
        const adhesions = itemsData.filter((i) => i.actif && i.obligatoire)
        setAdhesionItems(adhesions)
        setCatalogueItems(itemsData.filter((i) => i.actif && !i.obligatoire))

        const prevues = lignes.filter((l) => l.typeLigne === 'SUPPLEMENT' && l.configItemId)
        setQuantites(Object.fromEntries(prevues.map((l) => [l.configItemId!, l.quantite])))
        setDejaMembreIds(new Set(
          adhesions.filter((i) => prevues.some((l) => l.configItemId === i.id && l.quantite === 0)).map((i) => i.id),
        ))
        setChargement(false)
      })
      .catch((err) => {
        console.error('Erreur chargement tarifs/items:', err)
        setLoadError('Impossible de charger les tarifs')
      })
  }, [sejour])

  // Autocomplete locataire
  useEffect(() => {
    if (searchQuery.length < 2) {
      setSearchResults([])
      return
    }
    const timer = setTimeout(() => {
      locataireApi
        .search(searchQuery)
        .then(setSearchResults)
        .catch(() => {})
    }, 300)
    return () => clearTimeout(timer)
  }, [searchQuery])

  const nbNuits = useMemo(() => {
    if (!dateArrivee || !dateDepart) return 0
    const diff = new Date(dateDepart).getTime() - new Date(dateArrivee).getTime()
    return Math.max(0, Math.round(diff / (1000 * 60 * 60 * 24)))
  }, [dateArrivee, dateDepart])

  // Journée sans nuitée : seul le tarif « Présence journée » s'applique, avec son propre minimum
  const aLaJournee = dateArrivee !== '' && dateArrivee === dateDepart
  const minCorrige = minSaisi?.journee === aLaJournee ? minSaisi.valeur : null
  const minPersonnes = minCorrige || (aLaJournee ? minimums.journee : minimums.nuit)
  const heureArrivee = arriveeSaisie ?? (aLaJournee ? '' : '15:00')
  const heureDepart = departSaisi ?? (aLaJournee ? '' : '10:00')

  const prixJournee = (sejour?.nbNuits === 0 ? sejour.categories[0]?.prixNuit : undefined) ?? minimums.prixJournee

  // Avec nuits, « Présence journée » ne compte pas pour le forfait
  const totalEffectif = categories
    .filter((c) => c.active && c.isPresenceJournee === aLaJournee)
    .reduce((s, c) => s + c.nbPrevues, 0)

  const estimHeberg = useMemo(() => {
    if (nbNuits === 0 && !aLaJournee) return 0
    const montant = (presence: boolean) => categories
      .filter((c) => c.active && c.isPresenceJournee === presence)
      .reduce((s, c) => s + c.nbPrevues * (tarifs.find((t) => t.id === c.tarifId)?.prixNuit ?? 0), 0)
    // La présence journée n'est ni multipliée par les nuits ni comprise dans le minimum
    const presences = montant(true)
    if (aLaJournee) {
      const tarif = tarifs.find((t) => categories.some((c) => c.isPresenceJournee && c.tarifId === t.id))
      return tarif ? Math.max(totalEffectif, minPersonnes) * prixJournee : 0
    }
    if (totalEffectif < minPersonnes && tarifForfaitCategorieId) {
      const tarifRef = tarifs.find((t) => t.id === tarifForfaitCategorieId)
      if (tarifRef) return minPersonnes * tarifRef.prixNuit * nbNuits + presences
    }
    return montant(false) * nbNuits + presences
  }, [categories, tarifs, nbNuits, aLaJournee, totalEffectif, minPersonnes, tarifForfaitCategorieId, prixJournee])

  const handleSelectLocataire = (l: Locataire) => {
    setLocataireNom(l.nom)
    setLocataireEmail(l.email)
    setLocataireTel(l.telephone ?? '')
    setLocataireAdresse(l.adresse ?? '')
    setLocataireCodePostal(l.codePostal ?? '')
    setLocataireVille(l.ville ?? '')
    setSearchQuery('')
    setSearchResults([])
  }

  const handleCategorieToggle = (idx: number) => {
    setCategories((prev) => {
      if (prev[idx]?.isPresenceJournee) return prev  // non-toggleable
      const next = prev.map((c, i) =>
        i === idx
          ? { ...c, active: !c.active, nbPrevues: !c.active ? c.nbPrevues : 0 }
          : c,
      )
      const activeTarifIds = next
        .filter((c) => c.active && !c.isPresenceJournee)
        .map((c) => c.tarifId)
      setTarifForfaitCategorieId((prev) =>
        prev && activeTarifIds.includes(prev) ? prev : activeTarifIds[0] ?? null,
      )
      return next
    })
  }

  const handleEffectifChange = (idx: number, nbPrevues: number) => {
    setCategories((prev) => prev.map((c, i) => (i === idx ? { ...c, nbPrevues } : c)))
  }

  const toggleDejaM = (itemId: string) => {
    setDejaMembreIds((prev) => {
      const next = new Set(prev)
      if (next.has(itemId)) next.delete(itemId)
      else next.add(itemId)
      return next
    })
  }

  const definirQuantite = (itemId: string, quantite: number) => {
    setQuantites((prev) => ({ ...prev, [itemId]: quantite }))
  }

  // Le chauffage en option n'existe que pour une journée
  const proposes = catalogueItems.filter((i) => aLaJournee || !estChauffage(i.designation))
  const supplements = proposes
    .filter((i) => (quantites[i.id] ?? 0) > 0)
    .map((i) => ({ configItemId: i.id, quantite: quantites[i.id] }))

  const handleSubmit = async () => {
    setSaving(true)
    setSaveError(null)
    try {
      // Inclure toutes les catégories actives — "Présence journée" incluse même si nbPrevues=0
      const catsActives = categories
        .filter((c) => (aLaJournee
          ? c.isPresenceJournee
          : c.active && (c.isPresenceJournee || c.nbPrevues > 0 || c.tarifId === tarifForfaitCategorieId)))
        .map((c) => ({ tarifId: c.tarifId, nbPrevues: c.nbPrevues }))

      const saisie = {
        nomLocataire: locataireNom,
        emailLocataire: locataireEmail,
        dateArrivee,
        dateDepart,
        minPersonnesTotal: minPersonnes,
        tarifForfaitCategorieId: aLaJournee
          ? categories.find((c) => c.isPresenceJournee)?.tarifId
          : tarifForfaitCategorieId ?? undefined,
        modePaiement,
        objetSejour,
        supplements,
      }
      if (sejour) {
        // Les champs vidés sont envoyés vides pour être effacés
        const modifie = await sejourApi.update(sejour.id, {
          ...saisie,
          telephoneLocataire: locataireTel,
          adresseLocataire: locataireAdresse,
          codePostalLocataire: locataireCodePostal,
          villeLocataire: locataireVille,
          heureArriveePrevue: heureArrivee,
          heureDepartPrevu: heureDepart,
          dateLimitePaiement,
          optionsPresaisies: particularites,
          notesInternes: notes,
          nomGroupe,
          dejaMembreItemIds: Array.from(dejaMembreIds),
          categories: catsActives.map((c) => ({ tarifPersonneId: c.tarifId, nbPrevisionnel: c.nbPrevues })),
        })
        onEnregistre?.(modifie)
      } else {
        await sejourApi.create({
          ...saisie,
          telephoneLocataire: locataireTel || undefined,
          adresseLocataire: locataireAdresse || undefined,
          codePostalLocataire: locataireCodePostal || undefined,
          villeLocataire: locataireVille || undefined,
          heureArriveePrevue: heureArrivee || undefined,
          heureDepartPrevu: heureDepart || undefined,
          dateLimitePaiement: dateLimitePaiement || undefined,
          optionsPresaisies: particularites || undefined,
          nomGroupe: nomGroupe || undefined,
          dejaMembreItemIds: dejaMembreIds.size > 0 ? Array.from(dejaMembreIds) : undefined,
          categories: catsActives,
        })
        setSaveSuccess(true)
      }
    } catch (err) {
      console.error('Erreur enregistrement séjour:', err)
      setSaveError(messageRefus(err) ?? "Une erreur est survenue lors de l'enregistrement du séjour.")
    } finally {
      setSaving(false)
    }
  }

  if (loadError) return <ErrorBanner message={loadError} />
  // Rien à enregistrer tant que la réservation à modifier n'est pas relue en entier
  if (sejour && chargement) return <LoadingSpinner message="Chargement de la réservation..." />

  if (saveSuccess) {
    return (
      <div className={styles.dcard} style={{ textAlign: 'center', padding: 40 }}>
        <div style={{ fontSize: 48, marginBottom: 16 }} aria-hidden="true">✅</div>
        <h2
          ref={focaliser}
          tabIndex={-1}
          style={{
            margin: 0,
            fontFamily: 'Playfair Display, serif',
            fontSize: 22,
            fontWeight: 700,
            color: 'var(--forest)',
          }}
        >
          Séjour enregistré !
        </h2>
        <button
          className={styles.tnfBtn}
          style={{ marginTop: 20 }}
          onClick={() => setSaveSuccess(false)}
        >
          Créer un autre séjour
        </button>
      </div>
    )
  }

  return (
    <>
      {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}

      {/* Locataire & dates */}
      <div className={styles.dcard}>
        <h2 className={styles.dcardTitle}>Locataire &amp; dates</h2>

        {/* Autocomplete */}
        <div style={{ position: 'relative', marginBottom: 14 }}>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="search-locataire">
              Rechercher un locataire existant
            </label>
            <input
              id="search-locataire"
              className={styles.dformInput}
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Nom ou email..."
            />
          </div>
          <output className="sr-only">
            {searchResults.length > 0 ? `${searchResults.length} locataire(s) trouvé(s), dans la liste qui suit` : ''}
          </output>
          {searchResults.length > 0 && (
            <div
              style={{
                position: 'absolute',
                top: '100%',
                left: 0,
                right: 0,
                background: 'white',
                border: '1px solid var(--border)',
                borderRadius: 'var(--radius-sm)',
                zIndex: 10,
                boxShadow: 'var(--shadow-lg)',
              }}
            >
              {searchResults.map((l) => (
                <button
                  key={l.id}
                  type="button"
                  style={{
                    width: '100%',
                    padding: '10px 14px',
                    background: 'none',
                    border: 'none',
                    textAlign: 'left',
                    cursor: 'pointer',
                    borderBottom: '1px solid var(--border)',
                    fontSize: 14,
                  }}
                  onClick={() => handleSelectLocataire(l)}
                >
                  <strong>{l.nom}</strong> — {l.email}
                </button>
              ))}
            </div>
          )}
        </div>

        <div className={styles.formGrid}>
          <div className={styles.dformGroup}>
            <label className={`${styles.dformLabel} requis`} htmlFor="locataire-nom">Nom / organisation</label>
            <input id="locataire-nom" required className={styles.dformInput} type="text" value={locataireNom} onChange={(e) => setLocataireNom(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={`${styles.dformLabel} requis`} htmlFor="locataire-email">Email</label>
            <input id="locataire-email" required className={styles.dformInput} type="email" value={locataireEmail} onChange={(e) => setLocataireEmail(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="locataire-tel">Téléphone</label>
            <ChampNombre format="telephone" id="locataire-tel" className={styles.dformInput} value={locataireTel} onChange={setLocataireTel} />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="locataire-adresse">Adresse facturation</label>
            <input id="locataire-adresse" className={styles.dformInput} type="text" maxLength={500} autoComplete="off" value={locataireAdresse} onChange={(e) => setLocataireAdresse(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="locataire-code-postal">Code postal</label>
            <input id="locataire-code-postal" className={styles.dformInput} type="text" maxLength={10} autoComplete="off" value={locataireCodePostal} onChange={(e) => setLocataireCodePostal(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="locataire-ville">Ville</label>
            <input id="locataire-ville" className={styles.dformInput} type="text" maxLength={100} autoComplete="off" value={locataireVille} onChange={(e) => setLocataireVille(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={`${styles.dformLabel} requis`} htmlFor="date-arrivee">Arrivée</label>
            <input id="date-arrivee" required className={styles.dformInput} type="date" value={dateArrivee} onChange={(e) => setDateArrivee(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={`${styles.dformLabel} requis`} htmlFor="date-depart">Départ</label>
            <input id="date-depart" required className={styles.dformInput} type="date" value={dateDepart} onChange={(e) => setDateDepart(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="heure-arrivee"><span aria-hidden="true">🕐</span> Heure arrivée prévue</label>
            <input id="heure-arrivee" className={styles.dformInput} type="time" value={heureArrivee} onChange={(e) => setHeureArrivee(e.target.value)} />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="heure-depart"><span aria-hidden="true">🕐</span> Heure départ prévu</label>
            <input id="heure-depart" className={styles.dformInput} type="time" value={heureDepart} onChange={(e) => setHeureDepart(e.target.value)} />
          </div>
        </div>

        <AlerteChevauchement dateArrivee={dateArrivee} dateDepart={dateDepart} sejourId={sejour?.id} />

        {/* Objet et nom de groupe */}
        <div className={styles.formGrid}>
          <div className={styles.dformGroup}>
            <label className={`${styles.dformLabel} requis`} htmlFor="objet-sejour">
              Objet du séjour
            </label>
            <input
              id="objet-sejour"
              className={styles.dformInput}
              type="text"
              value={objetSejour}
              onChange={(e) => setObjetSejour(e.target.value)}
              placeholder="Ex : Anniversaire 40 ans, WE révisions bac..."
              required
            />
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="nom-groupe">Nom du groupe (facultatif)</label>
            <input
              id="nom-groupe"
              className={styles.dformInput}
              type="text"
              value={nomGroupe}
              onChange={(e) => setNomGroupe(e.target.value)}
              placeholder="Ex : Les Ramblers, Club Montagne Alsace..."
            />
          </div>
        </div>
      </div>

      {/* Catégories */}
      <div className={styles.dcard}>
        <h2 className={styles.dcardTitle}>
          Catégories de personnes &amp; tarifs
          <span style={{ fontSize: 12, color: 'var(--text-muted)', fontWeight: 400, fontFamily: 'Source Sans 3, sans-serif' }}>
            (définis par le Trésorier)
          </span>
        </h2>

        <div className={styles.tealBox}>
          <span aria-hidden="true">ℹ️</span> Cochez les catégories qui s'appliquent à ce séjour et indiquez les effectifs prévus.
          Le tarif « {NOM_TARIF_PRESENCE} » est toujours présent pour permettre au gardien de saisir des journées sans nuitée.
        </div>

        <figure className={styles.tableWrap} tabIndex={0}>
        <figcaption className="sr-only">Tableau défilable</figcaption>
          <table className={styles.table}>
          <caption className="sr-only">Catégories de personnes et tarifs</caption>
            <thead>
              <tr>
                <th scope="col" style={{ width: 32 }}><span className="sr-only">Catégorie retenue</span></th>
                <th scope="col">Catégorie</th>
                <th scope="col">Prix / pers / {aLaJournee ? 'jour' : 'nuit'}</th>
                <th scope="col">Effectif prévu</th>
                <th scope="col">Sous-total estimé ({aLaJournee ? 'journée' : `${nbNuits} nuits`})</th>
                <th scope="col" title="Catégorie utilisée comme tarif de référence pour le forfait minimum">Réf. forfait</th>
              </tr>
            </thead>
            <tbody>
              {tarifs.map((tarif, idx) => {
                const cat = categories[idx]
                if (!cat || (aLaJournee && !cat.isPresenceJournee)) return null
                const isPresence = cat.isPresenceJournee
                const prix = aLaJournee ? prixJournee : tarif.prixNuit
                const sousTot = cat.active && (nbNuits > 0 || aLaJournee)
                  ? cat.nbPrevues * prix * (isPresence ? 1 : nbNuits)
                  : null
                return (
                  <tr key={tarif.id} className={cat.active ? undefined : styles.ligneInactive}>
                    <td>
                      <label className="sr-only" htmlFor={`actif-${tarif.id}`}>Activer {tarif.nom}</label>
                      <input
                        type="checkbox"
                        checked={cat.active}
                        onChange={() => handleCategorieToggle(idx)}
                        disabled={isPresence}
                        style={{ width: 24, height: 24, accentColor: 'var(--forest)' }}
                        id={`actif-${tarif.id}`}
                        title={isPresence ? 'Ce tarif est toujours actif' : undefined}
                      />
                    </td>
                    <td>
                      <strong>{tarif.nom}</strong>
                      {isPresence && (
                        <span style={{ fontSize: 11, color: 'var(--text-muted)', marginLeft: 6 }}>
                          (présences uniquement, hors taxe de séjour)
                        </span>
                      )}
                    </td>
                    <td><span className={styles.priceCell}>{formatEuros(prix)}</span></td>
                    <td>
                      <NumberInput
                        value={cat.nbPrevues}
                        onChange={(n) => handleEffectifChange(idx, n)}
                        disabled={!cat.active}
                        libelle={`Effectif ${tarif.nom}`}
                        suffixeBoutons={`effectif ${tarif.nom}`}
                      />
                    </td>
                    <td style={{ fontWeight: 600, color: 'var(--forest)' }}>
                      {sousTot !== null && cat.nbPrevues > 0
                        ? `${cat.nbPrevues} × ${prix}${isPresence ? '' : ` × ${nbNuits}`} = ${formatEuros(sousTot)}`
                        : '—'}
                    </td>
                    <td style={{ textAlign: 'center' }}>
                      {!isPresence && (
                        <>
                        <label className="sr-only" htmlFor={`forfait-${tarif.id}`}>Référence forfait {tarif.nom}</label>
                        <input
                          type="radio"
                          name="tarifForfaitRef"
                          checked={tarifForfaitCategorieId === tarif.id}
                          onChange={() => setTarifForfaitCategorieId(tarif.id)}
                          disabled={!cat.active}
                          style={{ accentColor: 'var(--teal)', width: 24, height: 24 }}
                          id={`forfait-${tarif.id}`}
                        />
                        </>
                      )}
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </figure>

        <div className={styles.summaryRow}>
          <div className={styles.dformGroup}>
            <div className={styles.dformLabel} aria-hidden="true">Minimum total facturé</div>
            <NumberInput
              value={minCorrige ?? minPersonnes}
              min={1}
              onChange={(n) => setMinSaisi({ valeur: n, journee: aLaJournee })}
              onVide={() => setMinSaisi(null)}
              libelle="Minimum total facturé"
              suffixeBoutons="le minimum facturé"
            />
          </div>
          <div className={styles.summaryChip}>
            <div className={styles.summaryChipLabel}>Effectif total prévu</div>
            <div className={styles.summaryChipValue}>{totalEffectif}</div>
            <div className={styles.summaryChipSub}>
              {totalEffectif >= minPersonnes ? <>≥ minimum <span aria-hidden="true">✓</span></> : `< minimum (${minPersonnes})`}
            </div>
          </div>
          <div className={styles.summaryChip}>
            <div className={styles.summaryChipLabel}>Hébergement estimé</div>
            <div className={styles.summaryChipValue}>{formatEuros(estimHeberg)}</div>
            <div className={styles.summaryChipSub}>hors taxes &amp; énergies</div>
          </div>
        </div>
      </div>

      {/* Adhésion */}
      {adhesionItems.length > 0 && (
        <div className={styles.dcard}>
          <h2 className={styles.dcardTitle}>Carte de membre</h2>
          <div className={styles.tealBox}>
            <span aria-hidden="true">ℹ️</span> Si le groupe est déjà adhérent pour l'année civile, cochez cette case. La carte ne sera pas facturée.
          </div>
          {adhesionItems.map((item) => {
            const estDejaM = dejaMembreIds.has(item.id)
            return (
              <div key={item.id} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '8px 0' }}>
                <input
                  id={`deja-membre-${item.id}`}
                  type="checkbox"
                  checked={estDejaM}
                  onChange={() => toggleDejaM(item.id)}
                  style={{ width: 24, height: 24, accentColor: 'var(--forest)' }}
                />
                <label htmlFor={`deja-membre-${item.id}`} style={{ cursor: 'pointer', fontSize: 14 }}>
                  Groupe déjà membre pour l'année civile
                  <span style={{ color: 'var(--text-muted)', fontSize: 12, marginLeft: 8 }}>
                    ({item.designation} — {formatEuros(item.prixUnitaire)} / pers.)
                  </span>
                </label>
              </div>
            )
          })}
        </div>
      )}

      {/* Suppléments prévus */}
      {proposes.length > 0 && (
        <div className={styles.dcard}>
          <h2 className={styles.dcardTitle}>Suppléments prévus</h2>
          <div className={styles.tealBox}>
            <span aria-hidden="true">ℹ️</span> Indiquez les suppléments et quantités que le gardien retrouvera déjà saisis. Il pourra les modifier ou en ajouter d'autres.
          </div>
          {Object.entries(
            proposes.reduce<Record<string, ConfigItem[]>>((acc, item) => {
              const cat = item.categorie
              if (!acc[cat]) acc[cat] = []
              acc[cat].push(item)
              return acc
            }, {}),
          ).map(([cat, items]) => (
            <div key={cat} style={{ marginTop: 10 }}>
              <div style={{ fontSize: 11, fontWeight: 600, textTransform: 'uppercase', color: 'var(--text-muted)', marginBottom: 6 }}>
                {cat}
              </div>
              {items.map((item) => {
                const quantite = quantites[item.id] ?? 0
                const detail = (
                  <>
                    {item.designation}
                    <span style={{ color: 'var(--text-muted)', fontSize: 12, marginLeft: 8 }}>
                      {formatEuros(item.prixUnitaire)} / {item.unite === 'SEJOUR' ? 'séjour' : 'unité'}
                    </span>
                  </>
                )
                return (
                  <div key={item.id} style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 12, padding: '6px 0' }}>
                    {item.unite === 'SEJOUR' ? (
                      <>
                        <input
                          id={`presel-${item.id}`}
                          type="checkbox"
                          checked={quantite > 0}
                          onChange={() => definirQuantite(item.id, quantite > 0 ? 0 : 1)}
                          style={{ width: 24, height: 24, accentColor: 'var(--teal)' }}
                        />
                        <label htmlFor={`presel-${item.id}`} style={{ cursor: 'pointer', fontSize: 13 }}>{detail}</label>
                      </>
                    ) : (
                      <>
                        <NumberInput value={quantite} onChange={(n) => definirQuantite(item.id, n)} libelle={item.designation} />
                        <span style={{ fontSize: 13 }}>{detail}</span>
                      </>
                    )}
                  </div>
                )
              })}
            </div>
          ))}
        </div>
      )}

      {/* Paiement */}
      <div className={styles.dcard}>
        <h2 className={styles.dcardTitle}>Conditions de paiement</h2>
        <div className={`${styles.formGrid} ${styles.cols3}`}>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="mode-paiement">Mode de paiement</label>
            <select
              id="mode-paiement"
              className={styles.dformInput}
              value={modePaiement}
              onChange={(e) => setModePaiement(e.target.value as ModePaiement)}
            >
              <option value="CHEQUE">Chèque</option>
              <option value="VIREMENT">Virement bancaire</option>
            </select>
          </div>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="date-limite">Date limite paiement</label>
            <input
              id="date-limite"
              className={styles.dformInput}
              type="date"
              value={dateLimitePaiement}
              onChange={(e) => setDateLimitePaiement(e.target.value)}
            />
          </div>
          <div className={styles.dformGroup}>
            <div className={styles.dformLabel}>IBAN (si virement)</div>
            <div className={styles.ibanBox}>
              <span className={styles.ibanVal}>FR76 3000…</span>
            </div>
          </div>
        </div>
        <div style={{ marginTop: 14 }}>
          <div className={styles.dformGroup}>
            <label className={styles.dformLabel} htmlFor="particularites">Particularités</label>
            <textarea
              id="particularites"
              className={styles.dformInput}
              rows={2}
              value={particularites}
              onChange={(e) => setParticularites(e.target.value)}
              placeholder="Ex: Linge de maison inclus, animaux autorisés"
            />
          </div>
          {sejour && (
            <div className={styles.dformGroup}>
              <label className={styles.dformLabel} htmlFor="notes">Notes internes</label>
              <textarea id="notes" className={styles.dformInput} rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
            </div>
          )}
        </div>
        <div className={styles.formActions}>
          <button
            type="button"
            className="btn-secondary"
            style={{ width: 'auto', padding: '10px 20px' }}
            onClick={onAnnuler ?? (() => {
              setLocataireNom('')
              setLocataireEmail('')
              setDateArrivee('')
              setMinSaisi(null)
              setHeureArrivee(null)
              setHeureDepart(null)
              setDateDepart('')
              setObjetSejour('')
              setNomGroupe('')
              setDejaMembreIds(new Set())
              setQuantites({})
            })}
          >
            Annuler
          </button>
          <button
            type="button"
            className="btn-primary"
            style={{ width: 'auto', padding: '10px 24px' }}
            onClick={handleSubmit}
            disabled={saving || !locataireNom || !locataireEmail || !dateArrivee || !dateDepart || !objetSejour}
          >
            {saving ? 'Enregistrement...' : sejour ? 'Enregistrer les modifications' : 'Enregistrer le séjour'}
          </button>
        </div>
      </div>
    </>
  )
}
