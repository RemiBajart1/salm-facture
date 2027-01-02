import { useCallback, useEffect, useId, useRef, useState } from 'react'
import styles from '../responsable/Desktop.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { ApiError, checklistApi } from '../../services/api'
import { deplacer } from '../../utils/ordre'
import type { Checklist, ChecklistItem, TypeChecklistItem } from '../../types'

const TYPES: Record<TypeChecklistItem, string> = {
  CASE:   'Case à cocher',
  NOMBRE: 'Nombre',
  TEXTE:  'Texte libre',
  LITRES: 'Litres (0 à 40 000)',
  TEMPERATURE: 'Température (0 à 99 °C)',
  POUBELLES: 'Poubelles (0 à 10)',
  POUBELLES_ORDURES: 'Ordures vidées par la collecte (0 à 10)',
  POUBELLES_RECYCLABLE: 'Recyclable vidé par la collecte (0 à 10)',
}

export function GestionChecklists() {
  const [listes, setListes]     = useState<Checklist[] | null>(null)
  const [error, setError]       = useState<string | null>(null)
  const [nouvelle, setNouvelle] = useState('')

  const recharger = useCallback(
    () => checklistApi.lister().then(setListes).catch(() => setError('Impossible de charger les checklists.')),
    [],
  )
  useEffect(() => { void recharger() }, [recharger])

  /** Modifications à la suite : deux envois rapprochés ne doivent pas arriver dans le désordre. */
  const envois = useRef<Promise<boolean>>(Promise.resolve(true))

  const executer = (action: () => Promise<unknown>) => {
    envois.current = envois.current.then(async () => {
      setError(null)
      let enregistre = true
      try {
        await action()
      } catch {
        enregistre = false
        setError("La modification n'a pas été enregistrée.")
      }
      await recharger()
      return enregistre
    })
    return envois.current
  }

  /** Toujours confirmer ; le serveur répond 409 si des saisies existent : seconde confirmation. */
  const supprimer = (nom: string, action: (force: boolean) => Promise<unknown>) =>
    executer(async () => {
      if (!window.confirm(`Supprimer « ${nom} » ?`)) return
      try {
        await action(false)
      } catch (err) {
        if (!(err instanceof ApiError) || err.status !== 409) throw err
        if (window.confirm(`« ${nom} » contient des données saisies sur des séjours. Supprimer quand même ?`)) {
          await action(true)
        }
      }
    })

  if (!listes) return error ? <ErrorBanner message={error} /> : <LoadingSpinner message="Chargement..." />

  return (
    <>
      {error && <ErrorBanner message={error} />}
      {listes.map((liste, idx) => (
        <section key={liste.id} className={styles.dcard}>
          <h2 className="sr-only">{liste.nom}</h2>
          <div style={{ display: 'flex', gap: 8, marginBottom: 12 }}>
            <label className="sr-only" htmlFor={`liste-${liste.id}`}>Nom de la checklist</label>
            <input
              key={liste.nom}
              className={styles.dformInput}
              id={`liste-${liste.id}`}
              maxLength={200}
              defaultValue={liste.nom}
              onBlur={(e) => {
                const nom = e.target.value.trim()
                if (nom && nom !== liste.nom) void executer(() => checklistApi.renommerListe(liste.id, nom))
              }}
            />
            <button type="button" disabled={idx === 0}
              onClick={() => executer(() => checklistApi.ordonnerListes(deplacer(listes, idx, -1)))}><span className="sr-only">Monter {liste.nom}</span><span aria-hidden="true">↑</span></button>
            <button type="button" disabled={idx === listes.length - 1}
              onClick={() => executer(() => checklistApi.ordonnerListes(deplacer(listes, idx, 1)))}><span className="sr-only">Descendre {liste.nom}</span><span aria-hidden="true">↓</span></button>
            <button type="button"
              onClick={() => supprimer(liste.nom, (force) => checklistApi.supprimerListe(liste.id, force))}><span className="sr-only">Supprimer {liste.nom}</span><span aria-hidden="true">🗑</span></button>
          </div>

          {liste.items.map((item, i) => (
            <LigneItem
              // Clé stable : un rechargement ne doit pas effacer la saisie de l'autre champ de la ligne.
              key={item.id}
              item={item}
              premier={i === 0}
              dernier={i === liste.items.length - 1}
              onModifier={(libelle, type, aide) => executer(() => checklistApi.modifierItem(item.id, libelle, type, aide))}
              onDeplacer={(delta) => executer(() => checklistApi.ordonnerItems(deplacer(liste.items, i, delta)))}
              onSupprimer={() => supprimer(item.libelle, (force) => checklistApi.supprimerItem(item.id, force))}
            />
          ))}

          <NouvelItem onAjouter={(libelle, type) => executer(() => checklistApi.creerItem(liste.id, libelle, type))} />
        </section>
      ))}

      <form
        className={styles.dcard}
        style={{ display: 'flex', gap: 8 }}
        onSubmit={(e) => {
          e.preventDefault()
          if (!nouvelle.trim()) return
          void executer(() => checklistApi.creerListe(nouvelle.trim()))
          setNouvelle('')
        }}
      >
        <label className="sr-only" htmlFor="nouvelle-checklist">Nom de la nouvelle checklist</label>
        <input className={styles.dformInput} id="nouvelle-checklist" maxLength={200} placeholder="Nouvelle checklist"
          value={nouvelle} onChange={(e) => setNouvelle(e.target.value)} />
        <button type="submit">Ajouter la liste</button>
      </form>
    </>
  )
}

function SelectType(props: { libelle: string; value: TypeChecklistItem; disabled?: boolean; onChange: (t: TypeChecklistItem) => void }) {
  const id = useId()
  return (
    <>
    <label className="sr-only" htmlFor={id}>{props.libelle}</label>
    <select id={id} value={props.value} disabled={props.disabled}
      onChange={(e) => props.onChange(e.target.value as TypeChecklistItem)}>
      {Object.entries(TYPES).map(([code, libelle]) => <option key={code} value={code}>{libelle}</option>)}
    </select>
    </>
  )
}

interface LigneItemProps {
  item: ChecklistItem
  premier: boolean
  dernier: boolean
  /** Faux si l'enregistrement a échoué */
  onModifier: (libelle: string, type: TypeChecklistItem, aide: string) => Promise<boolean>
  onDeplacer: (delta: number) => void
  onSupprimer: () => void
}

function LigneItem({ item, premier, dernier, onModifier, onDeplacer, onSupprimer }: LigneItemProps) {
  const [saisie, setSaisie] = useState(item.libelle)
  const [aide, setAide]     = useState(item.aide)
  // Chaque envoi porte toute la ligne : le type vient de la saisie, pas du dernier rechargement.
  const [type, setType]     = useState(item.type)
  return (
    <div style={{ marginBottom: 12 }}>
    <div style={{ display: 'flex', gap: 8, marginBottom: 4 }}>
      <label className="sr-only" htmlFor={`libelle-${item.id}`}>Libellé de l'item</label>
      <input
        className={styles.dformInput}
        id={`libelle-${item.id}`}
        maxLength={500}
        value={saisie}
        onChange={(e) => setSaisie(e.target.value)}
        onBlur={(e) => {
          const libelle = e.target.value.trim()
          if (libelle && libelle !== item.libelle) onModifier(libelle, type, aide.trim())
        }}
      />
      <SelectType libelle={`Type de ${item.libelle}`} value={type} disabled={item.nbSaisies > 0} onChange={(choisi) => {
        setType(choisi)
        void onModifier(saisie.trim() || item.libelle, choisi, aide.trim()).then((ok) => { if (!ok) setType(item.type) })
      }} />
      <button type="button" disabled={premier} onClick={() => onDeplacer(-1)}><span className="sr-only">Monter {item.libelle}</span><span aria-hidden="true">↑</span></button>
      <button type="button" disabled={dernier} onClick={() => onDeplacer(1)}><span className="sr-only">Descendre {item.libelle}</span><span aria-hidden="true">↓</span></button>
      <button type="button" onClick={onSupprimer}><span className="sr-only">Supprimer {item.libelle}</span><span aria-hidden="true">🗑</span></button>
    </div>
    <label className="sr-only" htmlFor={`aide-${item.id}`}>Aide de {item.libelle}</label>
    <input
      className={styles.dformInput}
      id={`aide-${item.id}`}
      maxLength={500}
      placeholder="Aide affichée au gardien avec un (?) (facultatif)"
      value={aide}
      onChange={(e) => setAide(e.target.value)}
      onBlur={(e) => {
        const texte = e.target.value.trim()
        if (texte !== item.aide) onModifier(saisie.trim() || item.libelle, type, texte)
      }}
    />
    </div>
  )
}

function NouvelItem({ onAjouter }: { onAjouter: (libelle: string, type: TypeChecklistItem) => void }) {
  const [libelle, setLibelle] = useState('')
  const [type, setType]       = useState<TypeChecklistItem>('CASE')
  const id = useId()

  return (
    <form
      style={{ display: 'flex', gap: 8, marginTop: 12 }}
      onSubmit={(e) => {
        e.preventDefault()
        if (!libelle.trim()) return
        onAjouter(libelle.trim(), type)
        setLibelle('')
      }}
    >
      <label className="sr-only" htmlFor={`${id}-item`}>Nouvel item</label>
      <input className={styles.dformInput} id={`${id}-item`} maxLength={500} placeholder="Nouvel item"
        value={libelle} onChange={(e) => setLibelle(e.target.value)} />
      <SelectType libelle="Type du nouvel item" value={type} onChange={setType} />
      <button type="submit">Ajouter</button>
    </form>
  )
}
