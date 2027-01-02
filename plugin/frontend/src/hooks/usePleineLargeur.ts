import { useLayoutEffect } from 'react'
import { MOBILE, useMediaQuery } from './useMediaQuery'

const PROPRIETES = ['margin-left', 'margin-right', 'width', 'max-width']

/**
 * Sur mobile, étend l'application sur toute la largeur de l'écran, quelles que soient les marges
 * du thème du site (ou de wp-admin) qui l'entourent.
 */
export function usePleineLargeur() {
  const mobile = useMediaQuery(MOBILE)

  useLayoutEffect(() => {
    const racine = document.getElementById('locagest-root')
    if (!racine || !mobile) return

    const retirer = () => PROPRIETES.forEach((p) => racine.style.removeProperty(p))
    // `important` : certains thèmes centrent leurs blocs avec des marges elles-mêmes `!important`.
    const poser = (propriete: string, valeur: string) => racine.style.setProperty(propriete, valeur, 'important')
    const ajuster = () => {
      retirer()
      const marge = parseFloat(getComputedStyle(racine).marginLeft) || 0
      poser('margin-left', `${marge - racine.getBoundingClientRect().left}px`)
      poser('margin-right', '0px')
      poser('width', `${document.documentElement.clientWidth}px`)
      poser('max-width', 'none')
    }

    ajuster()
    window.addEventListener('resize', ajuster)
    return () => {
      window.removeEventListener('resize', ajuster)
      retirer()
    }
  }, [mobile])
}
