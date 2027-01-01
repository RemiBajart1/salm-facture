import { useState } from 'react'
import styles from './Desktop.module.css'
import { SaisiePersonnes } from '../gardien/SaisiePersonnes'
import { SaisieSupplements } from '../gardien/SaisieSupplements'
import { Recapitulatif } from '../gardien/Recapitulatif'
import { Encaissement } from '../gardien/Encaissement'
import type { GardienStep } from '../../pages/GardienPage'

/**
 * Correction d'un séjour par le resp. location ou le trésorier, avec les écrans de saisie du gardien :
 * effectifs, suppléments puis génération de la facture.
 */
export function CorrigerSaisie({ sejourId, onClose, etapeInitiale = 'personnes' }: {
  sejourId: string
  onClose: () => void
  etapeInitiale?: GardienStep
}) {
  const [step, setStep] = useState<GardienStep>(etapeInitiale)

  const naviguer = (suivant: GardienStep) => {
    if (suivant === 'personnes' || suivant === 'supplements' || suivant === 'recapitulatif' || suivant === 'encaissement') setStep(suivant)
    else onClose()
  }

  return (
    <div>
      <button type="button" className={styles.tblEdit} onClick={onClose}>Fermer la correction</button>
      {step === 'personnes'     && <SaisiePersonnes onNavigate={naviguer} sejourId={sejourId} />}
      {step === 'supplements'   && <SaisieSupplements onNavigate={naviguer} sejourId={sejourId} />}
      {step === 'recapitulatif' && <Recapitulatif onNavigate={naviguer} sejourId={sejourId} />}
      {step === 'encaissement'  && <Encaissement onNavigate={naviguer} sejourId={sejourId} />}
    </div>
  )
}
