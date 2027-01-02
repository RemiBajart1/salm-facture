import { useCallback, useEffect, useRef, useState } from 'react'
import styles from './Gardien.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { SaisieReservee } from '../common/SaisieReservee'
import type { ChecklistItem, ChecklistsSejour } from '../../types'
import { SelecteurNombre } from './SelecteurNombre'
import { AideItem } from '../common/AideItem'
import { BORNES_RELEVE, libelleAvecUnite } from '../../utils/checklist'
import { TravailForm } from '../travaux/TravailForm'
import { messagePhotos } from '../travaux/statuts'
import { checklistApi, travailApi } from '../../services/api'
import { ChampNombre } from '../common/ChampNombre'
import { lireMontant } from '../../utils/saisie'

export function Checklist({ sejourId }: { sejourId: string }) {
  const [data, setData]   = useState<ChecklistsSejour | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [erreurs, setErreurs] = useState<Record<string, string>>({})
  /** Listes repliées par le gardien ; toutes sont dépliées à l'ouverture. */
  const [repliees, setRepliees] = useState<Record<string, boolean>>({})
  /** Dernières valeurs connues du serveur : on n'écrit que ce que le gardien a réellement changé. */
  const enregistrees = useRef<Record<string, string>>({})
  /** Valeurs réellement enregistrées, pour revenir en arrière après un échec. */
  const confirmees = useRef<Record<string, string>>({})
  /** Envois à la suite : des appuis rapprochés sur − / + ne doivent pas arriver dans le désordre. */
  const envois = useRef<Promise<unknown>>(Promise.resolve())

  const [signalement, setSignalement] = useState<'ferme' | 'saisie' | 'envoye'>('ferme')
  const [photosPerdues, setPhotosPerdues] = useState(0)
  const boutonSignaler = useRef<HTMLButtonElement>(null)
  const fermerSignalement = (etat: 'ferme' | 'envoye') => {
    setSignalement(etat)
    // Le formulaire disparaît avec le bouton actionné : le focus revient d'où il est parti.
    boutonSignaler.current?.focus()
  }

  /** Les valeurs reçues deviennent aussi la référence de ce qui est enregistré. */
  const charger = useCallback(async () => {
    const recu = await checklistApi.getBySejour(sejourId)
    recu.checklists.flatMap((c) => c.items).forEach((i) => { enregistrees.current[i.id] = i.valeur; confirmees.current[i.id] = i.valeur })
    setData(recu)
  }, [sejourId])

  useEffect(() => {
    charger().catch(() => setError('Impossible de charger la checklist.'))
  }, [charger])

  if (!data) return error ? <ErrorBanner message={error} /> : <LoadingSpinner message="Chargement de la checklist..." />

  const setValeur = (itemId: string, valeur: string) =>
    setData((prev) => prev && {
      ...prev,
      checklists: prev.checklists.map((c) => ({
        ...c,
        items: c.items.map((i) => (i.id === itemId ? { ...i, valeur } : i)),
      })),
    })

  const enregistrer = async (item: ChecklistItem, saisie: string) => {
    const valeur = saisie.trim()
    const precedente = enregistrees.current[item.id] ?? ''
    if (valeur === precedente) return

    let message = ''
    if (item.type === 'NOMBRE' && valeur !== '' && lireMontant(valeur) === null) {
      message = 'Écrivez un nombre (exemple : 3 ou 12,5).'
    } else if (BORNES_RELEVE[item.type] && !(/^\d*$/.test(valeur) && Number(valeur) <= BORNES_RELEVE[item.type]!.max)) {
      message = BORNES_RELEVE[item.type]!.refus
    } else {
      enregistrees.current[item.id] = valeur
      try {
        const envoi = envois.current.then(() => checklistApi.saisir(sejourId, item.id, valeur))
        envois.current = envoi.catch(() => undefined)
        await envoi
        confirmees.current[item.id] = valeur
      } catch {
        message = "Non enregistré, veuillez réessayer."
        // Un envoi plus récent est parti entre-temps : c'est lui qui fait foi.
        if (enregistrees.current[item.id] === valeur) {
          const reelle = confirmees.current[item.id] ?? ''
          enregistrees.current[item.id] = reelle
          // Case et relevé borné reviennent à l'état réel ; un texte saisi est gardé pour pouvoir réessayer.
          if (item.type === 'CASE' || BORNES_RELEVE[item.type]) setValeur(item.id, reelle)
        }
      }
    }
    setErreurs((prev) => ({ ...prev, [item.id]: message }))
  }

  const erreur = (itemId: string) =>
    erreurs[itemId] && <div id={`erreur-${itemId}`} role="alert" className={styles.warnBox}>{erreurs[itemId]}</div>

  const ariaErreur = (itemId: string) =>
    erreurs[itemId] ? { 'aria-invalid': true, 'aria-describedby': `erreur-${itemId}` } : {}

  const champ = (item: ChecklistItem) => {
    const props = {
      id: `item-${item.id}`,
      className: styles.formInput,
      maxLength: 500,
      value: item.valeur,
      disabled: !data.modifiable,
      onBlur: (e: React.FocusEvent<HTMLInputElement>) => enregistrer(item, e.target.value),
      ...ariaErreur(item.id),
    }
    return item.type === 'NOMBRE' || item.type === 'TEMPERATURE'
      ? <ChampNombre {...props} format={item.type === 'NOMBRE' ? 'montant' : 'entier'} onChange={(valeur) => setValeur(item.id, valeur)} />
      : <input {...props} type="text" onChange={(e) => setValeur(item.id, e.target.value)} />
  }

  return (
    <div className={styles.scrollArea}>
      <SaisieReservee sejourId={sejourId} modifiable={data.modifiable} peutPrendre={data.peutPrendre} onPris={charger} />
      {error && <ErrorBanner message={error} />}
      <button ref={boutonSignaler} type="button" className="btn-secondary" onClick={() => setSignalement('saisie')}>
        <span aria-hidden="true">🔧 </span>Signaler une intervention nécessaire
      </button>
      <output>
        {signalement === 'envoye' && (
          <span className={styles.infoBox} style={{ display: 'block' }}>
            <span aria-hidden="true">✓</span> Signalement envoyé. {messagePhotos(photosPerdues)}
          </span>
        )}
      </output>
      {signalement === 'saisie' && (
        <TravailForm
          brouillon={`checklist-${sejourId}`}
          initial={{ sejourId: data.liable === false ? null : sejourId }}
          onAnnuler={() => fermerSignalement('ferme')}
          onEnregistrer={async (saisie, photos, suivi) => {
            setPhotosPerdues((await travailApi.creer(saisie, photos, suivi)).nonEnvoyees)
            fermerSignalement('envoye')
          }}
        />
      )}
      {data.checklists.length === 0 && (
        <div className={styles.emptyState}><p>Aucune checklist pour ce séjour.</p></div>
      )}
      {data.checklists.map((liste) => {
        // Une liste contenant une erreur reste dépliée : le message ne doit pas être masqué.
        const enErreur = liste.items.some((i) => erreurs[i.id])
        return (
        <details key={liste.id} className={styles.card} open={enErreur || !repliees[liste.id]}>
          <summary
            className={styles.listeTitre}
            // Seul l'état ouvre et ferme la liste : le navigateur ne doit pas la replier de lui-même.
            onClick={(e) => {
              e.preventDefault()
              if (!enErreur) setRepliees((prev) => ({ ...prev, [liste.id]: !prev[liste.id] }))
            }}
          >
            <h2 className={styles.cardTitle}>
              {liste.nom} ({liste.items.filter((i) => i.valeur !== '').length}/{liste.items.length})
            </h2>
          </summary>
          {liste.items.map((item) => {
            const libelle = libelleAvecUnite(item)
            const releve = BORNES_RELEVE[item.type]
            return item.type === 'CASE' ? (
              <div key={item.id}>
              <div className={styles.ligneAide}>
              <label style={{ display: 'flex', gap: 12, padding: '10px 0', alignItems: 'center', flex: 1 }}>
                <input
                  type="checkbox"
                  {...ariaErreur(item.id)}
                  style={{ width: 24, height: 24, flexShrink: 0 }}
                  checked={item.valeur === '1'}
                  disabled={!data.modifiable}
                  onChange={(e) => {
                    const valeur = e.target.checked ? '1' : ''
                    setValeur(item.id, valeur)
                    void enregistrer(item, valeur)
                  }}
                />
                <span>{item.libelle}</span>
              </label>
              <AideItem libelle={item.libelle} aide={item.aide} />
              </div>
              {erreur(item.id)}
              </div>
            ) : (
              <div key={item.id} className={styles.formGroup}>
                <div className={styles.ligneAide}>
                  <label className={styles.formLabel} htmlFor={`item-${item.id}`}>{libelle}</label>
                  <AideItem libelle={item.libelle} aide={item.aide} />
                </div>
                {releve?.boutons ? (
                  <SelecteurNombre
                    id={`item-${item.id}`}
                    {...ariaErreur(item.id)}
                    {...releve.boutons}
                    max={releve.max}
                    libelle={item.libelle}
                    valeur={item.valeur}
                    disabled={!data.modifiable}
                    onChange={(valeur) => setValeur(item.id, valeur)}
                    onValider={(valeur) => void enregistrer(item, valeur)}
                  />
                ) : champ(item)}
                {erreur(item.id)}
              </div>
            )
          })}
        </details>
        )
      })}
    </div>
  )
}
