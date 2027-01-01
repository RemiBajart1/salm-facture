import { useState } from 'react'
import type { Facture } from '../types'
import styles from './Pages.module.css'
import { AccueilGardien } from '../components/gardien/AccueilGardien'
import { SaisiePersonnes } from '../components/gardien/SaisiePersonnes'
import { SaisieSupplements } from '../components/gardien/SaisieSupplements'
import { Recapitulatif } from '../components/gardien/Recapitulatif'
import { Encaissement } from '../components/gardien/Encaissement'
import { SuccesPage } from '../components/gardien/SuccesPage'
import { Checklist } from '../components/gardien/Checklist'
import { ReservationGardien } from '../components/gardien/ReservationGardien'

export type GardienStep =
  | 'accueil'
  | 'personnes'
  | 'supplements'
  | 'recapitulatif'
  | 'encaissement'
  | 'succes'
  | 'checklist'
  | 'reservation'

const STEPS_WITH_STEPPER: GardienStep[] = ['personnes', 'supplements', 'recapitulatif']
const STEP_ORDER: GardienStep[]         = ['personnes', 'supplements', 'recapitulatif']

const STEP_TITLES: Record<GardienStep, string> = {
  accueil:       'Accueil',
  personnes:     'Personnes',
  supplements:   'Suppléments',
  recapitulatif: 'Récapitulatif',
  encaissement:  'Encaissement',
  succes:        'Succès',
  checklist:     'Checklist',
  reservation:   'Réservation',
}

const STEP_BACK: Partial<Record<GardienStep, GardienStep>> = {
  personnes:     'accueil',
  supplements:   'personnes',
  recapitulatif: 'supplements',
  encaissement:  'recapitulatif',
  checklist:     'accueil',
  reservation:   'accueil',
}

/** Layout mobile-first du gardien avec navigation par étapes */
export function GardienPage() {
  const [step, setStep] = useState<GardienStep>('accueil')
  const [selectedSejourId, setSelectedSejourId] = useState<string | null>(null)

  const [factureReglee, setFactureReglee] = useState<Facture | null>(null)

  const showSubHeader = step !== 'accueil' && step !== 'succes'
  const showStepper   = STEPS_WITH_STEPPER.includes(step)
  const stepIdx       = STEP_ORDER.indexOf(step)
  const backStep      = STEP_BACK[step]
  const stepLabel     = STEPS_WITH_STEPPER.includes(step) ? `${stepIdx + 1}/${STEP_ORDER.length}` : undefined

  const handleNavigate = (newStep: GardienStep) => {
    if (newStep === 'accueil') setSelectedSejourId(null)
    setStep(newStep)
  }

  const handleSelectSejour = (sejourId: string, facturee?: boolean) => {
    setSelectedSejourId(sejourId)
    // Saisie verrouillée : on ouvre directement la facture.
    setStep(facturee ? 'recapitulatif' : 'personnes')
  }

  const handleSelectChecklist = (sejourId: string) => {
    setSelectedSejourId(sejourId)
    setStep('checklist')
  }

  const handleSelectReservation = (sejourId: string) => {
    setSelectedSejourId(sejourId)
    setStep('reservation')
  }

  return (
    <div className={styles.phone}>
      {showSubHeader && (
        <div className={styles.subHeader}>
          {backStep && (
            <button
              type="button"
              className={styles.backBtn}
              onClick={() => handleNavigate(backStep)}
            >
              ← {STEP_TITLES[backStep]}
            </button>
          )}
          <div className={styles.subHeaderTitle}>{STEP_TITLES[step]}</div>
          {stepLabel && <div className={styles.stepLbl}>{stepLabel}</div>}
        </div>
      )}

      {showStepper && (
        <div className={styles.stepper}>
          {STEP_ORDER.map((s, idx) => (
            <div
              key={s}
              className={`${styles.stepDot} ${idx <= stepIdx ? styles.stepDotActive : ''}`}
            />
          ))}
        </div>
      )}

      <div className={styles.screenContent}>
        {step === 'accueil'       && <AccueilGardien onSelectSejour={handleSelectSejour} onSelectChecklist={handleSelectChecklist} onSelectReservation={handleSelectReservation} />}
        {step === 'reservation' && selectedSejourId && <ReservationGardien sejourId={selectedSejourId} />}
        {step === 'checklist' && selectedSejourId && <Checklist sejourId={selectedSejourId} />}
        {step === 'personnes'     && <SaisiePersonnes onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />}
        {step === 'supplements'   && <SaisieSupplements onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />}
        {step === 'recapitulatif' && <Recapitulatif onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />}
        {step === 'encaissement'  && <Encaissement onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} onReglee={setFactureReglee} />}
        {step === 'succes'        && <SuccesPage onNavigate={handleNavigate} facture={factureReglee} />}
      </div>
    </div>
  )
}
