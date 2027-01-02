import { expect, test, type Browser, type Locator, type Page } from '@playwright/test'
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs'

/**
 * Facturation de bout en bout : gardien et trésorier dans le navigateur, contrôle du texte des PDF.
 * Comptes attendus : « gardien », « resp_location », « tresorier », même mot de passe.
 */
const MOT_DE_PASSE = process.env.E2E_WP_PASSWORD ?? ''

const jour = (decalage: number) => new Date(Date.now() + decalage * 86_400_000).toISOString().slice(0, 10)

async function connecter(browser: Browser, compte: string): Promise<Page> {
  const page = await (await browser.newContext({ locale: 'fr-FR' })).newPage()
  await page.goto('/wp-login.php')
  await page.locator('#user_login').fill(compte)
  await page.locator('#user_pass').fill(MOT_DE_PASSE)
  await page.locator('#wp-submit').click()
  await page.waitForURL(/wp-admin/)
  await page.goto('/wp-admin/admin.php?page=locagest')
  page.on('dialog', (dialogue) => dialogue.accept())
  return page
}

/** Appel direct de l'API avec le jeton de la page : prépare les données et relit les documents. */
async function api<T>(page: Page, methode: string, chemin: string, corps?: unknown): Promise<T> {
  const reponse = await page.evaluate(async ({ methode, chemin, corps }) => {
    const config = (window as unknown as { locagestConfig: { apiBase: string; token: string } }).locagestConfig
    const r = await fetch(config.apiBase + chemin, {
      method: methode,
      headers: { Authorization: `Bearer ${config.token}`, 'Content-Type': 'application/json' },
      body: corps ? JSON.stringify(corps) : undefined,
    })
    return { statut: r.status, texte: await r.text() }
  }, { methode, chemin, corps })
  expect(reponse.statut, `${methode} ${chemin} : ${reponse.texte}`).toBeLessThan(300)
  return JSON.parse(reponse.texte) as T
}

interface Doc { numero: string; type: string; statut: string; montant_total: string; pdf_url: string }
interface FactureApi { numero: string; statut: string; solde: number; documents: Doc[] }

async function textePdf(page: Page, url: string): Promise<string> {
  const reponse = await page.request.get(url)
  expect(reponse.ok(), `PDF : ${reponse.status()}`).toBeTruthy()
  const pdf = await getDocument({ data: new Uint8Array(await reponse.body()) }).promise
  let texte = ''
  for (let i = 1; i <= pdf.numPages; i++) {
    const contenu = await (await pdf.getPage(i)).getTextContent()
    texte += contenu.items.map((item) => ('str' in item ? item.str : '')).join(' ') + ' '
  }
  return texte.replace(/\s+/g, ' ')
}

const facture = (page: Page, id: number) => api<FactureApi>(page, 'GET', `/sejours/${id}/facture`)
const pdfDe = async (page: Page, id: number, numero: string) => {
  const doc = (await facture(page, id)).documents.find((d) => d.numero === numero)
  expect(doc, `document ${numero}`).toBeTruthy()
  return textePdf(page, doc!.pdf_url)
}

const bouton = (page: Page | Locator, nom: string | RegExp) => page.getByRole('button', { name: nom })

let resp: Page
let sejourId: number

test.beforeAll(async ({ browser }) => {
  expect(MOT_DE_PASSE, 'E2E_WP_PASSWORD').not.toBe('')
  resp = await connecter(browser, 'resp_location')
  const tarifs = await api<{ id: number }[]>(resp, 'GET', '/admin/tarifs')
  const sejour = await api<{ id: number }>(resp, 'POST', '/sejours', {
    date_debut: jour(-1), date_fin: jour(1), objet_sejour: 'Parcours E2E',
    locataire: { nom: 'Association Exemple', email: `e2e-${Date.now()}@example.test`, adresse: '1 rue Initiale' },
    categories: [{ tarif_personne_id: tarifs[0]!.id, nb_previsionnel: 50 }],
    tarif_forfait_categorie_id: tarifs[0]!.id,
  })
  sejourId = Number(sejour.id)
  await api(resp, 'POST', `/sejours/${sejourId}/confirmer`, {})
})

test('facture, remplacement, encaissement, avoir, remboursement et erreur administrative', async ({ browser }) => {
  const gardien = await connecter(browser, 'gardien')

  // ── Saisie et première facture
  await bouton(gardien, /Association Exemple|Parcours E2E/).first().click()
  await expect(gardien.getByRole('navigation', { name: 'Étapes de la facturation' })).toContainText('Récapitulatif')
  await gardien.getByLabel('Adresse de facturation').fill('1 rue Initiale, Saisie par le gardien')
  await bouton(gardien, /Suivant — Participants/).click()
  await bouton(gardien, /Suivant — Suppléments/).click()
  await bouton(gardien, /Suivant — Récapitulatif/).click()
  await bouton(gardien, 'Établir sans envoyer').click()
  await expect(bouton(gardien, 'Corriger la facture')).toBeVisible()
  await expect(gardien.getByText(/proforma/i)).toHaveCount(0)

  const premiere = await facture(gardien, sejourId)
  expect(premiere.statut).toBe('EMISE')
  const pdf1 = await pdfDe(gardien, sejourId, premiere.numero)
  expect(pdf1).toContain(`Facture ${premiere.numero}`)
  expect(pdf1).toContain('Association Exemple')
  expect(pdf1).toContain('1 rue Initiale, Saisie par le gardien')
  expect(pdf1).toContain('TVA non applicable, art. 293 B du CGI')
  expect(pdf1).toContain('Total à régler')
  expect(pdf1).not.toContain('Annule et remplace')

  // ── Correction d'une facture émise
  await bouton(gardien, 'Corriger la facture').click()
  await bouton(gardien, /Suivant — Participants/).click()
  await bouton(gardien, /Suivant — Suppléments/).click()
  await bouton(gardien, /Suivant — Récapitulatif/).click()
  await bouton(gardien, 'Établir sans envoyer').click()
  await expect(bouton(gardien, 'Corriger la facture')).toBeVisible()

  const seconde = await facture(gardien, sejourId)
  expect(seconde.numero).not.toBe(premiere.numero)
  expect(await pdfDe(gardien, sejourId, seconde.numero)).toContain(`Annule et remplace la facture ${premiere.numero}`)

  // ── Encaissement en espèces
  await bouton(gardien, /Encaisser/).click()
  await gardien.getByText('Espèces').click()
  await bouton(gardien, /Confirmer l'encaissement/).click()
  await expect(gardien.getByText(/réglée/i).first()).toBeVisible()

  const payee = await facture(gardien, sejourId)
  expect(payee.statut).toBe('PAYEE')
  expect(payee.numero).toBe(seconde.numero)
  const pdfPayee = await pdfDe(gardien, sejourId, payee.numero)
  expect(pdfPayee).toMatch(/facture acquittée/i)
  expect(pdfPayee).not.toContain('Total à régler')
  expect(pdfPayee).toContain('Espèces')

  // ── Trop-perçu : avoir partiel par le trésorier
  const tresorier = await connecter(browser, 'tresorier')
  const ouvrirFiche = async () => {
    await tresorier.reload()
    await bouton(tresorier, /Séjours & factures/).click()
    await bouton(tresorier, /Voir/).first().click()
  }
  await ouvrirFiche()
  await bouton(tresorier, 'Encaisser ou corriger la facture').click()
  await bouton(tresorier, 'Corriger la facture').click()
  await bouton(tresorier, /Suivant — Participants/).click()
  // Cinq personnes de moins chaque nuit
  await expect(tresorier.getByLabel("Nombre d'adultes").first()).toBeVisible()
  for (const champ of await tresorier.getByLabel(/^Nombre d(e |'adultes)/).all()) await champ.fill('45')
  await bouton(tresorier, /Suivant — Suppléments/).click()
  await bouton(tresorier, /Suivant — Récapitulatif/).click()
  await bouton(tresorier, 'Établir sans envoyer').click()

  await expect.poll(async () => (await facture(tresorier, sejourId)).documents.map((d) => d.type)).toContain('AVOIR')
  const avoir = (await facture(tresorier, sejourId)).documents.find((d) => d.type === 'AVOIR')!
  expect(avoir.numero).toMatch(/^AV-\d{4}-\d{3}$/)
  const pdfAvoir = await pdfDe(tresorier, sejourId, avoir.numero)
  expect(pdfAvoir).toContain(`Avoir sur facture n° ${payee.numero}`)
  expect(pdfAvoir).toContain('Net à créditer')

  // ── Remboursement
  await ouvrirFiche()
  await bouton(tresorier, 'Noter le remboursement').click()
  await expect.poll(async () => (await facture(tresorier, sejourId)).solde).toBe(0)
  expect(await pdfDe(tresorier, sejourId, avoir.numero)).toMatch(/remboursement/i)

  // ── Erreur administrative : avoir total à l'ancienne adresse, nouvelle facture à la nouvelle
  await ouvrirFiche()
  await bouton(tresorier, 'Encaisser ou corriger la facture').click()
  await bouton(tresorier, 'Corriger la facture').click()
  await bouton(tresorier, /Suivant — Participants/).click()
  await bouton(tresorier, /Suivant — Suppléments/).click()
  await bouton(tresorier, /Suivant — Récapitulatif/).click()
  await tresorier.getByRole('radio', { name: /Erreur administrative/ }).check()
  await tresorier.getByLabel('Adresse', { exact: true }).fill('2 avenue Corrigée')
  const avant = await facture(tresorier, sejourId)
  await bouton(tresorier, 'Établir sans envoyer').click()

  await expect.poll(async () => (await facture(tresorier, sejourId)).numero).not.toBe(avant.numero)
  const apres = await facture(tresorier, sejourId)
  expect(apres.statut).toBe('PAYEE')
  expect(apres.solde).toBe(0)
  const avoirTotal = apres.documents.filter((d) => d.type === 'AVOIR').at(-1)!
  const pdfAvoirTotal = await pdfDe(tresorier, sejourId, avoirTotal.numero)
  expect(pdfAvoirTotal).toContain('1 rue Initiale')
  expect(pdfAvoirTotal).not.toContain('2 avenue Corrigée')
  expect(await pdfDe(tresorier, sejourId, apres.numero)).toContain('2 avenue Corrigée')

  // Copie des PDF pour relecture visuelle
  if (process.env.E2E_PDF_DIR) {
    const { writeFile } = await import('node:fs/promises')
    for (const doc of apres.documents) {
      await writeFile(`${process.env.E2E_PDF_DIR}/${doc.numero}.pdf`, await (await tresorier.request.get(doc.pdf_url)).body())
    }
  }
})
