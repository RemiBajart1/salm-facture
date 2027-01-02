import { http, HttpResponse } from 'msw'

const BASE = '/wp-json/locagest/v1'

/* ── Comptes de développement ── */

const DEV_USERS: Record<string, { password: string; roles: string[]; user_id: number }> = {
  'gardien@test.fr':  { password: 'test', roles: ['locagest_gardien'],       user_id: 1 },
  'resp@test.fr':     { password: 'test', roles: ['locagest_resp_location'],  user_id: 2 },
  'tresorier@test.fr':{ password: 'test', roles: ['locagest_tresorier'],      user_id: 3 },
  'admin@test.fr':    { password: 'test', roles: ['locagest_administrateur'], user_id: 4 },
}

/* ── Données fictives (format WP snake_case) ── */

const mockLocataires = [
  { id: 1, nom: 'Famille Dupont',              email: 'jp.dupont@email.fr',         telephone: '06 12 34 56 78', adresse: '12 rue des Lilas, 67000 Strasbourg' },
  { id: 2, nom: 'Association Les Randonneurs', email: 'contact@randonneurs67.fr',    telephone: '03 88 45 67 89', adresse: '5 allée des Vosges, 67200 Strasbourg' },
  { id: 3, nom: 'Famille Martin',              email: 'c.martin@gmail.com',          telephone: '06 98 76 54 32' },
]

const today = new Date()
const todayStr = today.toISOString().slice(0, 10)
const nextWeekStr = new Date(today.getTime() + 7 * 86400000).toISOString().slice(0, 10)
const nextMonthStr = new Date(today.getTime() + 30 * 86400000).toISOString().slice(0, 10)
const nextMonthEndStr = new Date(today.getTime() + 32 * 86400000).toISOString().slice(0, 10)

const mockSejourCurrent = {
  id: 1,
  statut: 'EN_COURS',
  locataire_nom_snapshot:       'Famille Dupont',
  locataire_email_snapshot:     'jp.dupont@email.fr',
  locataire_telephone_snapshot: '06 12 34 56 78',
  date_debut:           todayStr,
  date_fin:             nextWeekStr,
  nb_nuits:             7,
  heure_arrivee_prevue: '15:00',
  heure_depart_prevu:   '10:00',
  heure_arrivee_reelle: '15:30',
  heure_depart_reel:    null,
  min_personnes_total:  40,
  nb_adultes:           null,
  options_presaisies:   'Linge de maison inclus, animaux autorisés',
  mode_paiement:        'CHEQUE',
  notes:                null,
  objet_sejour:         'Week-end anniversaire 40 ans',
  nom_groupe:           'Les Amis de Pierre',
  categories: [
    { id: 1, nom_snapshot: "Membre de l'union", prix_nuit_snapshot: 14.0, nb_previsionnel: 25, nb_reelles: null },
    { id: 2, nom_snapshot: 'Groupe de jeunes',  prix_nuit_snapshot: 12.0, nb_previsionnel: 15, nb_reelles: null },
  ],
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const mockSejours: any[] = [
  mockSejourCurrent,
  {
    id: 2,
    statut: 'PLANIFIE',
    locataire_nom_snapshot:       'Association Les Randonneurs',
    locataire_email_snapshot:     'contact@randonneurs67.fr',
    locataire_telephone_snapshot: '03 88 45 67 89',
    date_debut:           nextMonthStr,
    date_fin:             nextMonthEndStr,
    nb_nuits:             2,
    heure_arrivee_prevue: '16:00',
    heure_depart_prevu:   '10:00',
    heure_arrivee_reelle: null,
    heure_depart_reel:    null,
    min_personnes_total:  40,
    nb_adultes:           null,
    options_presaisies:   null,
    mode_paiement:        'VIREMENT',
    notes:                null,
    objet_sejour:         'Randonnée club vosges',
    nom_groupe:           'Les Randonneurs 67',
    categories: [
      { id: 3, nom_snapshot: 'Extérieur', prix_nuit_snapshot: 18.0, nb_previsionnel: 42, nb_reelles: null },
    ],
  },
  {
    id: 3,
    statut: 'TERMINE',
    locataire_nom_snapshot:       'Famille Martin',
    locataire_email_snapshot:     'c.martin@gmail.com',
    locataire_telephone_snapshot: '06 98 76 54 32',
    date_debut:           '2025-02-14',
    date_fin:             '2025-02-16',
    nb_nuits:             2,
    heure_arrivee_prevue: '14:00',
    heure_depart_prevu:   '11:00',
    heure_arrivee_reelle: '14:15',
    heure_depart_reel:    '11:00',
    min_personnes_total:  40,
    nb_adultes:           22,
    options_presaisies:   null,
    mode_paiement:        'CHEQUE',
    notes:                null,
    objet_sejour:         'Saint-Valentin en famille',
    nom_groupe:           '',
    categories: [
      { id: 4, nom_snapshot: "Membre de l'union", prix_nuit_snapshot: 14.0, nb_previsionnel: 30, nb_reelles: 28 },
    ],
  },
]

type MockLigne = {
  id: number; _sejour_id: number; type_ligne: string; statut: string;
  libelle: string; quantite: number; prix_unitaire: number; prix_total: number; config_item_id?: number | null
}
const mockLignes: MockLigne[] = [
  { id: 1, _sejour_id: 1, type_ligne: 'HEBERGEMENT', statut: 'CONFIRME',   libelle: "Forfait hébergement – 40 personnes · 7 nuits", quantite: 1, prix_unitaire: 3727.36, prix_total: 3727.36 },
  { id: 2, _sejour_id: 1, type_ligne: 'ENERGIE',     statut: 'CONFIRME',   libelle: 'Forfait énergies (2 nuits × 80 €)',           quantite: 2, prix_unitaire: 80.0,    prix_total: 160.0 },
  { id: 3, _sejour_id: 1, type_ligne: 'TAXE',        statut: 'CONFIRME',   libelle: 'Taxe de séjour (22 adultes × 7 nuits × 0,88 €)', quantite: 154, prix_unitaire: 0.88, prix_total: 135.52 },
  { id: 4, _sejour_id: 1, type_ligne: 'SUPPLEMENT',  statut: 'CONFIRME',   libelle: 'Assiette cassée',   quantite: 1, prix_unitaire: 8.0,  prix_total: 8.0,  config_item_id: 1 },
  { id: 5, _sejour_id: 1, type_ligne: 'SUPPLEMENT',  statut: 'CONFIRME',   libelle: 'Verre cassé',       quantite: 2, prix_unitaire: 4.0,  prix_total: 8.0,  config_item_id: 2 },
  { id: 6, _sejour_id: 1, type_ligne: 'SUPPLEMENT',  statut: 'CONFIRME',   libelle: 'Location barbecue', quantite: 1, prix_unitaire: 25.0, prix_total: 25.0, config_item_id: 3 },
  { id: 7, _sejour_id: 1, type_ligne: 'LIBRE',        statut: 'CONFIRME', libelle: 'Drap taché (1)',    quantite: 1, prix_unitaire: 15.0, prix_total: 15.0 },
]

const mockFacture = {
  id: 1,
  sejour_id:           1,
  numero:              'FAC-2025-001',
  statut:              'BROUILLON',
  montant_hebergement: 3727.36,
  montant_energie:     160.0,
  montant_taxe:        135.52,
  montant_supplements: 56.0,
  montant_total:       4078.88,
  email_envoye:        false,
  pdf_url:             null,
  solde:               0,
  correction_ouverte:  false,
  documents:           [] as unknown[],
}

const mockCompteRendu: Record<string, string> = {}

const mockPieces = [
  { id: 1, nom: 'Sous-sol', pieces: [{ id: 1, nom: 'Chaufferie' }] },
  { id: 2, nom: 'Rez-de-chaussée', pieces: [{ id: 2, nom: 'Cuisine - Plonge' }] },
  { id: 3, nom: '1er étage', pieces: [{ id: 3, nom: 'Chambre 112' }] },
  { id: 4, nom: '2e étage', pieces: [{ id: 4, nom: 'Cuisine 2e étage' }, { id: 5, nom: 'Chambre 216' }] },
]

function nouveauTravail(id: number, s: { titre: string; piece_id: number; precision_lieu: string; description: string; urgent: boolean; sejour_id: number | null }) {
  const categorie = mockPieces.find((c) => c.pieces.some((p) => p.id === s.piece_id))!
  return {
    ...s,
    id,
    piece: categorie.pieces.find((p) => p.id === s.piece_id)!.nom,
    categorie: categorie.nom,
    statut: 'NOUVEAU',
    auteur: 'Gardien Test',
    date: new Date().toISOString(),
    nb_reponses: 0,
    derniere_activite: new Date().toISOString(),
    modifiable: true,
    photos: [] as { id: number; url: string }[],
    reponses: [] as { id: number; statut: string; commentaire: string; auteur: string; date: string }[],
  }
}

// Exemples de la spec : développement uniquement, la production démarre vide.
const mockTravaux = [
  { titre: 'Panne lave-vaisselle', piece_id: 2, description: 'Le lave-vaisselle ne démarre plus.' },
  { titre: "Lit cassé à l'arrivée du groupe", piece_id: 3, description: 'Remplacé par un matelas au sol.' },
  { titre: 'Fuite sur robinet', piece_id: 4, description: 'Fuite sur le robinet de la cuisine.' },
  { titre: 'Alarme incendie déclenchée', piece_id: 3, description: 'Cause inconnue.' },
].map((t, i) => nouveauTravail(i + 1, { ...t, precision_lieu: '', urgent: i === 2, sejour_id: null }))

const mockChecklists = [
  { id: 1, nom: "Ouverture de la maison", items: [
    { id: 1, libelle: "Ouverture du portail avant", type: 'CASE', valeur: '' },
    { id: 2, libelle: "Si bus ou demande particulière : ouverture portail arrière", type: 'CASE', valeur: '' },
    { id: 3, libelle: "Vérification propreté cuisine, réfectoire, salle de réunion, sanitaires RDC/étage, chambres, couloirs/escaliers, extérieur", type: 'CASE', valeur: '' },
    { id: 4, libelle: "Température du chauffe-eau 1", type: 'TEMPERATURE', valeur: '', aide: "Température affichée sur le cadran du chauffe-eau." },
    { id: 26, libelle: "Température du chauffe-eau 2", type: 'TEMPERATURE', valeur: '' },
    { id: 5, libelle: "Nombre de poubelles d'ordures ménagères vidées par la collecte des déchets", type: 'POUBELLES_ORDURES', valeur: '' },
    { id: 27, libelle: "Nombre de poubelles de recyclable vidées par la collecte des déchets", type: 'POUBELLES_RECYCLABLE', valeur: '' },
    { id: 6, libelle: "Les poubelles sont rentrées / 2 poubelles en place à côté de la cuisine", type: 'CASE', valeur: '' },
    { id: 24, libelle: "Relevé de la cuve à fioul (litres)", type: 'LITRES', valeur: '' },
  ] },
  { id: 2, nom: "Arrivée du groupe", items: [
    { id: 7, libelle: "Présenter l'histoire de la maison et de l'association", type: 'CASE', valeur: '' },
    { id: 8, libelle: "Faire un état des lieux avec le responsable du groupe avant installation", type: 'CASE', valeur: '' },
    { id: 9, libelle: "Présenter les consignes de sécurité (évacuation, issues de secours…)", type: 'CASE', valeur: '' },
    { id: 10, libelle: "Rappeler de remplir la liste des personnes présentes par chambre", type: 'CASE', valeur: '' },
    { id: 11, libelle: "Consigne de départ (chambres rangées, poubelles vidées…)", type: 'CASE', valeur: '' },
  ] },
  { id: 3, nom: "Pendant le séjour", items: [
    { id: 12, libelle: "Si déclenchement de l'alarme, vérifier l'évacuation du bâtiment", type: 'CASE', valeur: '' },
    { id: 13, libelle: "Si appel aux pompiers, ouvrir portail arrière", type: 'CASE', valeur: '' },
  ] },
  { id: 4, nom: "Au départ du groupe", items: [
    { id: 14, libelle: "Demander si tout s'est bien passé", type: 'CASE', valeur: '' },
    { id: 15, libelle: "Vérification nettoyage cuisine, réfectoire, salle de réunion, sanitaires RDC/étage, chambres, couloirs/escaliers, extérieur", type: 'CASE', valeur: '' },
    { id: 16, libelle: "Faire la facture et encaisser le paiement", type: 'CASE', valeur: '' },
  ] },
  { id: 5, nom: "Fermeture de la maison", items: [
    { id: 17, libelle: "Fermeture de tous les volets", type: 'CASE', valeur: '' },
    { id: 18, libelle: "Portes de toutes les chambres ouvertes", type: 'CASE', valeur: '' },
    { id: 19, libelle: "Sortir les poubelles", type: 'CASE', valeur: '' },
    { id: 20, libelle: "Nombre de poubelles d'ordures ménagères sorties", type: 'POUBELLES', valeur: '' },
    { id: 28, libelle: "Nombre de poubelles de recyclable sorties", type: 'POUBELLES', valeur: '' },
    { id: 21, libelle: "Vérifier les lumières éteintes", type: 'CASE', valeur: '' },
    { id: 22, libelle: "Vérifier portail arrière fermé", type: 'CASE', valeur: '' },
    { id: 23, libelle: "Fermeture portail avant", type: 'CASE', valeur: '' },
    { id: 25, libelle: "Relevé de la cuve à fioul (litres)", type: 'LITRES', valeur: '' },
  ] },
]

const mockBons: { numero: string; date_generation: string; montant_acompte: number; valide: boolean; pdf_url: string }[] = []

const mockTarifs = [
  { id: 1, nom: "Membre de l'union", prix_nuit: 14.0, description: 'Tarif standard UCJG', actif: true, ordre: 1 },
  { id: 2, nom: 'Groupe de jeunes',  prix_nuit: 12.0, description: 'Groupes <25 ans',     actif: true, ordre: 2 },
  { id: 3, nom: 'Extérieur',         prix_nuit: 18.0, description: "Personnes extérieures à l'union", actif: true, ordre: 3 },
  { id: 4, nom: 'Bénévole encadrant',prix_nuit: 8.0,  description: 'Encadrants bénévoles', actif: false, ordre: 4 },
]

const mockItems = [
  { id: 1, libelle: 'Assiette cassée',         prix_unitaire: 8.0,  unite: 'UNITE',        categorie: 'CASSE',    actif: true },
  { id: 2, libelle: 'Verre cassé',             prix_unitaire: 4.0,  unite: 'UNITE',        categorie: 'CASSE',    actif: true },
  { id: 3, libelle: 'Location barbecue',       prix_unitaire: 25.0, unite: 'SEJOUR',       categorie: 'LOCATION', actif: true },
  { id: 4, libelle: 'Nettoyage supplémentaire',prix_unitaire: 60.0, unite: 'INTERVENTION', categorie: 'SERVICE',  actif: true },
  { id: 5, libelle: 'Kit linge de lit',        prix_unitaire: 5.0,  unite: 'UNITE',        categorie: 'LINGE',    actif: true },
]

const mockConfig = [
  { cle: 'garde_rappel_1_jours', valeur: '8', description: "Premier rappel aux gardiens, en jours avant l'arrivée" },
  { cle: 'garde_rappel_2_jours', valeur: '1', description: "Second rappel aux gardiens, en jours avant l'arrivée" },
  { cle: 'min_personnes_defaut', valeur: '40',   description: 'Forfait minimum de personnes par nuit (défaut)' },
  { cle: 'energie_nb_nuits',     valeur: '2',    description: 'Nombre de nuits incluses dans le forfait énergie' },
  { cle: 'energie_prix_nuit',    valeur: '80',   description: 'Prix du forfait énergie par nuit (€)' },
  { cle: 'taxe_adulte_nuit',     valeur: '0.88', description: 'Taxe de séjour par adulte par nuit (€)' },
  { cle: 'iban',                 valeur: 'FR76 3000 1007 9412 3456 7890 185', description: 'IBAN pour virement bancaire' },
  { cle: 'email_responsable',    valeur: 'resp.location@ucjgsalm.org', description: 'Email du responsable location' },
  { cle: 'delai_paiement_jours', valeur: '14',   description: 'Délai de paiement en jours après émission facture' },
  { cle: 'adresse_maison',       valeur: '53 rue du Haut-Fourneau, 67130 Grandfontaine', description: 'Adresse de la maison' },
]

/* ── Helpers ── */

let ligneCounter = 8
let sejourCounter = 4
const nextLigneId  = () => ligneCounter++
const nextSejourId = () => sejourCounter++

/* ── Handlers ── */

export const handlers = [

  /* Auth */
  http.post(`${BASE}/auth/token`, async ({ request }) => {
    const body = await request.json() as { username?: string; password?: string }
    const devUser = DEV_USERS[body.username ?? '']
    if (!devUser || devUser.password !== body.password) {
      return HttpResponse.json({ message: 'Identifiants incorrects.' }, { status: 401 })
    }
    return HttpResponse.json({
      token:      `mock-jwt-${devUser.roles[0]}`,
      user_id:    devUser.user_id,
      roles:      devUser.roles,
      expires_in: 86400,
    })
  }),

  // Planning des gardes
  http.get(`${BASE}/gardiens`, () => HttpResponse.json([{ id: 10, nom: 'Marie D.' }, { id: 11, nom: 'Paul M.' }])),
  http.post(`${BASE}/sejours/:id/gardes/moi`, ({ params }) => {
    const sejour = mockSejours.find((s) => String(s.id) === params.id)
    if (sejour) Object.assign(sejour, { de_garde: true, prenable: false })
    return HttpResponse.json({ ok: true })
  }),
  http.delete(`${BASE}/sejours/:id/gardes/moi`, ({ params }) => {
    const sejour = mockSejours.find((s) => String(s.id) === params.id)
    if (sejour) Object.assign(sejour, { de_garde: false, prenable: true })
    return HttpResponse.json({ ok: true })
  }),
  http.post(`${BASE}/sejours/:id/gardes/:user`, () => HttpResponse.json({ ok: true })),
  http.get(`${BASE}/reservations-garde`, () => HttpResponse.json([
    { id: 1, nom: 'Paul M.', arrivee: '2030-03-08 18:00', depart: '2030-03-10 18:00', a_moi: true, modifiable: true },
  ])),
  http.post(`${BASE}/reservations-garde`, () => HttpResponse.json({ ok: true })),
  http.put(`${BASE}/reservations-garde/:id`, () => HttpResponse.json({ ok: true })),
  http.delete(`${BASE}/reservations-garde/:id`, () => HttpResponse.json({ ok: true })),
  http.delete(`${BASE}/sejours/:id/gardes/:user`, () => HttpResponse.json({ ok: true })),

  /* Séjour courant */
  // Acompte
  http.get(`${BASE}/sejours/:id/acompte`, () => HttpResponse.json({ montant_propose: 720, modifiable: true, acompte: null })),
  http.post(`${BASE}/sejours/:id/acompte`, () => HttpResponse.json({
    montant_propose: 720, modifiable: true, facture: 'FAC-2026-001',
    acompte: { id: 1, type: 'ACOMPTE', montant: '720.00', mode: 'CHEQUE', date_paiement: '2026-07-01', reference: '', nb_photos: 0 },
  })),
  http.delete(`${BASE}/sejours/:id/acompte`, () => HttpResponse.json({ montant_propose: 720, modifiable: true, acompte: null })),

  http.get(`${BASE}/sejours/:id/factures`, () => HttpResponse.json([
    { id: 1, numero: 'FAC-2026-001', type: 'ACOMPTE', statut: 'INVALIDE', montant_total: '700.00', date_emission: '2026-01-05', remplacee_par: 'FAC-2026-002', avoirs: [], pdf_url: '#' },
    { id: 2, numero: 'FAC-2026-002', type: 'ACOMPTE', statut: 'PAYEE', montant_total: '720.00', date_emission: '2026-01-06', remplacee_par: null, avoirs: [], pdf_url: '#' },
  ])),

  // Réservation
  http.get(`${BASE}/sejours/:id/bons`, () => HttpResponse.json({ acompte_defaut: 720, acompte: 720, bons: mockBons })),
  http.post(`${BASE}/sejours/:id/bons`, async ({ request }) => {
    const { montant_acompte } = await request.json() as { montant_acompte?: number }
    mockBons.forEach((b) => { b.valide = false })
    mockBons.unshift({
      numero: `BR-2026-${String(mockBons.length + 1).padStart(3, '0')}`,
      date_generation: new Date().toISOString(),
      montant_acompte: montant_acompte ?? 720,
      valide: true,
      pdf_url: '#',
    })
    return HttpResponse.json({ acompte_defaut: 720, acompte: mockBons[0]!.montant_acompte, bons: mockBons }, { status: 201 })
  }),
  http.post(`${BASE}/sejours/:id/confirmer`, ({ params }) => {
    const sejour = mockSejours.find((s) => String(s.id) === params.id)
    if (sejour) sejour.statut = 'PLANIFIE'
    return HttpResponse.json(sejour)
  }),

  // Compte-rendu
  http.get(`${BASE}/sejours/:id/compte-rendu`, ({ params }) => HttpResponse.json({
    modifiable: params.id === '1',
    commentaire: mockCompteRendu[String(params.id)] ?? '',
    auteur: null,
    nb_nuitees: null,
    photos: [],
    checklists: mockChecklists,
  })),
  http.post(`${BASE}/sejours/:id/compte-rendu/photos`, () => HttpResponse.json({ ok: true })),
  http.delete(`${BASE}/sejours/:id/compte-rendu/photos/:photo`, () => HttpResponse.json({ ok: true })),
  http.put(`${BASE}/sejours/:id/compte-rendu`, async ({ params, request }) => {
    const { commentaire } = await request.json() as { commentaire: string }
    mockCompteRendu[String(params.id)] = commentaire
    return HttpResponse.json({ version: 1 })
  }),

  // Disponibilités
  http.get(`${BASE}/disponibilites`, () => HttpResponse.json([
    { debut: '2027-01-09', fin: '2027-01-10', etat: 'RESERVE' },
    { debut: '2027-01-15', fin: '2027-01-17', etat: 'ATTENTE' },
    { debut: '2027-01-23', fin: '2027-01-24', etat: 'INDISPONIBLE' },
  ])),
  http.get(`${BASE}/indisponibilites`, () => HttpResponse.json([
    { id: 1, date_debut: '2027-03-13', date_fin: '2027-03-14', motif: 'Travaux de printemps' },
  ])),
  http.post(`${BASE}/indisponibilites`, () => HttpResponse.json({ id: 2, sejours_concernes: 1 })),
  http.put(`${BASE}/indisponibilites/:id`, () => HttpResponse.json({ id: 1, sejours_concernes: 0 })),
  http.delete(`${BASE}/indisponibilites/:id`, () => HttpResponse.json({ ok: true })),

  // Travaux
  http.get(`${BASE}/pieces`, () => HttpResponse.json(mockPieces)),
  http.get(`${BASE}/travaux`, () => HttpResponse.json(mockTravaux)),
  http.get(`${BASE}/travaux/:id`, ({ params }) => {
    const travail = mockTravaux.find((t) => t.id === Number(params.id))
    return travail ? HttpResponse.json(travail) : new HttpResponse(null, { status: 404 })
  }),
  http.post(`${BASE}/travaux`, async ({ request }) => {
    const saisie = await request.json() as { titre: string; piece_id: number; precision_lieu: string; description: string; urgent: boolean; sejour_id: number | null }
    const id = mockTravaux.length + 1
    mockTravaux.unshift(nouveauTravail(id, saisie))
    return HttpResponse.json({ id })
  }),
  http.put(`${BASE}/travaux/:id`, async ({ params, request }) => {
    const travail = mockTravaux.find((t) => t.id === Number(params.id))
    if (travail) Object.assign(travail, await request.json())
    return HttpResponse.json({ ok: true })
  }),
  http.post(`${BASE}/travaux/:id/reponses`, async ({ params, request }) => {
    const { statut, commentaire } = await request.json() as { statut: string; commentaire: string }
    const travail = mockTravaux.find((t) => t.id === Number(params.id))
    if (travail) {
      travail.reponses.push({ id: travail.reponses.length + 1, statut, commentaire, auteur: 'Gardien Test', date: new Date().toISOString() })
      travail.statut = statut
      travail.modifiable = false
      travail.nb_reponses = travail.reponses.length
      travail.derniere_activite = new Date().toISOString()
    }
    return HttpResponse.json({ ok: true })
  }),

  http.put(`${BASE}/travaux/:id/reponses/:reponse`, async ({ params, request }) => {
    const travail = mockTravaux.find((t) => t.id === Number(params.id))
    const reponse = travail?.reponses.find((r) => r.id === Number(params.reponse))
    if (travail && reponse) {
      Object.assign(reponse, await request.json())
      travail.statut = travail.reponses[travail.reponses.length - 1]!.statut
    }
    return HttpResponse.json({ ok: true })
  }),
  http.post(`${BASE}/travaux/:id/photos`, () => HttpResponse.json({ ok: true })),
  http.delete(`${BASE}/travaux/:id/photos/:photo`, () => HttpResponse.json({ ok: true })),

  // Pièces (administrateur) : les écritures sont acceptées sans modifier le mock
  http.post(`${BASE}/admin/pieces/*`, () => HttpResponse.json({ ok: true })),
  http.put(`${BASE}/admin/pieces/*`, () => HttpResponse.json({ ok: true })),
  http.delete(`${BASE}/admin/pieces/*`, () => HttpResponse.json({ ok: true })),

  // Checklists
  http.get(`${BASE}/sejours/:id/checklists`, ({ params }) => HttpResponse.json({
    modifiable: params.id === '1',
    checklists: mockChecklists,
  })),
  http.put(`${BASE}/sejours/:id/checklists/items/:item`, async ({ params, request }) => {
    const { valeur } = await request.json() as { valeur: string }
    const item = mockChecklists.flatMap((c) => c.items).find((i) => i.id === Number(params.item))
    if (item) item.valeur = valeur
    return HttpResponse.json({ ok: true })
  }),
  http.get(`${BASE}/admin/checklists`, () => HttpResponse.json(mockChecklists)),

  http.get(`${BASE}/sejours/minimums`, () => HttpResponse.json({ min_personnes_defaut: 40, min_personnes_journee: 40, prix_journee_seule: 10 })),

  http.get(`${BASE}/tableau-de-bord`, () => HttpResponse.json({
    factures: [
      { id: '2', numero: 'FAC-2026-002', type: 'FACTURE', statut: 'EMISE', montant: 1480.5, dateSejour: '2026-12-19', locataire: 'Famille Martin' },
      { id: '1', numero: 'FAC-2026-001', type: 'ACOMPTE', statut: 'PAYEE', montant: 360, dateSejour: '2026-11-07', locataire: 'Chorale de Barr' },
    ],
    poubelles: { mois: '2026-12', ordures: 6, recyclable: 3 },
    fioul: [
      { date: '2026-11-07', moment: 'ARRIVEE', locataire: 'Chorale de Barr', litres: 8200 },
      { date: '2026-11-08', moment: 'DEPART', locataire: 'Chorale de Barr', litres: 7900 },
      { date: '2026-12-19', moment: 'ARRIVEE', locataire: 'Famille Martin', litres: 7800 },
      { date: '2026-12-21', moment: 'DEPART', locataire: 'Famille Martin', litres: 7100 },
    ],
  })),
  http.get(`${BASE}/sejours/statistiques`, () => HttpResponse.json({
    annee: 2027,
    sejours: 12,
    planifies: [{ annee: 2027, nombre: 5 }, { annee: 2028, nombre: 2 }],
    ca: {
      precedent: { annee: 2026, facture: 18450 },
      courant: { annee: 2027, facture: 1240, previsionnel: 9600 },
      suivant: { annee: 2028, previsionnel: 1800 },
    },
  })),

  http.get(`${BASE}/sejours/chevauchements`, () => HttpResponse.json([])),

  http.get(`${BASE}/sejours/current`, () => HttpResponse.json(mockSejourCurrent)),

  /* Liste séjours paginés */
  http.get(`${BASE}/sejours`, ({ request }) => {
    const url    = new URL(request.url)
    const statut = url.searchParams.get('statut')
    const page   = parseInt(url.searchParams.get('page') ?? '0')
    const size   = parseInt(url.searchParams.get('size') ?? '20')
    const actif  = url.searchParams.get('actif') === '1'
    const sort   = url.searchParams.get('sort') === 'asc' ? 'asc' : 'desc'
    const today  = new Date().toISOString().slice(0, 10)

    let filtered = statut ? mockSejours.filter((s) => s.statut === statut) : [...mockSejours]
    if (actif) filtered = filtered.filter((s) => s.date_fin >= today)
    filtered.sort((a, b) => sort === 'asc'
      ? a.date_debut.localeCompare(b.date_debut)
      : b.date_debut.localeCompare(a.date_debut))

    return HttpResponse.json({
      items: filtered.slice(page * size, (page + 1) * size).map((s) => ({
        gardiens: s.id === 1 ? [{ id: 10, nom: 'Marie D.' }] : [], de_garde: false, prenable: s.date_fin >= today, ...s,
      })),
      total: filtered.length,
      page,
      size,
    })
  }),

  /* Séjour par ID */
  http.get(`${BASE}/sejours/:id`, ({ params }) => {
    const sejour = mockSejours.find((s) => String(s.id) === String(params.id))
    if (!sejour) return HttpResponse.json({ message: 'Séjour introuvable' }, { status: 404 })
    return HttpResponse.json(sejour)
  }),

  /* Créer séjour */
  http.post(`${BASE}/sejours`, async ({ request }) => {
    const body = await request.json() as Record<string, unknown>
    const loc  = (body.locataire ?? {}) as Record<string, unknown>
    const newSejour = {
      id:                           nextSejourId(),
      statut:                       'PLANIFIE',
      locataire_nom_snapshot:       String(loc.nom ?? ''),
      locataire_email_snapshot:     String(loc.email ?? ''),
      locataire_telephone_snapshot: loc.telephone as string | undefined,
      date_debut:                   String(body.date_debut ?? ''),
      date_fin:                     String(body.date_fin ?? ''),
      nb_nuits:                     1,
      heure_arrivee_prevue:         body.heure_arrivee_prevue,
      heure_depart_prevu:           body.heure_depart_prevu,
      heure_arrivee_reelle:         null,
      heure_depart_reel:            null,
      min_personnes_total:          Number(body.min_personnes_total ?? 40),
      nb_adultes:                   null,
      mode_paiement:                body.mode_paiement ?? 'CHEQUE',
      options_presaisies:           body.options_presaisies ?? null,
      notes:                        body.notes ?? null,
      categories:                   [],
    }
    mockSejours.push(newSejour)
    return HttpResponse.json(newSejour, { status: 201 })
  }),

  /* Patch personnes */
  http.patch(`${BASE}/sejours/:id/personnes`, async ({ params, request }) => {
    const sejour = mockSejours.find((s) => String(s.id) === String(params.id))
    if (!sejour) return HttpResponse.json({ message: 'Séjour introuvable' }, { status: 404 })
    const body = await request.json() as {
      nuits: { categories: { id: number; nb: number }[] }[]
      journees: { categories: { id: number; nb: number }[] }[]
    }
    const lignes = [...body.nuits, ...body.journees].flatMap((saisie) => saisie.categories)
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    sejour.categories.forEach((cat: any) => {
      cat.nb_reelles = lignes.filter((l) => l.id === cat.id).reduce((somme, l) => somme + l.nb, 0)
    })
    Object.assign(sejour, { effectifs: body })
    return new HttpResponse(null, { status: 204 })
  }),

  /* Patch horaires */
  http.patch(`${BASE}/sejours/:id/horaires`, () => new HttpResponse(null, { status: 204 })),

  /* Ajouter supplément */
  http.post(`${BASE}/sejours/:id/supplements`, async ({ params, request }) => {
    const body   = await request.json() as Record<string, unknown>
    const isLibre = body.type === 'LIBRE'
    const newLigne: MockLigne = {
      id:            nextLigneId(),
      _sejour_id:    Number(params.id),
      type_ligne:    isLibre ? 'LIBRE' : 'SUPPLEMENT',
      statut:        'CONFIRME',
      libelle:       String(body.libelle ?? body.designation ?? ''),
      quantite:      Number(body.quantite ?? 1),
      prix_unitaire: Number(body.prix_unitaire ?? 0),
      prix_total:    Number(body.quantite ?? 1) * Number(body.prix_unitaire ?? 0),
      config_item_id: body.config_item_id as number | null ?? null,
    }
    mockLignes.push(newLigne)
        const { _sejour_id: _sid, ...response } = newLigne
    void _sid
    return HttpResponse.json(response, { status: 201 })
  }),

  /* Lignes du séjour */
  http.get(`${BASE}/sejours/:id/lignes`, ({ params }) => {
    const lignes = mockLignes
      .filter((l) => String(l._sejour_id) === String(params.id))
      // eslint-disable-next-line @typescript-eslint/no-unused-vars
      .map(({ _sejour_id, ...l }) => l)
    return HttpResponse.json(lignes)
  }),

  /* Générer facture */
  http.post(`${BASE}/sejours/:id/facture`, () => {
    mockFacture.statut = 'EMISE'
    mockFacture.correction_ouverte = false
    mockFacture.solde = mockFacture.montant_total
    return HttpResponse.json(mockFacture, { status: 201 })
  }),

  /* Coordonnées du locataire */
  http.patch(`${BASE}/sejours/:id/coordonnees`, () => HttpResponse.json({})),

  /* Encaisser le solde */
  http.post(`${BASE}/sejours/:id/facture/regler`, () => {
    mockFacture.statut = 'PAYEE'
    mockFacture.solde = 0
    return HttpResponse.json(mockFacture)
  }),

  /* Lire facture */
  http.get(`${BASE}/sejours/:id/facture`, () => HttpResponse.json(mockFacture)),

  /* Renvoyer facture */
  http.post(`${BASE}/sejours/:id/facture/renvoyer`, () => new HttpResponse(null, { status: 204 })),

  /* Ouvrir ou abandonner une correction */
  http.post(`${BASE}/sejours/:id/facture/correction`, () => {
    mockFacture.correction_ouverte = true
    return HttpResponse.json({ message: 'Correction ouverte.', numero: mockFacture.numero })
  }),
  http.delete(`${BASE}/sejours/:id/facture/correction`, () => {
    mockFacture.correction_ouverte = false
    return HttpResponse.json({ message: 'Correction abandonnée.', numero: mockFacture.numero })
  }),

  /* Ajouter paiement */
  http.post(`${BASE}/sejours/:id/paiements`, async ({ request }) => {
    const body = await request.json() as Record<string, unknown>
    return HttpResponse.json({
      id:              99,
      montant:         body.montant,
      mode:            body.mode,
      date_paiement:   body.date_paiement ?? new Date().toISOString().split('T')[0],
      reference:       body.reference,
      banque_emettrice: body.banque_emettrice,
    }, { status: 201 })
  }),

  /* Paiements */
  http.get(`${BASE}/sejours/:id/paiements`, () => HttpResponse.json([])),

  /* Recherche locataires */
  http.get(`${BASE}/locataires`, ({ request }) => {
    const q = new URL(request.url).searchParams.get('q')?.toLowerCase() ?? ''
    const results = mockLocataires.filter(
      (l) => l.nom.toLowerCase().includes(q) || l.email.toLowerCase().includes(q),
    )
    return HttpResponse.json(results)
  }),

  /* Tarifs */
  http.get(`${BASE}/admin/tarifs`, () => HttpResponse.json(mockTarifs)),

  http.post(`${BASE}/admin/tarifs`, async ({ request }) => {
    const body = await request.json() as Record<string, unknown>
    const newTarif = { id: mockTarifs.length + 1, ...body }
    mockTarifs.push(newTarif as typeof mockTarifs[0])
    return HttpResponse.json(newTarif, { status: 201 })
  }),

  http.put(`${BASE}/admin/tarifs/:id`, async ({ params, request }) => {
    const idx = mockTarifs.findIndex((t) => String(t.id) === String(params.id))
    if (idx === -1) return HttpResponse.json({ message: 'Tarif introuvable' }, { status: 404 })
    const body = await request.json() as Record<string, unknown>
    mockTarifs[idx] = { ...mockTarifs[idx], ...body } as typeof mockTarifs[0]
    return HttpResponse.json(mockTarifs[idx])
  }),

  http.delete(`${BASE}/admin/tarifs/:id`, ({ params }) => {
    const idx = mockTarifs.findIndex((t) => String(t.id) === String(params.id))
    if (idx === -1) return HttpResponse.json({ message: 'Tarif introuvable' }, { status: 404 })
    const isUsed = mockSejours.some((s) =>
      s.categories?.some((c: any) => c.nom_snapshot === mockTarifs[idx].nom)
    )
    if (isUsed) {
      return HttpResponse.json(
        { code: 'locagest_error', message: 'Ce tarif est utilisé par des séjours existants. Vous pouvez uniquement le désactiver.' },
        { status: 409 },
      )
    }
    mockTarifs.splice(idx, 1)
    return new HttpResponse(null, { status: 204 })
  }),

  /* Items */
  http.get(`${BASE}/admin/items`, () => HttpResponse.json(mockItems)),

  http.post(`${BASE}/admin/items`, async ({ request }) => {
    const body = await request.json() as Record<string, unknown>
    const newItem = { id: mockItems.length + 1, ...body }
    mockItems.push(newItem as typeof mockItems[0])
    return HttpResponse.json(newItem, { status: 201 })
  }),

  http.put(`${BASE}/admin/items/:id`, async ({ params, request }) => {
    const idx = mockItems.findIndex((i) => String(i.id) === String(params.id))
    if (idx === -1) return HttpResponse.json({ message: 'Item introuvable' }, { status: 404 })
    const body = await request.json() as Record<string, unknown>
    mockItems[idx] = { ...mockItems[idx], ...body } as typeof mockItems[0]
    return HttpResponse.json(mockItems[idx])
  }),

  http.delete(`${BASE}/admin/items/:id`, ({ params }) => {
    const idx = mockItems.findIndex((i) => String(i.id) === String(params.id))
    if (idx === -1) return HttpResponse.json({ message: 'Item introuvable' }, { status: 404 })
    const isUsed = mockLignes.some((l) => l.config_item_id === mockItems[idx].id)
    if (isUsed) {
      return HttpResponse.json(
        { code: 'locagest_error', message: 'Cet item est utilisé par des séjours existants. Vous pouvez uniquement le désactiver.' },
        { status: 409 },
      )
    }
    mockItems.splice(idx, 1)
    return new HttpResponse(null, { status: 204 })
  }),

  /* Signalement de bug */
  http.post(`${BASE}/signalements`, () => HttpResponse.json({ numero: 101 }, { status: 201 })),

  /* Paiement par carte */
  http.get(`${BASE}/sejours/:id/paiements-cb`, () =>
    HttpResponse.json({ disponible: true, reste_acompte: 720, reste_solde: 1144 })),
  http.post(`${BASE}/sejours/:id/paiements-cb`, async ({ request }) => {
    const { montant } = await request.json() as { montant: number }
    return HttpResponse.json({
      montant,
      lien: 'https://exemple.test/?locagest_paiement=demo',
      qr: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciLz4=',
    }, { status: 201 })
  }),
  http.post(`${BASE}/sejours/:id/paiements-cb/envoyer`, () => new HttpResponse(null, { status: 204 })),
  http.post(`${BASE}/sejours/:id/paiements-cb/verifier`, () => HttpResponse.json({ nouveaux: 0 })),

  /* Config site */
  http.get(`${BASE}/admin/config`, () => HttpResponse.json(mockConfig)),

  http.patch(`${BASE}/admin/config`, async ({ request }) => {
    const body = await request.json() as { entries: { cle: string; valeur: string }[] }
    body.entries.forEach(({ cle, valeur }) => {
      const entry = mockConfig.find((c) => c.cle === cle)
      if (entry) entry.valeur = valeur
    })
    return new HttpResponse(null, { status: 204 })
  }),
]
