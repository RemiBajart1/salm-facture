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

/** Un recul demandé mais pas encore effectué : un double clic ne doit pas reculer deux fois. */
let recul = false

/**
 * `useState` que le bouton « précédent » du navigateur sait remonter : chaque nouvelle valeur ajoute
 * une entrée d'historique. Revenir à une valeur déjà traversée recule au lieu d'en ajouter une.
 * La valeur doit être sérialisable.
 */
export function useEtatHistorique<T>(cle: string, initiale: T) {
  const defaut = useRef(initiale)
  const [valeur, setValeur] = useState<T>(() => lire(cle, initiale))

  useEffect(() => {
    const relire = () => { recul = false; setValeur(lire(cle, defaut.current)) }
    window.addEventListener('popstate', relire)
    return () => window.removeEventListener('popstate', relire)
  }, [cle])

  const changer = useCallback((suivante: T, { remplacer = false } = {}) => {
    const actuelle = lire(cle, defaut.current)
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
    window.history[remplacer ? 'replaceState' : 'pushState']({ ...window.history.state, locagest }, '')
    setValeur(suivante)
  }, [cle])

  return [valeur, changer] as const
}
