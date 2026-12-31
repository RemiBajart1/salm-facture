/**
 * Utilitaires de calcul — logique métier côté client (pour affichage temps réel).
 * Les calculs officiels restent côté backend.
 * Ces fonctions reproduisent les règles des specs-fonctionnelles.md §4.
 */

import type { SejourCategorie, CalculHebergementResult, NuitEffectifs, JourneeEffectifs } from '../types'

const PREFIXE_JOURNEE = 'Présence journée'

/** Option du catalogue réservée aux journées sans nuitée. */
export function estChauffage(libelle: string): boolean {
  return libelle.startsWith('Chauffage')
}

/** Une catégorie « présence journée » ne compte ni en nuitées ni dans le minimum (§4.1 bis). */
export function estJournee(nom: string): boolean {
  return nom.startsWith(PREFIXE_JOURNEE)
}

/**
 * Calcule l'hébergement en temps réel (affichage G2), nuit par nuit.
 * §4.1 : si le total d'une nuit est sous le minimum, on facture minimum × prix de référence.
 * Les présences journée sont ignorées.
 */
export function calculerHebergement(
  categories: SejourCategorie[],
  nuits: NuitEffectifs[],
  minPersonnesTotal: number,
  prixForfaitReference: number,
): CalculHebergementResult {
  const nuitees = categories.filter((c) => !estJournee(c.nom))
  const details = nuits.map((nuit, index) => {
    const effectif = (id: string) => nuit.categories.find((c) => c.categorieId === id)?.nb ?? 0
    const totalReel = nuitees.reduce((sum, c) => sum + effectif(c.id), 0)
    const montantReel = nuitees.reduce((sum, c) => sum + effectif(c.id) * c.prixNuit, 0)
    const forfait = totalReel < minPersonnesTotal
    return {
      nuit: index + 1,
      montantReel,
      totalReel,
      montantFacture: forfait ? minPersonnesTotal * prixForfaitReference : montantReel,
      forfait,
    }
  })

  return {
    montantTotal: details.reduce((sum, d) => sum + d.montantFacture, 0),
    forfaitApplique: details.some((d) => d.forfait),
    minPersonnesTotal,
    details,
  }
}

/** §4.1 bis : journée sans nuitée, au moins `minPersonnes` au tarif « Présence journée » */
export function calculerJournee(
  categories: SejourCategorie[],
  journees: JourneeEffectifs[],
  minPersonnes: number,
) {
  const presences = categories.filter((c) => estJournee(c.nom))
  const lignes = journees.flatMap((j) => j.categories)
  const nb = (id: string) => lignes.filter((l) => l.categorieId === id).reduce((s, l) => s + l.nb, 0)
  const total = presences.reduce((s, c) => s + nb(c.id), 0)
  const forfait = total < minPersonnes
  const montant = forfait
    ? minPersonnes * (presences[0]?.prixNuit ?? 0)
    : presences.reduce((s, c) => s + nb(c.id) * c.prixNuit, 0)
  return { total, forfait, montant }
}

/** §4.3 : nuitées adultes (somme de toutes les nuits) × taxe (défaut 0,88 €) */
export function calculerTaxeSejour(nuiteesAdultes: number, tauxAdulteNuit = 0.88): number {
  return nuiteesAdultes * tauxAdulteNuit
}

/** §4.3 extension : nuitées enfants × taxe (défaut 0 €) */
export function calculerTaxeSejourEnfants(nuiteesEnfants: number, tauxEnfantNuit = 0): number {
  return nuiteesEnfants * tauxEnfantNuit
}

/**
 * Calcule le forfait énergie.
 * §4.2 : min(nb_nuits, energie_nb_nuits) × energie_prix_nuit (défaut 2 × 80 €)
 */
export function calculerEnergie(
  nbNuits: number,
  energieNbNuits = 2,
  energiePrixNuit = 80,
): number {
  return Math.min(nbNuits, energieNbNuits) * energiePrixNuit
}

/** Formate un montant en euros avec 2 décimales */
export function formatEuros(montant: number): string {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: 2,
  }).format(montant)
}

/**
 * Prix de la catégorie de référence du forfait. Même règle que le backend : à défaut,
 * le tarif plein (la catégorie la plus chère du séjour).
 */
export function prixForfaitReference(
  categories: { tarifPersonneId?: string; prixNuit: number }[],
  tarifForfaitCategorieId?: string | null,
): number {
  const reference = categories.find((c) => c.tarifPersonneId !== undefined && c.tarifPersonneId === tarifForfaitCategorieId)
  return reference?.prixNuit ?? Math.max(0, ...categories.map((c) => c.prixNuit))
}

/** « 2 nuits », ou « Journée » pour un séjour sans nuitée. */
export function formatDuree(nbNuits: number): string {
  if (nbNuits === 0) return 'Journée'
  return `${nbNuits} nuit${nbNuits > 1 ? 's' : ''}`
}
