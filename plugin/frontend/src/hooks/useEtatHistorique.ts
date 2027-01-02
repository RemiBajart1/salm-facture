import { useCallback, useEffect, useRef, useState } from 'react'

/** Ce que l'application ajoute à `history.state`, sans toucher à l'URL ni à l'état du routeur. */
interface Marque {
  rang: number
  valeurs: Record<string, unknown>
  /** Par clé, les valeurs déjà traversées et le rang de leur entrée. */
  piles: Record<string, { valeur: unknown; rang: number }[]>
}

const marque = (): Marque => window.history.state?.locagest ?? { rang: 0, valeurs: {}, piles: {} }
const identiques = (a: unknown, b: unknown) => JSON.stringify(a) === JSON.stringify(b)
const lire = <T,>(cle: string, initiale: T): T => cle in marque().valeurs ? marque().valeurs[cle] as T : initiale

/** Dernière marque connue, pour la rendre à une entrée créée hors de l'application. */
let derniere = marque()

const ecrire = (locagest: Marque, methode: 'pushState' | 'replaceState') => {
  derniere = locagest
  window.history[methode]({ ...window.history.state, locagest }, '')
}

/** Un recul demandé mais pas encore effectué : un double clic ne doit pas reculer deux fois. */
let recul = false

/**
 * `useState` que le bouton « précédent » du navigateur sait remonter : chaque nouvelle valeur ajoute
 * une entrée d'historique. Revenir à une valeur déjà traversée recule au lieu d'en ajouter une.
 * La valeur doit être sérialisable. Avec `neuf`, la valeur gardée par l'historique est ignorée à l'ouverture.
 */
export function useEtatHistorique<T>(cle: string, initiale: T, { neuf = false } = {}) {
  const defaut = useRef(initiale)
  const [valeur, setValeur] = useState<T>(() => neuf ? initiale : lire(cle, initiale))
  // L'écran affiché fait foi : le routeur peut réécrire l'entrée courante sans notre marque.
  const affichee = useRef(valeur)
  const ouvertNeuf = useRef(neuf)

  useEffect(() => {
    // Toute entrée de l'application porte une marque : on la distingue d'une ancre de la page.
    const { valeurs } = marque()
    if (ouvertNeuf.current) ecrire({ ...marque(), valeurs: { ...valeurs, [cle]: defaut.current } }, 'replaceState')
    else if (!window.history.state?.locagest) ecrire(marque(), 'replaceState')
    else derniere = marque()

    const relire = (e: PopStateEvent) => {
      recul = false
      // Ancre du thème (lien d'évitement, haut de page) : la nouvelle entrée garde l'écran courant.
      if (e.state === null) {
        if (window.history.state === null) ecrire({ ...derniere, rang: derniere.rang + 1 }, 'replaceState')
        return
      }
      derniere = marque()
      affichee.current = lire(cle, defaut.current)
      setValeur(affichee.current)
    }
    window.addEventListener('popstate', relire)
    return () => window.removeEventListener('popstate', relire)
  }, [cle])

  const changer = useCallback((suivante: T, { remplacer = false } = {}) => {
    const actuelle = affichee.current
    if (recul || identiques(actuelle, suivante)) return
    const { rang, valeurs, piles } = marque()
    const pile = piles[cle] ?? []
    const traversee = [...pile].reverse().find((p) => identiques(p.valeur, suivante))
    if (traversee && !remplacer) {
      recul = true
      window.history.go(traversee.rang - rang)
      return
    }
    const locagest: Marque = {
      rang: remplacer ? rang : rang + 1,
      valeurs: { ...valeurs, [cle]: suivante },
      piles: remplacer ? piles : { ...piles, [cle]: [...pile, { valeur: actuelle, rang }] },
    }
    ecrire(locagest, remplacer ? 'replaceState' : 'pushState')
    affichee.current = suivante
    setValeur(suivante)
  }, [cle])

  return [valeur, changer] as const
}
