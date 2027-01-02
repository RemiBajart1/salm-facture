import { useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import type { Facture } from '../types'
import styles from './Pages.module.css'
import { usePleineLargeur } from '../hooks/usePleineLargeur'
import { useEtatHistorique } from '../hooks/useEtatHistorique'
import { AccueilGardien } from '../components/gardien/AccueilGardien'
import { SaisieCoordonnees } from '../components/gardien/SaisieCoordonnees'
import { SaisiePersonnes } from '../components/gardien/SaisiePersonnes'
import { FilAriane } from '../components/common/FilAriane'
import { SaisieSupplements } from '../components/gardien/SaisieSupplements'
import { Recapitulatif } from '../components/gardien/Recapitulatif'
import { Encaissement } from '../components/gardien/Encaissement'
import { SuccesPage } from '../components/gardien/SuccesPage'
import { Checklist } from '../components/gardien/Checklist'
import { Principal } from '../components/common/Principal'
import { LienNouveautes } from '../components/common/LienNouveautes'
import { CompteRendu } from '../components/common/CompteRendu'
import { Travaux } from '../components/travaux/Travaux'
import { ReservationGardien } from '../components/gardien/ReservationGardien'
import { ConfirmationDates } from '../components/gardien/ConfirmationDates'

export type GardienStep =
  | 'accueil'
  | 'coordonnees'
  | 'personnes'
  | 'supplements'
  | 'recapitulatif'
  | 'encaissement'
  | 'succes'
  | 'checklist'
  | 'compte_rendu'
  | 'travaux'
  | 'reservation'

const STEP_TITLES: Record<GardienStep, string> = {
  accueil:       'Accueil',
  coordonnees:   'Coordonnées',
  personnes:     'Participants',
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
  coordonnees:   'accueil',
  personnes:     'coordonnees',
  supplements:   'personnes',
  recapitulatif: 'supplements',
  encaissement:  'recapitulatif',
  checklist:     'accueil',
  compte_rendu:  'accueil',
  travaux:       'accueil',
  reservation:   'accueil',
}

interface Ecran { step: GardienStep; sejourId: string | null }
const REGLE = 'locagest.sejourRegle'
const ACCUEIL: Ecran = { step: 'accueil', sejourId: null }

/** Layout mobile-first du gardien avec navigation par étapes */
export function GardienPage() {
  usePleineLargeur()
  // Écran et séjour changent ensemble : une seule entrée d'historique par écran
  const [{ step, sejourId: selectedSejourId }, setEcran] = useEtatHistorique<Ecran>('gardien', ACCUEIL)

  // Changement d'écran : le focus repart du titre, sinon il reste sur un bouton disparu
  const titreRef = useRef<HTMLHeadingElement>(null)
  const ecranPrecedent = useRef<GardienStep>(step)
  useEffect(() => {
    if (ecranPrecedent.current === step) return
    ecranPrecedent.current = step
    titreRef.current?.focus()
  }, [step])

  const [factureReglee, setFactureReglee] = useState<Facture | null>(null)
  /** Séjour dont la modification hors dates est déjà confirmée. */
  const [confirmeId, setConfirmeId] = useState<string | null>(null)

  /** Séjour qui vient d'être réglé : « précédent » ne doit pas rouvrir sa saisie. */
  const regleId = useRef(sessionStorage.getItem(REGLE))
  useEffect(() => {
    if (step !== 'succes' && selectedSejourId !== null && regleId.current === selectedSejourId) setEcran(ACCUEIL)
  }, [step, selectedSejourId, setEcran])

  const showSubHeader = step !== 'accueil' && step !== 'succes'
  const backStep      = STEP_BACK[step]

  const handleNavigate = (newStep: GardienStep) => {
    setEcran(newStep === 'accueil' ? ACCUEIL : { step: newStep, sejourId: selectedSejourId })
  }

  const ouvrir = (newStep: GardienStep) => (sejourId: string) => {
    regleId.current = null
    sessionStorage.removeItem(REGLE)
    setEcran({ step: newStep, sejourId })
  }

  const handleSelectSejour = (sejourId: string, facturee?: boolean) => {
    // Saisie verrouillée : on ouvre directement la facture.
    ouvrir(facturee ? 'recapitulatif' : 'coordonnees')(sejourId)
  }

  const avecConfirmation = (ecran: ReactNode) => (
    <ConfirmationDates
      sejourId={selectedSejourId ?? undefined}
      confirme={confirmeId !== null && confirmeId === selectedSejourId}
      onConfirmer={() => setConfirmeId(selectedSejourId)}
      onRetour={() => handleNavigate('accueil')}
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
        </div>
      )}

      <FilAriane step={step} onNavigate={handleNavigate} />

      <div className={styles.screenContent}>
        {step === 'accueil' && <h1 ref={titreRef} tabIndex={-1} className="sr-only">Mes séjours</h1>}
        {step === 'accueil'       && <AccueilGardien onSelectSejour={handleSelectSejour} onSelectChecklist={ouvrir('checklist')} onSelectCompteRendu={ouvrir('compte_rendu')} onOuvrirTravaux={() => handleNavigate('travaux')} onSelectReservation={ouvrir('reservation')} />}
        {step === 'travaux'       && <Travaux />}
        {step === 'reservation' && selectedSejourId && <ReservationGardien sejourId={selectedSejourId} />}
        {step === 'checklist' && selectedSejourId && <Checklist sejourId={selectedSejourId} />}
        {step === 'compte_rendu' && selectedSejourId && <CompteRendu sejourId={selectedSejourId} />}
        {step === 'coordonnees'   && avecConfirmation(<SaisieCoordonnees onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />)}
        {step === 'personnes'     && avecConfirmation(<SaisiePersonnes onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />)}
        {step === 'supplements'   && avecConfirmation(<SaisieSupplements onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />)}
        {step === 'recapitulatif' && <Recapitulatif onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} />}
        {step === 'encaissement'  && <Encaissement onNavigate={handleNavigate} sejourId={selectedSejourId ?? undefined} onReglee={(facture) => { regleId.current = selectedSejourId; sessionStorage.setItem(REGLE, selectedSejourId ?? ''); setFactureReglee(facture) }} />}
        {step === 'succes'        && <SuccesPage onNavigate={handleNavigate} facture={factureReglee} />}
      </div>

      {/* Accueil seulement : quitter une étape ferait perdre la saisie en cours. */}
      {step === 'accueil' && <LienNouveautes />}
    </Principal>
  )
}
