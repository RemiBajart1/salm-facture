/** Répartition des réglages du site entre les sous-onglets de la configuration. */
const FACTURATION = new Set([
  'nom_association', 'adresse_facturation', 'iban', 'siret', 'telephone_facturation', 'delai_reglement_jours',
  'energie_nb_nuits', 'energie_prix_nuit', 'taxe_adulte_nuit', 'taxe_enfant_nuit',
  'min_personnes_defaut', 'min_personnes_journee', 'prix_journee_seule', 'prix_carte_membre',
])

export const estReglageBon = (cle: string) => cle.startsWith('bon_')
export const estReglageFacturation = (cle: string) => FACTURATION.has(cle)
/** Tout réglage non classé reste visible ici. */
export const estReglageGeneral = (cle: string) => !estReglageBon(cle) && !estReglageFacturation(cle)
