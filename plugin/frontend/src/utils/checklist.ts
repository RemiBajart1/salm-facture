import type { ChecklistItem, TypeChecklistItem } from '../types'

interface BorneReleve {
  max: number
  refus: string
  /** Absent : simple champ de saisie, sans boutons − / + */
  boutons?: { pas: number; retirer: string; ajouter: string }
}

const POUBELLE: BorneReleve = {
  max: 10,
  refus: 'Écrivez un nombre de poubelles entre 0 et 10.',
  boutons: { pas: 1, retirer: 'Retirer une poubelle', ajouter: 'Ajouter une poubelle' },
}

/** Relevés entiers de 0 à max ; le serveur applique les mêmes bornes. */
export const BORNES_RELEVE: Partial<Record<TypeChecklistItem, BorneReleve>> = {
  LITRES: {
    max: 40000,
    refus: 'Écrivez un nombre de litres entre 0 et 40 000 (exemple : 1200).',
    boutons: { pas: 100, retirer: 'Retirer 100 litres', ajouter: 'Ajouter 100 litres' },
  },
  TEMPERATURE: {
    max: 99,
    refus: 'Écrivez une température entre 0 et 99 °C (exemple : 55).',
  },
  POUBELLES: POUBELLE,
  POUBELLES_ORDURES: POUBELLE,
  POUBELLES_RECYCLABLE: POUBELLE,
}

export const libelleAvecUnite = (item: Pick<ChecklistItem, 'libelle' | 'type'>) =>
  item.type === 'TEMPERATURE' ? `${item.libelle} (°C)` : item.libelle
