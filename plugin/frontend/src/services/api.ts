import type {
  CoordonneesLocataire, Acompte, DocumentHistorique,
  Sejour,
  Gardien,
  Creneau,
  ReservationGarde,
  SejourCategorie,
  LigneSejour,
  Facture,
  Paiement,
  TarifPersonne,
  ConfigItem,
  ConfigSiteEntry,
  Locataire,
  PagedResponse,
  CreateSejourRequest,
  StatistiquesSejours, TableauBord,
  UpdateSejourRequest,
  SupplementPrevu,
  PatchPersonnesRequest,
  EffectifCategorie,
  AddSupplementRequest,
  CreatePaiementRequest,
  ModePaiement,
  Checklist,
  Reservation,
  ChecklistsSejour,
  TypeChecklistItem,
  CompteRenduSejour,
  PieceCategorie,
  SaisieTravail,
  StatutReponse,
  Travail,
  TravailDetail, PeriodeIndisponible, MotifCorrection, EtatPaiementCarte, LienPaiementCarte, ObjetPaiementCarte } from '../types'

function apiBase(): string {
  return window.locagestConfig?.apiBase ?? '/wp-json/locagest/v1'
}

function authToken(): string | null {
  return window.locagestConfig?.token ?? null
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const headers: Record<string, string> = { 'Content-Type': 'application/json' }
  const token = authToken()
  if (token) headers['Authorization'] = `Bearer ${token}`

  const response = await fetch(`${apiBase()}${path}`, {
    method,
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })

  if (!response.ok) {
    const errorText = await response.text().catch(() => response.statusText)
    throw new ApiError(response.status, errorText)
  }

  if (response.status === 204) return undefined as T

  return response.json() as Promise<T>
}

/** Envoi multipart : le navigateur fixe lui-même le Content-Type. */
async function envoyer<T>(path: string, form: FormData): Promise<T> {
  const token = authToken()
  const response = await fetch(`${apiBase()}${path}`, {
    method: 'POST',
    headers: token ? { Authorization: `Bearer ${token}` } : {},
    body: form,
  })
  if (!response.ok) {
    throw new ApiError(response.status, await response.text().catch(() => response.statusText))
  }
  if (response.status === 204) return undefined as T
  return response.json() as Promise<T>
}

async function envoyerPhotos(path: string, images: Blob[]): Promise<void> {
  const form = new FormData()
  images.forEach((image, i) => form.append('photo[]', image, image instanceof File ? image.name : `photo-${i + 1}.jpg`))
  await envoyer(path, form)
}

export class EnvoiPartielError extends Error {}

/**
 * Une photo par requête : PHP limite le nombre et le poids des fichiers d'un même envoi.
 * Toutes sont tentées ; renvoie les erreurs.
 */
async function envoyerUneAUne(path: string, images: Blob[], suivi?: (traitees: number) => void) {
  const echecs: unknown[] = []
  for (const [i, image] of images.entries()) {
    await envoyerPhotos(path, [image]).catch((err: unknown) => { echecs.push(err) })
    suivi?.(i + 1)
  }
  return echecs
}

async function ajouterUneAUne(path: string, images: Blob[]): Promise<void> {
  const echecs = await envoyerUneAUne(path, images)
  if (echecs.length === 0) return
  if (echecs.length === images.length) throw echecs[0]
  throw new EnvoiPartielError(`${echecs.length} photo(s) sur ${images.length} non envoyée(s) : ajoutez seulement celles qui manquent.`)
}

export class ApiError extends Error {
  constructor(public readonly status: number, message: string) {
    super(message)
    this.name = 'ApiError'
  }
}

/** Motif d'un refus métier (400), renvoyé par l'API en JSON `{ message }`. */
export function messageRefus(err: unknown, statuts: number[] = [400]): string | null {
  if (!(err instanceof ApiError) || !statuts.includes(err.status)) return null
  try {
    return (JSON.parse(err.message) as { message?: string }).message ?? null
  } catch {
    return null
  }
}

// ── Mappers WP (snake_case) → TS (camelCase) ─────────────────────────────────

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapSejourCategorie(c: any): SejourCategorie {
  return {
    id:         String(c.id),
    tarifPersonneId: c.tarif_personne_id != null ? String(c.tarif_personne_id) : undefined,
    nom:        c.nom_snapshot ?? c.nom,
    prixNuit:   Number(c.prix_nuit_snapshot ?? c.prix_nuit ?? 0),
    nbPrevues:  Number(c.nb_previsionnel ?? c.nb_prevues ?? 0),
    nbReelles:  c.nb_reelles != null ? Number(c.nb_reelles) : null,
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const mapGardien = (g: any): Gardien => ({ id: String(g.id), nom: g.nom, ...(g.arrivee && { arrivee: g.arrivee, depart: g.depart }) })

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const mapProposition = (p: any) => ({ nom: p.nom, couvreArrivee: Boolean(p.couvre_arrivee), couvreDepart: Boolean(p.couvre_depart) })

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapSejour(s: any): Sejour {
  return {
    id:                    String(s.id),
    statut:                s.statut,
    nomLocataire:          s.locataire_nom_snapshot ?? s.nom_locataire ?? '',
    emailLocataire:        s.locataire_email_snapshot ?? s.email_locataire ?? '',
    telephoneLocataire:    s.locataire_telephone_snapshot ?? s.telephone_locataire,
    dateArrivee:           s.date_debut ?? s.date_arrivee,
    dateDepart:            s.date_fin ?? s.date_depart,
    nbNuits:               Number(s.nb_nuits ?? 1),
    heureArriveePrevue:    s.heure_arrivee_prevue,
    heureDepartPrevu:      s.heure_depart_prevu,
    heureArriveeReelle:    s.heure_arrivee_reelle ?? null,
    heureDepartReel:       s.heure_depart_reel ?? null,
    nbAdultes:             s.nb_adultes != null ? Number(s.nb_adultes) : null,
    nbEnfants:             s.nb_enfants != null ? Number(s.nb_enfants) : null,
    effectifs:             mapEffectifs(s.effectifs),
    minPersonnesTotal:     Number(s.min_personnes_total ?? 40),
    factureEnCorrection:   s.facture_en_correction ?? null,
    factureActive:         s.facture_active ?? null,
    factureStatut:         s.facture_statut ?? null,
    bonNumero:             s.bon_numero ?? null,
    annuleNonConfirme:     Boolean(Number(s.annule_non_confirme ?? 0)),
    tarifForfaitCategorieId: s.tarif_forfait_categorie_id != null ? String(s.tarif_forfait_categorie_id) : null,
    modePaiement:          s.mode_paiement,
    dateLimitePaiement:    s.date_limite_paiement ?? null,
    optionsPresaisies:     s.options_presaisies ?? null,
    notesInternes:         s.notes ?? null,
    objetSejour:           s.objet_sejour ?? null,
    nomGroupe:             s.nom_groupe ?? null,
    adresseLocataire:      s.locataire_adresse_snapshot ?? null,
    codePostalLocataire:   s.locataire_code_postal_snapshot ?? null,
    villeLocataire:        s.locataire_ville_snapshot ?? null,
    categories:            (s.categories ?? []).map(mapSejourCategorie),
    ...(s.gardiens && {
      gardiens:     s.gardiens.map(mapGardien),
      deGarde:      Boolean(s.de_garde),
      prenable:     Boolean(s.prenable),
      manques:      s.manques ?? { arrivee: false, depart: false },
      propositions: (s.propositions ?? []).map(mapProposition),
    }),
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapLigne(l: any): LigneSejour {
  const wpType = l.type_ligne ?? l.typeLigne
  const typeLigne = wpType === 'TAXE' ? 'TAXE_SEJOUR' : wpType
  return {
    id:           String(l.id),
    typeLigne,
    designation:  l.libelle ?? l.designation ?? '',
    quantite:     Number(l.quantite ?? 1),
    prixUnitaire: Number(l.prix_unitaire ?? 0),
    montant:      Number(l.prix_total ?? l.montant ?? 0),
    configItemId: l.config_item_id != null ? String(l.config_item_id) : null,
    saisiPar:     l.saisi_par ?? null,
    createdAt:    l.created_at,
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapFacture(f: any): Facture {
  return {
    id:                  String(f.id),
    sejourId:            String(f.sejour_id ?? f.sejourId),
    numero:              f.numero ?? '',
    statut:              f.statut,
    solde:               Number(f.solde ?? 0),
    correctionOuverte:   !!f.correction_ouverte,
    annuleeParAvoir:     !!f.annulee_par_avoir,
    correctionTardive:   !!f.correction_tardive,
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    documents:           (f.documents ?? []).map((d: any) => ({
      id:           String(d.id),
      numero:       d.numero,
      type:         d.type,
      statut:       d.statut,
      montantTotal: Number(d.montant_total),
      dateEmission: d.date_emission,
      pdfUrl:       d.pdf_url ?? null,
    })),
    dateGeneration:      f.date_generation ?? f.dateGeneration,
    dateEcheance:        f.date_echeance ?? null,
    siretSnapshot:       f.siret_snapshot ?? null,
    telephoneSnapshot:   f.telephone_snapshot ?? null,
    montantHebergement:  Number(f.montant_hebergement ?? f.montantHebergement ?? 0),
    montantEnergie:      Number(f.montant_energie ?? f.montantEnergie ?? 0),
    montantTaxe:         Number(f.montant_taxe ?? f.montantTaxe ?? 0),
    montantSupplements:  Number(f.montant_supplements ?? f.montantSupplements ?? 0),
    montantTotal:        Number(f.montant_total ?? f.montantTotal ?? 0),
    emailEnvoye:         Boolean(f.email_envoye ?? f.emailEnvoye ?? false),
    pdfUrl:              f.pdf_url ?? f.pdfUrl ?? null,
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapPaiement(p: any): Paiement {
  return {
    id:              String(p.id),
    type:            p.type,
    montant:         Number(p.montant),
    mode:            p.mode,
    dateEncaissement: p.date_paiement ?? p.dateEncaissement ?? '',
    numeroCheque:    p.reference ?? p.numeroCheque ?? null,
    banqueEmettrice: p.banque_emettrice ?? p.banqueEmettrice ?? null,
    nbPhotos:        Number(p.nb_photos ?? 0),
    enregistrePar:   p.enregistre_par ?? undefined,
    createdAt:       p.created_at,
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapTarif(t: any): TarifPersonne {
  return {
    id:          String(t.id),
    nom:         t.nom,
    prixNuit:    Number(t.prix_nuit ?? t.prixNuit ?? 0),
    description: t.description,
    actif:       Number(t.actif) === 1,
    ordre:       Number(t.ordre ?? 0),
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapConfigItem(i: any): ConfigItem {
  return {
    id:           String(i.id),
    designation:  i.libelle ?? i.designation ?? '',
    categorie:    i.categorie ?? '',
    prixUnitaire: Number(i.prix_unitaire ?? i.prixUnitaire ?? 0),
    unite:        i.unite,
    actif:        Number(i.actif) === 1,
    obligatoire:  Number(i.obligatoire) === 1,
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapPagedResponse<W, T>(data: any, mapper: (item: W) => T): PagedResponse<T> {
  // Supporte le format WP {items, total, page, size} et l'ancien format Java {content, totalElements, ...}
  if (data.items !== undefined) {
    return {
      content:       (data.items as W[]).map(mapper),
      totalElements: Number(data.total),
      totalPages:    Math.ceil(Number(data.total) / Number(data.size || 1)),
      page:          Number(data.page),
      size:          Number(data.size),
    }
  }
  return {
    content:       (data.content as W[]).map(mapper),
    totalElements: Number(data.totalElements),
    totalPages:    Number(data.totalPages),
    page:          Number(data.page),
    size:          Number(data.size),
  }
}

// ── Mappers TS → WP (requêtes) ────────────────────────────────────────────────

const toWPSupplements = (supplements: SupplementPrevu[]) =>
  supplements.map((s) => ({ config_item_id: Number(s.configItemId), quantite: s.quantite }))

function toWPCreateSejour(data: CreateSejourRequest): Record<string, unknown> {
  return {
    locataire: {
      nom:       data.nomLocataire,
      email:     data.emailLocataire,
      telephone: data.telephoneLocataire,
      adresse:   data.adresseLocataire,
      code_postal: data.codePostalLocataire,
      ville:     data.villeLocataire,
    },
    date_debut:              data.dateArrivee,
    date_fin:                data.dateDepart,
    heure_arrivee_prevue:    data.heureArriveePrevue,
    heure_depart_prevu:      data.heureDepartPrevu,
    min_personnes_total:     data.minPersonnesTotal,
    mode_paiement:           data.modePaiement,
    date_limite_paiement:    data.dateLimitePaiement,
    options_presaisies:      data.optionsPresaisies,
    notes:                   data.notesInternes,
    objet_sejour:            data.objetSejour,
    nom_groupe:              data.nomGroupe ?? '',
    deja_membre_item_ids:    data.dejaMembreItemIds?.map(Number) ?? [],
    supplements:             toWPSupplements(data.supplements ?? []),
    tarif_forfait_categorie_id: data.tarifForfaitCategorieId ? Number(data.tarifForfaitCategorieId) : null,
    categories:              data.categories.map((c) => ({
      tarif_personne_id: Number(c.tarifId),
      nb_previsionnel:   c.nbPrevues,
    })),
  }
}

function toWPUpdateSejour(data: UpdateSejourRequest): Record<string, unknown> {
  const out: Record<string, unknown> = {}
  if (data.nomLocataire !== undefined || data.emailLocataire !== undefined) {
    out.locataire = {
      nom:       data.nomLocataire,
      email:     data.emailLocataire,
      telephone: data.telephoneLocataire,
      adresse:   data.adresseLocataire,
      code_postal: data.codePostalLocataire,
      ville:     data.villeLocataire,
    }
  }
  if (data.dateArrivee)    out.date_debut            = data.dateArrivee
  if (data.dateDepart)     out.date_fin              = data.dateDepart
  if (data.heureArriveePrevue !== undefined) out.heure_arrivee_prevue = data.heureArriveePrevue
  if (data.heureDepartPrevu !== undefined)   out.heure_depart_prevu   = data.heureDepartPrevu
  if (data.minPersonnesTotal !== undefined)  out.min_personnes_total  = data.minPersonnesTotal
  if (data.notesInternes !== undefined)      out.notes                = data.notesInternes
  if (data.objetSejour !== undefined)        out.objet_sejour         = data.objetSejour
  if (data.nomGroupe !== undefined)          out.nom_groupe           = data.nomGroupe
  if (data.modePaiement !== undefined)       out.mode_paiement        = data.modePaiement
  if (data.dateLimitePaiement !== undefined) out.date_limite_paiement = data.dateLimitePaiement
  if (data.optionsPresaisies !== undefined)  out.options_presaisies   = data.optionsPresaisies
  if (data.tarifForfaitCategorieId !== undefined) out.tarif_forfait_categorie_id = Number(data.tarifForfaitCategorieId)
  if (data.dejaMembreItemIds !== undefined)       out.deja_membre_item_ids       = data.dejaMembreItemIds.map(Number)
  if (data.supplements !== undefined)             out.supplements                = toWPSupplements(data.supplements)
  if (data.categories) {
    out.categories = data.categories.map((c) => ({
      tarif_personne_id: Number(c.tarifPersonneId),
      nb_previsionnel:   c.nbPrevisionnel,
    }))
  }
  return out
}

function toWPPatchPersonnes(data: PatchPersonnesRequest): Record<string, unknown> {
  const categories = (lignes: EffectifCategorie[]) =>
    lignes.map((c) => ({ id: Number(c.categorieId), nb: c.nb }))
  return {
    nuits: data.nuits.map((n) => ({
      date:       n.date,
      nb_adultes: n.nbAdultes,
      nb_enfants: n.nbEnfants,
      categories: categories(n.categories),
    })),
    journees: data.journees.map((j) => ({ date: j.date, categories: categories(j.categories) })),
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapEffectifs(e: any): PatchPersonnesRequest | null {
  if (!e) return null
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const categories = (lignes: any[] = []) =>
    lignes.map((c) => ({ categorieId: String(c.id), nb: Number(c.nb) }))
  return {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    nuits: (e.nuits ?? []).map((n: any) => ({
      date:       n.date,
      nbAdultes:  Number(n.nb_adultes),
      nbEnfants:  Number(n.nb_enfants),
      categories: categories(n.categories),
    })),
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    journees: (e.journees ?? []).map((j: any) => ({ date: j.date, categories: categories(j.categories) })),
  }
}

function toWPAddSupplement(data: AddSupplementRequest): Record<string, unknown> {
  if (data.configItemId) {
    return {
      type:           'SUPPLEMENT',
      config_item_id: Number(data.configItemId),
      quantite:       data.quantite,
    }
  }
  return {
    type:         'LIBRE',
    libelle:      data.designation,
    prix_unitaire: data.prixUnitaire,
    quantite:     data.quantite,
  }
}

function toWPCreatePaiement(data: CreatePaiementRequest): Record<string, unknown> {
  return {
    montant:       data.montant,
    mode:          data.mode,
    reference:     data.numeroCheque,
    date_paiement: data.dateEncaissement,
    banque_emettrice: data.banqueEmettrice,
  }
}

function toWPTarif(data: Omit<TarifPersonne, 'id'> | Partial<TarifPersonne>): Record<string, unknown> {
  return {
    nom:        (data as TarifPersonne).nom,
    prix_nuit:  (data as TarifPersonne).prixNuit,
    description: (data as TarifPersonne).description,
    actif:      (data as TarifPersonne).actif,
    ordre:      (data as TarifPersonne).ordre,
  }
}

function toWPItem(data: Omit<ConfigItem, 'id'> | Partial<ConfigItem>): Record<string, unknown> {
  return {
    libelle:       (data as ConfigItem).designation,
    categorie:     (data as ConfigItem).categorie,
    prix_unitaire: (data as ConfigItem).prixUnitaire,
    unite:         (data as ConfigItem).unite,
    actif:         (data as ConfigItem).actif,
  }
}

// ── API Séjours ───────────────────────────────────────────────────────────────

export const sejourApi = {
  /** Minimums facturés proposés à la création (réglés par le trésorier). */
  getMinimums: async () => {
    const m = await request<{ min_personnes_defaut: number; min_personnes_journee: number; prix_journee_seule: number }>('GET', '/sejours/minimums')
    return { nuit: m.min_personnes_defaut, journee: m.min_personnes_journee, prixJournee: m.prix_journee_seule }
  },

  getStatistiques: () => request<StatistiquesSejours>('GET', '/sejours/statistiques'),

  /** Séjours occupant déjà tout ou partie de ces dates */
  getChevauchements: async (dateArrivee: string, dateDepart: string, exclure?: string) => {
    const params = new URLSearchParams({ date_debut: dateArrivee, date_fin: dateDepart })
    if (exclure) params.set('exclure', exclure)
    return (await request<unknown[]>('GET', `/sejours/chevauchements?${params}`)).map(mapSejour)
  },

  getCurrent: async () =>
    mapSejour(await request<unknown>('GET', '/sejours/current')),

  getById: async (id: string) =>
    mapSejour(await request<unknown>('GET', `/sejours/${id}`)),

  list: async (statut?: string, page = 0, size = 20, options?: { actif?: boolean; sort?: 'asc' | 'desc'; q?: string; date?: string }) => {
    const params = new URLSearchParams()
    if (statut) params.set('statut', statut)
    params.set('page', String(page))
    params.set('size', String(size))
    if (options?.actif) params.set('actif', '1')
    if (options?.sort) params.set('sort', options.sort)
    if (options?.q) params.set('q', options.q)
    if (options?.date) params.set('date', options.date)
    const data = await request<unknown>('GET', `/sejours?${params}`)
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    return mapPagedResponse<any, Sejour>(data, mapSejour)
  },

  create: async (data: CreateSejourRequest) =>
    mapSejour(await request<unknown>('POST', '/sejours', toWPCreateSejour(data))),

  update: async (id: string, data: UpdateSejourRequest) =>
    mapSejour(await request<unknown>('PUT', `/sejours/${id}`, toWPUpdateSejour(data))),

  patchPersonnes: (id: string, data: PatchPersonnesRequest) =>
    request<void>('PATCH', `/sejours/${id}/personnes`, toWPPatchPersonnes(data)),

  patchHoraires: (id: string, data: { heureArriveeReelle?: string; heureDepartReel?: string }) =>
    request<void>('PATCH', `/sejours/${id}/horaires`, {
      heure_arrivee_reelle: data.heureArriveeReelle,
      heure_depart_reel:    data.heureDepartReel,
    }),

  addSupplement: async (id: string, data: AddSupplementRequest) =>
    mapLigne(await request<unknown>('POST', `/sejours/${id}/supplements`, toWPAddSupplement(data))),

  annuler: (id: string, data: { facturation: 'SANS_FRAIS' | 'ACOMPTE' | 'BASE'; avecEnergie: boolean; envoyerEmail: boolean }) =>
    request<unknown>('POST', `/sejours/${id}/annuler`, {
      facturation: data.facturation,
      avec_energie: data.avecEnergie,
      envoyer_email: data.envoyerEmail,
    }),

  removeSupplement: (id: string, ligneId: string) =>
    request<void>('DELETE', `/sejours/${id}/supplements/${ligneId}`),

  getLignes: async (id: string) => {
    const data = await request<unknown[]>('GET', `/sejours/${id}/lignes`)
    return data.map(mapLigne)
  },

  /** Établit la facture, ou le document qui la corrige. Le motif ne sert que pour une facture payée. */
  generateFacture: async (id: string, envoyerEmail = false, motif?: MotifCorrection, locataire?: { nom?: string; adresse?: string }) =>
    mapFacture(await request<unknown>('POST', `/sejours/${id}/facture`, { envoyer_email: envoyerEmail, motif, locataire })),

  /** Sans montant : tout le solde, la facture devient payée. La photo est exigée pour un chèque. */
  reglerFacture: async (id: string, data: { mode: ModePaiement; montant?: number; reference?: string; photos?: Blob[] }) => {
    const form = new FormData()
    form.append('mode', data.mode)
    if (data.montant !== undefined) form.append('montant', data.montant.toFixed(2))
    if (data.reference) form.append('reference', data.reference)
    data.photos?.forEach((file) => form.append('photo[]', file))
    return mapFacture(await envoyer<unknown>(`/sejours/${id}/facture/regler`, form))
  },

  patchCoordonnees: async (id: string, { codePostal, ...coordonnees }: CoordonneesLocataire) => {
    await request<unknown>('PATCH', `/sejours/${id}/coordonnees`, { ...coordonnees, code_postal: codePostal })
  },

  getFacture: async (id: string) =>
    mapFacture(await request<unknown>('GET', `/sejours/${id}/facture`)),

  renvoyerFacture: (id: string) =>
    request<void>('POST', `/sejours/${id}/facture/renvoyer`),

  /** Déverrouille la saisie ; la facture reste valable tant qu'aucun document ne la corrige. */
  ouvrirCorrection: (id: string) =>
    request<void>('POST', `/sejours/${id}/facture/correction`),

  abandonnerCorrection: (id: string) =>
    request<void>('DELETE', `/sejours/${id}/facture/correction`),

  rembourserAvoir: (id: string, avoirId: string, data: { mode: ModePaiement; date: string; reference?: string }) =>
    request<void>('POST', `/sejours/${id}/facture/avoirs/${avoirId}/rembourser`,
      { mode: data.mode, date_paiement: data.date, reference: data.reference }),

  addPaiement: async (id: string, data: CreatePaiementRequest) =>
    mapPaiement(await request<unknown>('POST', `/sejours/${id}/paiements`, toWPCreatePaiement(data))),

  /** Liens temporaires vers les photos de chèque d'un paiement. */
  getPhotosCheque: async (id: string, paiementId: string) =>
    (await request<{ photos: string[] }>('GET', `/sejours/${id}/paiements/${paiementId}/photo`)).photos,

  getPaiements: async (id: string) => {
    const data = await request<unknown[]>('GET', `/sejours/${id}/paiements`)
    return data.map(mapPaiement)
  },

  uploadPhotoCheque: (sejourId: string, paiementId: string, files: File[]) =>
    envoyerPhotos(`/sejours/${sejourId}/paiements/${paiementId}/photo`, files),
}

// ── API Locataires ────────────────────────────────────────────────────────────

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapLocataire(l: any): Locataire {
  return {
    id:        String(l.id),
    nom:       l.nom,
    email:     l.email,
    telephone: l.telephone,
    adresse:   l.adresse,
    codePostal: l.code_postal,
    ville:     l.ville,
    createdAt: l.created_at,
  }
}

export const signalementApi = {
  creer: (data: { etapes: string; constate: string; attendu: string; page: string; confirmation: boolean }) =>
    request<{ numero: number }>('POST', '/signalements', data),
}

export const locataireApi = {
  search: async (q: string) => {
    const data = await request<unknown[]>('GET', `/locataires?q=${encodeURIComponent(q)}`)
    return data.map(mapLocataire)
  },
}

// ── API Administration ────────────────────────────────────────────────────────

export const adminApi = {
  getTarifs: async () => {
    const data = await request<unknown[]>('GET', '/admin/tarifs')
    return data.map(mapTarif)
  },

  createTarif: async (data: Omit<TarifPersonne, 'id'>) =>
    mapTarif(await request<unknown>('POST', '/admin/tarifs', toWPTarif(data))),

  updateTarif: async (id: string, data: Partial<TarifPersonne>) =>
    mapTarif(await request<unknown>('PUT', `/admin/tarifs/${id}`, toWPTarif(data))),

  deleteTarif: (id: string) =>
    request<void>('DELETE', `/admin/tarifs/${id}`),

  getItems: async () => {
    const data = await request<unknown[]>('GET', '/admin/items')
    return data.map(mapConfigItem)
  },

  createItem: async (data: Omit<ConfigItem, 'id'>) =>
    mapConfigItem(await request<unknown>('POST', '/admin/items', toWPItem(data))),

  updateItem: async (id: string, data: Partial<ConfigItem>) =>
    mapConfigItem(await request<unknown>('PUT', `/admin/items/${id}`, toWPItem(data))),

  deleteItem: (id: string) =>
    request<void>('DELETE', `/admin/items/${id}`),

  getConfig: () =>
    request<ConfigSiteEntry[]>('GET', '/admin/config'),

  patchConfig: (entries: { cle: string; valeur: string }[]) =>
    request<void>('PATCH', '/admin/config', { entries }),
}

// ── API Checklists ────────────────────────────────────────────────────────────

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapChecklist(c: any): Checklist {
  return {
    id:  String(c.id),
    nom: c.nom,
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    items: (c.items ?? []).map((i: any) => ({
      id:        String(i.id),
      libelle:   i.libelle,
      type:      i.type,
      aide:      i.aide ?? '',
      valeur:    i.valeur ?? '',
      nbSaisies: Number(i.nb_saisies ?? 0),
    })),
  }
}

export const tableauBordApi = {
  get: () => request<TableauBord>('GET', '/tableau-de-bord'),
}

export const checklistApi = {
  getBySejour: async (sejourId: string): Promise<ChecklistsSejour> => {
    const data = await request<{ modifiable: boolean; peut_prendre?: boolean; liable?: boolean; checklists: unknown[] }>('GET', `/sejours/${sejourId}/checklists`)
    return { modifiable: data.modifiable, peutPrendre: Boolean(data.peut_prendre), liable: data.liable !== false, checklists: data.checklists.map(mapChecklist) }
  },

  saisir: (sejourId: string, itemId: string, valeur: string) =>
    request<void>('PUT', `/sejours/${sejourId}/checklists/items/${itemId}`, { valeur }),

  lister: async () => (await request<unknown[]>('GET', '/admin/checklists')).map(mapChecklist),

  creerListe: (nom: string) => request<void>('POST', '/admin/checklists', { nom }),
  renommerListe: (id: string, nom: string) => request<void>('PUT', `/admin/checklists/${id}`, { nom }),
  supprimerListe: (id: string, force: boolean) =>
    request<void>('DELETE', `/admin/checklists/${id}${force ? '?force=1' : ''}`),
  ordonnerListes: (ids: string[]) => request<void>('PUT', '/admin/checklists/ordre', { ids: ids.map(Number) }),

  creerItem: (checklistId: string, libelle: string, type: TypeChecklistItem) =>
    request<void>('POST', `/admin/checklists/${checklistId}/items`, { libelle, type }),
  modifierItem: (id: string, libelle: string, type: TypeChecklistItem, aide: string) =>
    request<void>('PUT', `/admin/checklists/items/${id}`, { libelle, type, aide }),
  supprimerItem: (id: string, force: boolean) =>
    request<void>('DELETE', `/admin/checklists/items/${id}${force ? '?force=1' : ''}`),
  ordonnerItems: (ids: string[]) => request<void>('PUT', '/admin/checklists/items/ordre', { ids: ids.map(Number) }),
}

// ── API Réservation ───────────────────────────────────────────────────────────

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapReservation(r: any): Reservation {
  return {
    acompteDefaut: Number(r.acompte_defaut),
    acompte:       Number(r.acompte),
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    bons: (r.bons ?? []).map((b: any) => ({
      numero:         b.numero,
      dateGeneration: b.date_generation,
      montantAcompte: Number(b.montant_acompte),
      valide:         Boolean(b.valide),
      pdfUrl:         b.pdf_url,
    })),
  }
}

export const reservationApi = {
  get: async (sejourId: string) =>
    mapReservation(await request<unknown>('GET', `/sejours/${sejourId}/bons`)),

  /** @param acompte montant choisi ; absent = montant retenu ou proposé */
  generer: async (sejourId: string, acompte?: number) =>
    mapReservation(await request<unknown>('POST', `/sejours/${sejourId}/bons`, { montant_acompte: acompte })),

  confirmer: (sejourId: string) => request<void>('POST', `/sejours/${sejourId}/confirmer`),
}

// ── API Compte-rendu de séjour ────────────────────────────────────────────────

const mapPhoto = (p: { id: number; url: string }) => ({ id: String(p.id), url: p.url })

export const compteRenduApi = {
  get: async (sejourId: string): Promise<CompteRenduSejour> => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const d = await request<any>('GET', `/sejours/${sejourId}/compte-rendu`)
    return {
      modifiable:  d.modifiable,
      peutPrendre: Boolean(d.peut_prendre),
      commentaire: d.commentaire,
      auteur:      d.auteur,
      nbNuitees:   d.nb_nuitees,
      photos:      d.photos.map(mapPhoto),
      checklists:  d.checklists.map(mapChecklist),
      version:     d.version ?? null,
    }
  },

  /** Renvoie la nouvelle version ; 409 si un autre gardien a écrit entre-temps. */
  enregistrer: async (sejourId: string, commentaire: string, version: number | null) =>
    (await request<{ version: number }>('PUT', `/sejours/${sejourId}/compte-rendu`, { commentaire, version })).version,

  ajouterPhotos: (sejourId: string, images: Blob[]) =>
    ajouterUneAUne(`/sejours/${sejourId}/compte-rendu/photos`, images),

  supprimerPhoto: (sejourId: string, photoId: string) =>
    request<void>('DELETE', `/sejours/${sejourId}/compte-rendu/photos/${photoId}`),
}

// ── API Travaux ───────────────────────────────────────────────────────────────

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapTravail(t: any): Travail {
  return {
    id:            String(t.id),
    titre:         t.titre,
    pieceId:       String(t.piece_id),
    piece:         t.piece,
    categorie:     t.categorie,
    precisionLieu: t.precision_lieu,
    description:   t.description,
    urgent:        t.urgent,
    sejourId:      t.sejour_id === null ? null : String(t.sejour_id),
    statut:        t.statut,
    auteur:        t.auteur,
    date:          t.date,
    nbReponses:    t.nb_reponses,
    derniereActivite: t.derniere_activite,
  }
}

const toWPTravail = (s: SaisieTravail) => ({
  titre:          s.titre,
  piece_id:       Number(s.pieceId),
  precision_lieu: s.precisionLieu,
  description:    s.description,
  urgent:         s.urgent,
  sejour_id:      s.sejourId === null ? null : Number(s.sejourId),
})

export const travailApi = {
  lister: async () => (await request<unknown[]>('GET', '/travaux')).map(mapTravail),

  get: async (id: string): Promise<TravailDetail> => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const t = await request<any>('GET', `/travaux/${id}`)
    return {
      ...mapTravail(t),
      modifiable: t.modifiable,
      photos:     t.photos.map(mapPhoto),
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      reponses:   t.reponses.map((r: any) => ({ ...r, id: String(r.id) })),
    }
  },

  /** Un échec de photo ne fait pas échouer l'appel : le signalement existe déjà, le renvoyer le doublerait. */
  creer: async (saisie: SaisieTravail, photos: Blob[] = [], suivi?: (traitees: number) => void) => {
    const id = String((await request<{ id: number }>('POST', '/travaux', toWPTravail(saisie))).id)
    suivi?.(0)
    return { id, nonEnvoyees: (await envoyerUneAUne(`/travaux/${id}/photos`, photos, suivi)).length }
  },

  modifier: (id: string, saisie: SaisieTravail) => request<void>('PUT', `/travaux/${id}`, toWPTravail(saisie)),

  ajouterPhotos: (id: string, images: Blob[]) => ajouterUneAUne(`/travaux/${id}/photos`, images),

  supprimerPhoto: (id: string, photoId: string) => request<void>('DELETE', `/travaux/${id}/photos/${photoId}`),

  repondre: (id: string, statut: StatutReponse, commentaire: string) =>
    request<void>('POST', `/travaux/${id}/reponses`, { statut, commentaire }),

  modifierReponse: (id: string, reponseId: string, statut: StatutReponse, commentaire: string) =>
    request<void>('PUT', `/travaux/${id}/reponses/${reponseId}`, { statut, commentaire }),
}

export const indisponibiliteApi = {
  lister: async (): Promise<PeriodeIndisponible[]> =>
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    (await request<any[]>('GET', '/indisponibilites')).map((p) => ({
      id: Number(p.id), dateDebut: p.date_debut, dateFin: p.date_fin, motif: p.motif,
    })),

  /** `id` nul : nouvelle période. */
  enregistrer: async (id: number | null, p: Omit<PeriodeIndisponible, 'id'>): Promise<{ sejoursConcernes: number }> => {
    const reponse = await request<{ sejours_concernes: number }>(
      id === null ? 'POST' : 'PUT',
      id === null ? '/indisponibilites' : `/indisponibilites/${id}`,
      { date_debut: p.dateDebut, date_fin: p.dateFin, motif: p.motif },
    )
    return { sejoursConcernes: reponse.sejours_concernes }
  },

  supprimer: (id: number) => request<void>('DELETE', `/indisponibilites/${id}`),
}

export const pieceApi = {
  lister: async (): Promise<PieceCategorie[]> =>
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    (await request<any[]>('GET', '/pieces')).map((c) => ({
      id:     String(c.id),
      nom:    c.nom,
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      pieces: c.pieces.map((p: any) => ({ id: String(p.id), nom: p.nom })),
    })),

  creerCategorie: (nom: string) => request<void>('POST', '/admin/pieces/categories', { nom }),
  renommerCategorie: (id: string, nom: string) => request<void>('PUT', `/admin/pieces/categories/${id}`, { nom }),
  retirerCategorie: (id: string) => request<void>('DELETE', `/admin/pieces/categories/${id}`),
  ordonnerCategories: (ids: string[]) => request<void>('PUT', '/admin/pieces/categories/ordre', { ids: ids.map(Number) }),
  creerPiece: (categorieId: string, nom: string) => request<void>('POST', `/admin/pieces/categories/${categorieId}/pieces`, { nom }),
  renommerPiece: (id: string, nom: string) => request<void>('PUT', `/admin/pieces/${id}`, { nom }),
  retirerPiece: (id: string) => request<void>('DELETE', `/admin/pieces/${id}`),
  ordonnerPieces: (ids: string[]) => request<void>('PUT', '/admin/pieces/ordre', { ids: ids.map(Number) }),
}

// ── API Acompte ───────────────────────────────────────────────────────────────

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function mapAcompte(a: any): Acompte {
  return {
    montantPropose: Number(a.montant_propose),
    modifiable:     Boolean(a.modifiable),
    facture:        a.facture ?? null,
    recuCarte:      Number(a.recu_carte ?? 0),
    emailEnvoye:    a.email_envoye,
    acompte:        a.acompte ? mapPaiement(a.acompte) : null,
  }
}

export const paiementCarteApi = {
  etat: async (sejourId: string): Promise<EtatPaiementCarte> => {
    const e = await request<{ disponible: boolean; reste_acompte: number; reste_solde: number }>('GET', `/sejours/${sejourId}/paiements-cb`)
    return { disponible: e.disponible, resteAcompte: Number(e.reste_acompte), resteSolde: Number(e.reste_solde) }
  },

  creer: (sejourId: string, objet: ObjetPaiementCarte, montant: number) =>
    request<LienPaiementCarte>('POST', `/sejours/${sejourId}/paiements-cb`, { objet, montant }),

  envoyer: (sejourId: string, objet: ObjetPaiementCarte, montant: number) =>
    request<void>('POST', `/sejours/${sejourId}/paiements-cb/envoyer`, { objet, montant }),

  /** Nombre de paiements que HelloAsso vient de confirmer. */
  verifier: async (sejourId: string) =>
    (await request<{ nouveaux: number }>('POST', `/sejours/${sejourId}/paiements-cb/verifier`)).nouveaux,
}

export const acompteApi = {
  get: async (sejourId: string) =>
    mapAcompte(await request<unknown>('GET', `/sejours/${sejourId}/acompte`)),

  /** Confirme la réception, ou corrige la saisie précédente. */
  enregistrer: async (sejourId: string, data: {
    montant: number
    mode: 'CHEQUE' | 'VIREMENT'
    date: string
    reference: string
    photos: Blob[]
    envoyerEmail: boolean
  }) => {
    const form = new FormData()
    form.append('montant', String(data.montant))
    form.append('mode', data.mode)
    form.append('date_paiement', data.date)
    if (data.envoyerEmail) form.append('envoyer_email', '1')
    form.append('reference', data.reference)
    data.photos.forEach((photo, i) => form.append('photo[]', photo, `photo-${i + 1}.jpg`))
    return mapAcompte(await envoyer<unknown>(`/sejours/${sejourId}/acompte`, form))
  },

  /** Tous les documents émis pour le séjour, remplacés compris. */
  historique: async (sejourId: string): Promise<DocumentHistorique[]> =>
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    (await request<any[]>('GET', `/sejours/${sejourId}/factures`)).map((d) => ({
      id: String(d.id), numero: d.numero, type: d.type, statut: d.statut,
      montantTotal: Number(d.montant_total), dateEmission: d.date_emission, pdfUrl: d.pdf_url ?? null,
      remplaceePar: d.remplacee_par ?? null, avoirs: d.avoirs ?? [],
      remboursement: d.remboursement ?? null, annulation: !!d.annulation,
    })),

  supprimer: async (sejourId: string) =>
    mapAcompte(await request<unknown>('DELETE', `/sejours/${sejourId}/acompte`)),
}

export const gardeApi = {
  prendre: (sejourId: string, horaires?: Creneau) => request<void>('POST', `/sejours/${sejourId}/gardes/moi`, horaires),
  seDesister: (sejourId: string) => request<void>('DELETE', `/sejours/${sejourId}/gardes/moi`),

  gardiens: async (): Promise<Gardien[]> => (await request<unknown[]>('GET', '/gardiens')).map(mapGardien),
  affecter: (sejourId: string, userId: string) => request<void>('POST', `/sejours/${sejourId}/gardes/${userId}`),
  retirer: (sejourId: string, userId: string) => request<void>('DELETE', `/sejours/${sejourId}/gardes/${userId}`),
}

export const reservationGardeApi = {
  list: async (): Promise<ReservationGarde[]> =>
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    (await request<any[]>('GET', '/reservations-garde')).map((r) => ({
      id: String(r.id), nom: r.nom, arrivee: r.arrivee, depart: r.depart, aMoi: Boolean(r.a_moi), modifiable: Boolean(r.modifiable),
    })),
  creer: (c: Creneau) => request<void>('POST', '/reservations-garde', { arrivee: c.arrivee, depart: c.depart }),
  modifier: (id: string, c: Creneau) => request<void>('PUT', `/reservations-garde/${id}`, { arrivee: c.arrivee, depart: c.depart }),
  annuler: (id: string) => request<void>('DELETE', `/reservations-garde/${id}`),
}
