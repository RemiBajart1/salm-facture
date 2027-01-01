import { useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import type { Facture } from '../types'
import styles from './Pages.module.css'
import { AccueilGardien } from '../components/gardien/AccueilGardien'
import { SaisiePersonnes } from '../components/gardien/SaisiePersonnes'
import { SaisieSupplements } from '../components/gardien/SaisieSupplements'
import { Recapitulatif } from '../components/gardien/Recapitulatif'
import { Encaissement } from '../components/gardien/Encaissement'
import { SuccesPage } from '../components/gardien/SuccesPage'
import { Checklist } from '../components/gardien/Checklist'
import { Principal } from '../components/common/Principal'
import { CompteRendu } from '../components/common/CompteRendu'
import { Travaux } from '../components/travaux/Travaux'
import { ReservationGardien } from '../components/gardien/ReservationGardien'
import { ConfirmationDates } from '../components/gardien/ConfirmationDates'

export type GardienStep =
  | 'accueil'
  | 'personnes'
  | 'supplements'
  | 'recapitulatif'
  | 'encaissement'
  | 'succes'
  | 'checklist'
  | 'compte_rendu'
  | 'travaux'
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
  compte_rendu:  'Compte-rendu',
  travaux:       'Travaux',
  reservation:   'Réservation',
}

const STEP_BACK: Partial<Record<GardienStep, GardienStep>> = {
  personnes:     'accueil',
  supplements:   'personnes',
  recapitulatif: 'supplements',
  encaissement:  'recapitulatif',
  checklist:     'accueil',
  compte_rendu:  'accueil',
  travaux:       'accueil',
  reservation:   'accueil',
}

/** Layout mobile-first du gardien avec navigation par étapes */
export function GardienPage() {
  const [step, setStep] = useState<GardienStep>('accueil')
  const [selectedSejourId, setSelectedSejourId] = useState<string | null>(null)

  // Changement d'écran : le focus repart du titre, sinon il reste sur un bouton disparu
  const titreRef = useRef<HTMLHeadingElement>(null)
  const ecranPrecedent = useRef<GardienStep>(step)
  useEffect(() => {
    if (ecranPrecedent.current === step) return
    ecranPrecedent.current = step
    titreRef.current?.focus()
  }, [step])

  const handleSelectCompteRendu = (sejourId: string) => {
    setSelectedSejourId(sejourId)
    setStep('compte_rendu')
  }


  const [factureReglee, setFactureReglee] = useState<Facture | null>(null)
  /** Séjour dont la modification hors dates est déjà confirmée. */
  const [confirmeId, setConfirmeId] = useState<string | null>(null)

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

  const avecConfirmation = (ecran: ReactNode) => (
    <ConfirmationDates
      sejourId={selectedSejourId ?? undefined}
      confirme={confirmeId !== null && confirmeId === selectedSejourId}
      onConfirmer={() => setConfirmeId(selectedSejourId)}
      onRetour={() => setStep('accueil')}
    >
      {ecran}
    </ConfirmationDates>
  )

  return (
    <Principal className={styles.phone}>
      {showSubHeader && (
        <div className={styles.subHeader}>
          {backStep && (
            <button
              type="button"
              className={styles.backBtn}
              onClick={() => handleNavigate(backStep)}
            >
              <span aria-hidden="true">← </span>{STEP_TITLES[backStep]}
            </button>
          )}
          <h1 ref={titreRef} tabIndex={-1} className={styles.subHeaderTitle}>{STEP_TITLES[step]}</h1>
          {stepLabel && (
            <div className={styles.stepLbl}>
              <span className="sr-only">Étape </span>{stepLabel}
            </div>
          )}
        </div>
      )}

      {showStepper && (
        <div className={styles.stepper} aria-hidden="true">
          {STEP_ORDER.map((s, idx) => (
            <div
              key={s}
              className={`${styles.stepDot} ${idx <= stepIdx ? styles.stepDotActive : ''}`}
            />
          ))}
        </div>
      )}

      <div className={styles.screenContent}>
        {step === 'accueil' && <h1 ref={titreRef} tabIndex={-1} className="sr-only">Mes séjours</h1>}
        {step === 'accueil'       && <AccueilGardien onSelectSejour={handleSelectSejour} onSelectChecklist={handleSelectChecklist} onSelectCompteRendu={handleSelectCompteRendu} onOuvrirTravaux={() => setStep('travaux')} onSelectReservation={handleSelectReservation} />}
        {step === 'travaux'       && <Travaux />}
        {step === 'reservation' && selectedSejourId && <ReservationGardien sejourId={selectedSejourId} />}
        {step === 'checklist' && selectedSejourId && avecConfirmation(<Checklist sejourId={selectedSejourId} />)}
        {step === 'compte_rendu' && selectedSejourId && <CompteRendu sejourId={selectedSejourId} />}
        {step === 'personnes'     && avecConfirmation(<SaisiePersonnes onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />)}
        {step === 'supplements'   && avecConfirmation(<SaisieSupplements onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />)}
        {step === 'recapitulatif' && <Recapitulatif onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />}
        {step === 'encaissement'  && <Encaissement onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} onReglee={setFactureReglee} />}
        {step === 'succes'        && <SuccesPage onNavigate={handleNavigate} facture={factureReglee} />}
      </div>
    </Principal>
  )
}
