import { useEffect, useState } from 'react'

export const MOBILE = '(max-width: 767px)'

/** Suit une media query ; faux là où `matchMedia` n'existe pas. */
export function useMediaQuery(requete: string): boolean {
  const [correspond, setCorrespond] = useState(() => window.matchMedia?.(requete).matches ?? false)

  useEffect(() => {
    const media = window.matchMedia?.(requete)
    if (!media) return
    const suivre = () => setCorrespond(media.matches)
    suivre()
    media.addEventListener('change', suivre)
    return () => media.removeEventListener('change', suivre)
  }, [requete])

  return correspond
}
