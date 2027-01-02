import { useEffect, useRef } from 'react'
import { useEtatHistorique } from './useEtatHistorique'

/** Le bouton « précédent » du navigateur ferme la fenêtre au lieu de quitter l'écran. */
export function useRetourFerme(cle: string, ouvert: boolean, fermer: () => void) {
  const [marquee, setMarquee] = useEtatHistorique(cle, false)
  const etat = useRef({ ouvert, fermer })
  useEffect(() => { etat.current = { ouvert, fermer } })

  // Fermée par son bouton, la fenêtre retire aussi son entrée d'historique.
  useEffect(() => { setMarquee(ouvert) }, [ouvert, setMarquee])
  useEffect(() => { if (!marquee && etat.current.ouvert) etat.current.fermer() }, [marquee])
}
