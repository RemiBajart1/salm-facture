import contenu from './versions.json'

export interface Version {
  version: string
  /** AAAA-MM-JJ */
  date: string
  lignes: string[]
}

/** Vide dans le dépôt : rempli par le pipeline de déploiement, la version la plus récente d'abord. */
export const VERSIONS: Version[] = contenu
