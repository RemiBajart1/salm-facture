import { useSearchParams } from 'react-router'

/** Onglet courant lu dans l'URL (`?onglet=`), pour y accéder par un lien. Le premier est celui par défaut. */
export function useOnglet<T extends string>(onglets: readonly [T, ...T[]]) {
  const [params, setParams] = useSearchParams()
  const demande = params.get('onglet')
  const onglet = onglets.find((o) => o === demande) ?? onglets[0]
  const choisir = (suivant: T) => setParams((actuels) => {
    actuels.set('onglet', suivant)
    return actuels
  }, { replace: true })
  return [onglet, choisir] as const
}
