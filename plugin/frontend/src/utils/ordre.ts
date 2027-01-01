/** Échange l'élément idx avec son voisin et retourne les identifiants dans le nouvel ordre. */
export function deplacer(elements: { id: string }[], idx: number, delta: number): string[] {
  const ids = elements.map((e) => e.id)
  ;[ids[idx], ids[idx + delta]] = [ids[idx + delta]!, ids[idx]!]
  return ids
}
