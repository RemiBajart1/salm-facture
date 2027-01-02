import { useEffect, useRef } from 'react'

/**
 * Le bouton de retrait disparaît avec sa photo : le focus passe à la photo suivante,
 * ou au choix d'une photo quand il n'en reste plus.
 */
export function useFocusApresRetrait(nombre: number) {
  const zone = useRef<HTMLDivElement>(null)
  const rang = useRef<number | null>(null)
  const precedent = useRef(nombre)
  useEffect(() => {
    // Un retrait en échec laisse un rang en attente : un ajout ne doit pas déplacer le focus.
    const diminue = nombre < precedent.current
    precedent.current = nombre
    if (!diminue) rang.current = null
    if (rang.current === null) return
    const boutons = zone.current?.querySelectorAll<HTMLElement>('[data-retirer]') ?? []
    const cible = boutons[Math.min(rang.current, boutons.length - 1)]
      ?? zone.current?.querySelector<HTMLElement>('input[type="file"]')
    cible?.focus()
    rang.current = null
  }, [nombre])
  return { zone, retenir: (retire: number) => { rang.current = retire } }
}
