/* Types TypeScript — miroir des DTOs backend LocaGest */

/* ── Enums ── */

export type StatutSejour =
  | 'NON_CONFIRME'
  | 'PLANIFIE'
  | 'ANNULE'

export type TypeLigne =
  | 'HEBERGEMENT'
  | 'ENERGIE'
  | 'TAXE_SEJOUR'
  | 'SUPPLEMENT'
  | 'LIBRE'
  | 'ACOMPTE'

export type StatutFacture =
  | 'BROUILLON'
  | 'EMISE'
  | 'PAYEE'
  | 'INVALIDE'

export type TypeDocument = 'FACTURE' | 'AVOIR' | 'COMPLEMENT' | 'ACOMPTE'

/** Ce qui distingue une erreur sur les montants d'une erreur sur le nom ou l'adresse. */
export type MotifCorrection = 'MONTANT' | 'ADMINISTRATIF'

export interface DocumentFacture {
  id: string
  numero: string
  type: TypeDocument
  statut: StatutFacture
  montantTotal: number
  dateEmission: string
  pdfUrl?: string | null
}

export type ModePaiement =
  | 'CHEQUE'
  | 'VIREMENT'
  | 'ESPECES'
  | 'CB'

/* ── Entités ── */

export interface Locataire {
  id: string        // UUID
  nom: string
  email: string
  telephone?: string
  adresse?: string
  codePostal?: string
  ville?: string
  createdAt?: string
}

export interface SejourCategorie {
  id: string        // UUID
  tarifPersonneId?: string
  nom: string
  prixNuit: number
  nbPrevues: number
  nbReelles?: number | null
}

export interface Gardien {
  id: string
  /** « Prénom I. » */
  nom: string
  /** Horaires partiels ; absents, le gardien est là pour tout le séjour */
  arrivee?: string
  depart?: string
}

export interface Creneau {
  /** « AAAA-MM-JJ HH:MM » */
  arrivee: string
  depart: string
}

/** Créneau de garde réservé à l'avance */
export interface ReservationGarde extends Creneau {
  id: string
  nom: string
  aMoi: boolean
  modifiable: boolean
}

/** Gardien proposé sur les dates d'un séjour, sans y être affecté */
export interface Proposition {
  nom: string
  couvreArrivee: boolean
  couvreDepart: boolean
}

export interface Sejour {
  /** Gardiens affectés ; fournis par la liste des séjours seulement */
  gardiens?: Gardien[]
  /** Le compte connecté est de garde */
  deGarde?: boolean
  /** Le compte connecté peut prendre le séjour */
  prenable?: boolean
  /** Moments où personne n'est présent */
  manques?: { arrivee: boolean; depart: boolean }
  propositions?: Proposition[]
  id: string        // UUID
  statut: StatutSejour
  nomLocataire: string
  emailLocataire: string
  telephoneLocataire?: string
  adresseLocataire?: string
  codePostalLocataire?: string
  villeLocataire?: string
  dateArrivee: string
  dateDepart: string
  nbNuits: number
  heureArriveePrevue?: string
  heureDepartPrevu?: string
  heureArriveeReelle?: string | null
  heureDepartReel?: string | null
  nbAdultes?: number | null
  nbEnfants?: number | null
  /** Détail saisi par le gardien ; absent tant que rien n'est enregistré */
  effectifs?: PatchPersonnesRequest | null
  minPersonnesTotal: number
  /** Numéro de la facture dont la correction est ouverte. */
  factureEnCorrection?: string | null
  factureActive?: string | null
  /** Statut de la facture en cours, absent tant qu'aucune n'est établie */
  factureStatut?: StatutFacture | null
  /** Numéro du dernier bon de réservation, seul valide */
  bonNumero?: string | null
  annuleNonConfirme?: boolean
  tarifForfaitCategorieId?: string | null
  modePaiement?: ModePaiement
  dateLimitePaiement?: string | null
  optionsPresaisies?: string | null
  notesInternes?: string | null
  objetSejour?: string | null
  nomGroupe?: string | null
  categories: SejourCategorie[]
}

export interface LigneSejour {
  id: string        // UUID
  typeLigne: TypeLigne
  designation: string
  quantite: number
  prixUnitaire: number
  montant: number
  configItemId?: string | null  // UUID
  saisiPar?: string | null
  createdAt?: string
}

export interface Facture {
  id: string        // UUID
  sejourId: string  // UUID
  numero: string
  statut: StatutFacture
  dateGeneration?: string
  dateEcheance?: string | null
  siretSnapshot?: string | null
  telephoneSnapshot?: string | null
  montantHebergement: number
  montantEnergie: number
  montantTaxe: number
  montantSupplements: number
  montantTotal: number
  emailEnvoye: boolean
  pdfUrl?: string | null
  /** Reste dû sur le séjour ; négatif : à rembourser. */
  solde: number
  correctionOuverte: boolean
  /** Les avoirs ont annulé tout ce qui avait été facturé. */
  annuleeParAvoir?: boolean
  /** Première facture émise depuis plus de 4 h : prévenir avant de corriger. */
  correctionTardive: boolean
  documents: DocumentFacture[]
}

export interface Paiement {
  id: string        // UUID
  type?: 'REGLEMENT' | 'ACOMPTE'
  montant: number
  mode: ModePaiement
  dateEncaissement: string
  numeroCheque?: string | null
  banqueEmettrice?: string | null
  /** Nombre de photos de chèque consultables par l'utilisateur */
  nbPhotos?: number
  enregistrePar?: string
  createdAt?: string
}

export interface TarifPersonne {
  id: string        // UUID
  nom: string
  prixNuit: number
  description?: string
  actif: boolean
  ordre: number
}

export interface ConfigItem {
  id: string        // entier MySQL sérialisé en string (Number() pour envoyer au backend)
  designation: string
  categorie: string
  prixUnitaire: number
  unite: 'UNITE' | 'SEJOUR'
  actif: boolean
  obligatoire?: boolean
}

export interface ConfigSiteEntry {
  cle: string
  valeur: string
  description?: string
}

export interface ReleveFioul {
  date: string
  moment: 'ARRIVEE' | 'DEPART'
  locataire: string
  litres: number
}

/** Tableau de bord trésorier, hors totaux des séjours */
export interface TableauBord {
  factures: {
    id: string
    numero: string
    type: TypeDocument
    statut: StatutFacture
    montant: number
    dateSejour: string
    locataire: string
  }[]
  /** Collecte du mois civil précédent (AAAA-MM) */
  poubelles: { mois: string; ordures: number; recyclable: number }
  fioul: ReleveFioul[]
}

/** Totaux affichés sur le tableau de bord, par année d'arrivée */
export interface StatistiquesSejours {
  annee: number
  sejours: number
  planifies: { annee: number; nombre: number }[]
  ca: {
    precedent: { annee: number; facture: number }
    courant: { annee: number; facture: number; previsionnel: number }
    suivant: { annee: number; previsionnel: number }
  }
}

/* ── DTOs Requêtes ── */

/** Supplément saisi à la réservation */
export interface SupplementPrevu {
  configItemId: string
  quantite: number
}

export interface CreateSejourRequest {
  nomLocataire: string
  emailLocataire: string
  telephoneLocataire?: string
  adresseLocataire?: string
  codePostalLocataire?: string
  villeLocataire?: string
  dateArrivee: string
  dateDepart: string
  heureArriveePrevue?: string
  heureDepartPrevu?: string
  minPersonnesTotal?: number
  modePaiement?: ModePaiement
  dateLimitePaiement?: string
  optionsPresaisies?: string
  notesInternes?: string
  objetSejour: string
  nomGroupe?: string
  dejaMembreItemIds?: string[]
  supplements?: SupplementPrevu[]
  tarifForfaitCategorieId?: string
  categories: {
    tarifId: string  // UUID
    nbPrevues: number
  }[]
}

export interface UpdateSejourRequest {
  nomLocataire?: string
  emailLocataire?: string
  telephoneLocataire?: string
  adresseLocataire?: string
  codePostalLocataire?: string
  villeLocataire?: string
  dateArrivee?: string
  dateDepart?: string
  heureArriveePrevue?: string
  heureDepartPrevu?: string
  minPersonnesTotal?: number
  notesInternes?: string
  objetSejour?: string
  nomGroupe?: string
  modePaiement?: ModePaiement
  dateLimitePaiement?: string
  optionsPresaisies?: string
  tarifForfaitCategorieId?: string
  dejaMembreItemIds?: string[]
  supplements?: SupplementPrevu[]
  categories?: {
    tarifPersonneId: string
    nbPrevisionnel: number
  }[]
}

export interface EffectifCategorie {
  categorieId: string
  nb: number
}

/** Effectifs d'une nuit (date de l'arrivée dans la nuit) */
export interface NuitEffectifs {
  date: string
  nbAdultes: number
  nbEnfants: number
  categories: EffectifCategorie[]
}

/** Présences journée d'un jour */
export interface JourneeEffectifs {
  date: string
  categories: EffectifCategorie[]
}

export interface PatchPersonnesRequest {
  nuits: NuitEffectifs[]
  journees: JourneeEffectifs[]
}

export interface AddSupplementRequest {
  configItemId?: string  // UUID, null si saisie libre
  designation: string
  quantite: number
  prixUnitaire: number
}

export interface CreatePaiementRequest {
  montant: number
  mode: ModePaiement
  dateEncaissement?: string
  numeroCheque?: string
  banqueEmettrice?: string
}

/* ── DTOs Réponses paginées ── */

export interface PagedResponse<T> {
  content: T[]
  totalElements: number
  totalPages: number
  page: number
  size: number
}

/* ── Calcul hébergement (côté client pour affichage temps réel) ── */

export interface CalculHebergementResult {
  montantTotal: number
  forfaitApplique: boolean
  minPersonnesTotal: number
  details: {
    nuit: number
    montantReel: number
    totalReel: number
    montantFacture: number
    forfait: boolean
  }[]
}

/* ── Checklists ── */

export type TypeChecklistItem = 'CASE' | 'NOMBRE' | 'TEXTE' | 'LITRES' | 'TEMPERATURE' | 'POUBELLES' | 'POUBELLES_ORDURES' | 'POUBELLES_RECYCLABLE'

export interface ChecklistItem {
  id: string
  libelle: string
  type: TypeChecklistItem
  /** Texte d'aide saisi par l'administrateur ; vide = pas de (?) */
  aide: string
  valeur: string
  nbSaisies: number
}

export interface Checklist {
  id: string
  nom: string
  items: ChecklistItem[]
}

export interface ChecklistsSejour {
  modifiable: boolean
  peutPrendre?: boolean
  /** Un signalement de travaux peut être lié à ce séjour */
  liable?: boolean
  checklists: Checklist[]
}

/* ── Bons de réservation ── */

export interface BonReservation {
  numero: string
  dateGeneration: string
  montantAcompte: number
  valide: boolean
  pdfUrl: string
}

export interface Reservation {
  acompteDefaut: number
  acompte: number
  bons: BonReservation[]
}

export interface Photo {
  id: string
  url: string
}

export interface CompteRenduSejour {
  modifiable: boolean
  peutPrendre?: boolean
  commentaire: string
  auteur: string | null
  /** Version du commentaire, à renvoyer à l'enregistrement */
  version: number | null
  /** Total saisi par le gardien, null tant que les effectifs ne sont pas saisis */
  nbNuitees: number | null
  photos: Photo[]
  checklists: Checklist[]
}

export interface PeriodeIndisponible {
  id: number
  dateDebut: string
  dateFin: string
  motif: string
}

export interface PieceCategorie {
  id: string
  nom: string
  pieces: { id: string; nom: string }[]
}

export type StatutReponse = 'EN_COURS' | 'RESOLU' | 'A_SUIVRE'
export type StatutTravail = StatutReponse | 'NOUVEAU'

export interface SaisieTravail {
  titre: string
  pieceId: string
  precisionLieu: string
  description: string
  urgent: boolean
  sejourId: string | null
}

export interface Travail extends SaisieTravail {
  id: string
  piece: string
  categorie: string
  statut: StatutTravail
  auteur: string | null
  date: string
  nbReponses: number
  /** Date de la dernière réponse, sinon du signalement */
  derniereActivite: string
}

export interface ReponseTravail {
  id: string
  statut: StatutReponse
  commentaire: string
  auteur: string | null
  date: string
}

export interface TravailDetail extends Travail {
  /** Faux dès qu'une réponse existe */
  modifiable: boolean
  photos: Photo[]
  reponses: ReponseTravail[]
}

export type ObjetPaiementCarte = 'ACOMPTE' | 'SOLDE'

export interface EtatPaiementCarte {
  /** Faux tant que HelloAsso n'est pas configuré */
  disponible: boolean
  resteAcompte: number
  resteSolde: number
}

export interface LienPaiementCarte {
  montant: number
  lien: string
  /** Image du QR code (data URI) */
  qr: string
}

export interface Acompte {
  /** Somme déjà reçue par carte : l'acompte ne se saisit alors plus à la main */
  recuCarte: number
  /** Montant retenu sur le bon de réservation */
  montantPropose: number
  /** Faux dès que le séjour est facturé */
  modifiable: boolean
  /** Numéro de la facture d'acompte en vigueur */
  facture: string | null
  acompte: Paiement | null
  emailEnvoye?: boolean
}

export interface DocumentHistorique extends DocumentFacture {
  /** Facture qui l'a annulée et remplacée */
  remplaceePar: string | null
  /** Numéros des avoirs établis sur ce document */
  avoirs: string[]
  /** Avoir remboursé : date et mode notés par le trésorier */
  remboursement?: { date: string; mode: ModePaiement } | null
  /** Avoir établi à l'annulation, acompte supérieur aux frais */
  annulation?: boolean
}

/** Coordonnées de facturation saisies avant d'établir la facture */
export interface CoordonneesLocataire {
  adresse: string
  codePostal: string
  ville: string
  telephone: string
}
