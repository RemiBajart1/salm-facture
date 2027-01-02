/** Saisie des nombres : les caractères non admis sont ignorés, avec un message qui dit lesquels. */

export type FormatSaisie = 'entier' | 'montant' | 'telephone'

const EXEMPLE: Record<FormatSaisie, string> = {
  entier:    'Chiffres uniquement.',
  montant:   'Chiffres uniquement (exemple : 12,50).',
  telephone: 'Chiffres, espaces et « + » uniquement.',
}

/** Réglages du site qui attendent un nombre (la liste du serveur est dans AdminController). */
export const REGLAGES_NOMBRE: Record<string, FormatSaisie> = {
  min_personnes_defaut:  'entier',
  min_personnes_journee: 'entier',
  energie_nb_nuits:      'entier',
  delai_reglement_jours: 'entier',
  garde_rappel_1_jours:  'entier',
  garde_rappel_2_jours:  'entier',
  energie_prix_nuit:     'montant',
  taxe_adulte_nuit:      'montant',
  taxe_enfant_nuit:      'montant',
  prix_journee_seule:    'montant',
  prix_carte_membre:     'montant',
}

export function filtrerSaisie(brut: string, format: FormatSaisie): { valeur: string; erreur: string } {
  if (format === 'telephone') {
    const valeur = brut.replace(/[^\d +().-]/g, '')
    return { valeur, erreur: valeur === brut ? '' : EXEMPLE.telephone }
  }
  // Espaces de milliers et « € » recopiés avec un montant : retirés sans message.
  let texte = brut.replace(/[\s€]/g, '')
  // « 1.234,50 » collé : les points séparent les milliers.
  if (format === 'montant' && /^-?\d{1,3}(\.\d{3})+,\d{0,2}$/.test(texte)) texte = texte.replace(/\./g, '')
  // Entier collé avec des décimales : « 2,5 » donne 2, jamais 25.
  let valeur = format === 'entier' ? texte.replace(/[.,].*$/, '').replace(/\D/g, '') : texte.replace(/[^\d.,]/g, '')
  let erreur = ''
  if (texte.includes('-')) erreur = 'Pas de nombre négatif : le signe « - » a été ignoré.'
  else if (format === 'entier' && /[.,]/.test(texte)) erreur = 'Nombre entier : pas de virgule. Vérifiez la valeur.'
  else if (valeur !== texte) erreur = EXEMPLE[format]

  if (format === 'montant') {
    const [, avant = valeur, separateur = '', apres = ''] = /^([^.,]*)([.,])(.*)$/.exec(valeur) ?? []
    const decimales = apres.replace(/[.,]/g, '')
    if (decimales.length < apres.length) erreur ||= 'Une seule virgule est admise.'
    if (decimales.length > 2) erreur ||= 'Deux chiffres après la virgule au maximum.'
    valeur = avant + separateur + decimales.slice(0, 2)
  }
  return { valeur, erreur }
}

/** Montant saisi (virgule ou point), ou `null` s'il est vide ou illisible. */
export function lireMontant(texte: string): number | null {
  const normalise = texte.trim().replace(',', '.')
  const montant = Number(normalise)
  return normalise === '' || Number.isNaN(montant) || montant < 0 ? null : montant
}
