import { useId, useState } from 'react'
import { filtrerSaisie, type FormatSaisie } from '../utils/saisie'

/**
 * Filtre d'un champ numérique et message à afficher à côté.
 * Le message reste tant que le champ n'est pas repris : la frappe suivante ne doit pas l'effacer.
 */
export function useSaisieNombre(format: FormatSaisie, valeur: string, refus?: string) {
  const id = useId()
  const [erreur, setErreur] = useState('')
  /** Valeur à laquelle le message se rapporte */
  const [concernee, setConcernee] = useState(valeur)
  const [affichee, setAffichee] = useState(valeur)

  // Champ vidé ou rempli par l'écran (ajout réussi, recopie) : le message n'a plus d'objet.
  if (valeur !== affichee) {
    setAffichee(valeur)
    // « 05 » réécrit « 5 » reste la même saisie : l'avertissement doit rester lisible.
    const memeNombre = valeur !== '' && Number(valeur) === Number(concernee)
    if (valeur !== concernee && !memeNombre) setErreur('')
  }

  const message = refus || erreur
  const signaler = (texte: string, valeurConcernee: string) => {
    setErreur(texte)
    setConcernee(valeurConcernee)
  }

  return {
    filtrer: (brut: string) => {
      const saisie = filtrerSaisie(brut, format)
      if (saisie.erreur || brut === '') signaler(saisie.erreur, saisie.valeur)
      else setConcernee(saisie.valeur)
      return saisie.valeur
    },
    signaler,
    effacer: () => setErreur(''),
    aria: message ? { 'aria-invalid': true, 'aria-describedby': id } : {},
    message: message ? <span id={id} role="alert" className="erreur-saisie">{message}</span> : null,
  }
}
