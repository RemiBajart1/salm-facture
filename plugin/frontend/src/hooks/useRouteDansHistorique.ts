import { useEffect, useRef } from 'react'
import { useLocation, useNavigate, useNavigationType } from 'react-router'
import { useEtatHistorique } from './useEtatHistorique'

/**
 * Dans une page du site le routeur reste en mémoire : ses écrans sont reportés dans l'historique
 * pour que « précédent » les retrouve.
 */
export function useRouteDansHistorique(actif: boolean) {
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const type = useNavigationType()
  const [route, setRoute] = useEtatHistorique<string | null>('route', null)
  const affichee = useRef(pathname)
  // `navigate` change à chaque écran : le suivre rejouerait l'ancienne route et bouclerait.
  const aller = useRef(navigate)

  useEffect(() => {
    affichee.current = pathname
    aller.current = navigate
    // Une redirection remplace l'entrée : sinon « précédent » y retomberait sans fin.
    if (actif) setRoute(pathname, { remplacer: type !== 'PUSH' })
  }, [actif, pathname, type, navigate, setRoute])

  useEffect(() => {
    if (actif && route !== null && route !== affichee.current) aller.current(route, { replace: true })
  }, [actif, route])
}
