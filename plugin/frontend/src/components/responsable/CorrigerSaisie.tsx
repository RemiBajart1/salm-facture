import { useEtatHistorique } from '../../hooks/useEtatHistorique'
import styles from './Desktop.module.css'
import { SaisieCoordonnees } from '../gardien/SaisieCoordonnees'
import { FilAriane } from '../common/FilAriane'
import { SaisiePersonnes } from '../gardien/SaisiePersonnes'
import { SaisieSupplements } from '../gardien/SaisieSupplements'
import { Recapitulatif } from '../gardien/Recapitulatif'
import { Encaissement } from '../gardien/Encaissement'
import type { GardienStep } from '../../pages/GardienPage'

/**
 * Correction d'un séjour par le resp. location ou le trésorier, avec les écrans de saisie du gardien :
 * effectifs, suppléments puis génération de la facture.
 */
export function CorrigerSaisie({ sejourId, onClose, etapeInitiale = 'coordonnees' }: {
  sejourId: string
  onClose: () => void
  etapeInitiale?: GardienStep
}) {
  const [step, setStep] = useEtatHistorique<GardienStep>('correction', etapeInitiale, { neuf: true })
  // Revenir d'abord à la première étape retire les autres de l'historique.
  const fermer = () => { setStep(etapeInitiale); onClose() }

  const naviguer = (suivant: GardienStep) => {
    if (suivant === 'coordonnees' || suivant === 'personnes' || suivant === 'supplements' || suivant === 'recapitulatif' || suivant === 'encaissement') setStep(suivant)
    else fermer()
  }

  return (
    <div>
      <button type="button" className={styles.tblEdit} onClick={fermer}>Fermer la correction</button>
      <FilAriane step={step} onNavigate={naviguer} />
      {step === 'coordonnees'   && <SaisieCoordonnees onNavigate={naviguer} sejourId={sejourId} />}
      {step === 'personnes'     && <SaisiePersonnes onNavigate={naviguer} sejourId={sejourId} />}
      {step === 'supplements'   && <SaisieSupplements onNavigate={naviguer} sejourId={sejourId} />}
      {step === 'recapitulatif' && <Recapitulatif onNavigate={naviguer} sejourId={sejourId} />}
      {step === 'encaissement'  && <Encaissement onNavigate={naviguer} sejourId={sejourId} />}
    </div>
  )
}
