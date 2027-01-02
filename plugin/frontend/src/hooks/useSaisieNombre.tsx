import { useId, useState } from 'react'
import { filtrerSaisie, type FormatSaisie } from '../utils/saisie'

/**
 * Filtre d'un champ numérique et message à afficher à côté.
 * Le message reste tant que le champ n'est pas repris : la frappe suivante ne doit pas l'effacer.
 */
export function useSaisieNombre(format: FormatSaisie) {
  const id = useId()
  const [erreur, setErreur] = useState('')

  return {
    filtrer: (brut: string) => {
      const saisie = filtrerSaisie(brut, format)
      if (saisie.erreur || brut === '') setErreur(saisie.erreur)
      return saisie.valeur
    },
    signaler: setErreur,
    effacer: () => setErreur(''),
    aria: erreur ? { 'aria-invalid': true, 'aria-describedby': id } : {},
    message: erreur ? <span id={id} role="alert" className="erreur-saisie">{erreur}</span> : null,
  }
}
