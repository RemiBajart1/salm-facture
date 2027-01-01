/** Émoji ou symbole décoratif, ignoré par les lecteurs d'écran. */
export function Icone({ children }: { children: string }) {
  return <span aria-hidden="true">{children}</span>
}
