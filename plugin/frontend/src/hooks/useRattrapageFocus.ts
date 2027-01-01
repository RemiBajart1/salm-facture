import { useEffect, type RefObject } from 'react'

/**
 * Quand l'élément qui a le focus disparaît (formulaire refermé, ligne supprimée, changement d'étape),
 * le navigateur le renvoie sur `body` et l'utilisateur au clavier repart du début de la page.
 * On le replace sur le titre du plus proche bloc encore affiché.
 */
export function useRattrapageFocus(ref: RefObject<HTMLElement | null>) {
  useEffect(() => {
    const racine = ref.current!
    let ancetres: HTMLElement[] = []
    let dernier: Element | null = null

    const memoriser = (cible: EventTarget | null) => {
      if (!(cible instanceof HTMLElement) || !racine.contains(cible)) return
      dernier = cible
      ancetres = []
      for (let el = cible.parentElement; el && el !== racine; el = el.parentElement) ancetres.push(el)
    }
    const surFocus = (e: FocusEvent) => memoriser(e.target)

    const observateur = new MutationObserver(() => {
      if (!dernier || dernier.isConnected || document.activeElement !== document.body) return
      const bloc = ancetres.find((el) => el.isConnected) ?? racine
      const cible = bloc.querySelector<HTMLElement>('h1, h2, h3') ?? bloc
      if (!cible.hasAttribute('tabindex')) cible.setAttribute('tabindex', '-1')
      cible.focus()
    })

    memoriser(document.activeElement)
    racine.addEventListener('focusin', surFocus)
    observateur.observe(racine, { childList: true, subtree: true })
    return () => {
      racine.removeEventListener('focusin', surFocus)
      observateur.disconnect()
    }
  }, [ref])
}
