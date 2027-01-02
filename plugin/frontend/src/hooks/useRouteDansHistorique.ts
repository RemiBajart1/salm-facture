import { useEffect, useRef } from 'react'
import { useLocation, useNavigate, useNavigationType } from 'react-router'
import { useEtatHistorique } from './useEtatHistorique'

/**
 * Dans une page du site le routeur reste en mémoire : ses écrans sont reportés dans l'historique
 * pour que « précédent » les retrouve.
 */
export function useRouteDansHistorique(actif: boolean) {
  const { pathname, search } = useLocation()
  // L'onglet est dans la chaîne de requête : il fait partie de l'écran.
  const adresse = pathname + search
  const navigate = useNavigate()
  const type = useNavigationType()
  const [route, setRoute] = useEtatHistorique<string | null>('route', null)
  const affichee = useRef(adresse)
  // `navigate` change à chaque écran : le suivre rejouerait l'ancienne route et bouclerait.
  const aller = useRef(navigate)

  useEffect(() => {
    affichee.current = adresse
    aller.current = navigate
    // Une redirection remplace l'entrée : sinon « précédent » y retomberait sans fin.
    if (actif) setRoute(adresse, { remplacer: type !== 'PUSH' })
  }, [actif, adresse, type, navigate, setRoute])

  useEffect(() => {
    if (actif && route !== null && route !== affichee.current) aller.current(route, { replace: true })
  }, [actif, route])
}
