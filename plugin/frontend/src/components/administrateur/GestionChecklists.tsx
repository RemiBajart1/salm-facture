import { useCallback, useEffect, useState } from 'react'
import styles from '../responsable/Desktop.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { ApiError, checklistApi } from '../../services/api'
import type { Checklist, ChecklistItem, TypeChecklistItem } from '../../types'

const TYPES: Record<TypeChecklistItem, string> = {
  CASE:   'Case à cocher',
  NOMBRE: 'Nombre',
  TEXTE:  'Texte libre',
}

/** Échange l'élément idx avec son voisin et retourne les identifiants dans le nouvel ordre. */
function deplacer(elements: { id: string }[], idx: number, delta: number): string[] {
  const ids = elements.map((e) => e.id)
  ;[ids[idx], ids[idx + delta]] = [ids[idx + delta]!, ids[idx]!]
  return ids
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

  const executer = async (action: () => Promise<unknown>) => {
    setError(null)
    try {
      await action()
    } catch {
      setError("La modification n'a pas été enregistrée.")
    }
    await recharger()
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
        <div key={liste.id} className={styles.dcard}>
          <div style={{ display: 'flex', gap: 8, marginBottom: 12 }}>
            <input
              key={liste.nom}
              className={styles.dformInput}
              aria-label="Nom de la checklist"
              maxLength={200}
              defaultValue={liste.nom}
              onBlur={(e) => {
                const nom = e.target.value.trim()
                if (nom && nom !== liste.nom) void executer(() => checklistApi.renommerListe(liste.id, nom))
              }}
            />
            <button type="button" aria-label={`Monter ${liste.nom}`} disabled={idx === 0}
              onClick={() => executer(() => checklistApi.ordonnerListes(deplacer(listes, idx, -1)))}>↑</button>
            <button type="button" aria-label={`Descendre ${liste.nom}`} disabled={idx === listes.length - 1}
              onClick={() => executer(() => checklistApi.ordonnerListes(deplacer(listes, idx, 1)))}>↓</button>
            <button type="button" aria-label={`Supprimer ${liste.nom}`}
              onClick={() => supprimer(liste.nom, (force) => checklistApi.supprimerListe(liste.id, force))}>🗑</button>
          </div>

          {liste.items.map((item, i) => (
            <LigneItem
              key={`${item.id}-${item.libelle}`}
              item={item}
              premier={i === 0}
              dernier={i === liste.items.length - 1}
              onModifier={(libelle, type) => executer(() => checklistApi.modifierItem(item.id, libelle, type))}
              onDeplacer={(delta) => executer(() => checklistApi.ordonnerItems(deplacer(liste.items, i, delta)))}
              onSupprimer={() => supprimer(item.libelle, (force) => checklistApi.supprimerItem(item.id, force))}
            />
          ))}

          <NouvelItem onAjouter={(libelle, type) => executer(() => checklistApi.creerItem(liste.id, libelle, type))} />
        </div>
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
        <input className={styles.dformInput} aria-label="Nom de la nouvelle checklist" maxLength={200} placeholder="Nouvelle checklist"
          value={nouvelle} onChange={(e) => setNouvelle(e.target.value)} />
        <button type="submit">Ajouter la liste</button>
      </form>
    </>
  )
}

function SelectType(props: { value: TypeChecklistItem; disabled?: boolean; onChange: (t: TypeChecklistItem) => void }) {
  return (
    <select aria-label="Type" value={props.value} disabled={props.disabled}
      onChange={(e) => props.onChange(e.target.value as TypeChecklistItem)}>
      {Object.entries(TYPES).map(([code, libelle]) => <option key={code} value={code}>{libelle}</option>)}
    </select>
  )
}

interface LigneItemProps {
  item: ChecklistItem
  premier: boolean
  dernier: boolean
  onModifier: (libelle: string, type: TypeChecklistItem) => void
  onDeplacer: (delta: number) => void
  onSupprimer: () => void
}

function LigneItem({ item, premier, dernier, onModifier, onDeplacer, onSupprimer }: LigneItemProps) {
  const [saisie, setSaisie] = useState(item.libelle)
  return (
    <div style={{ display: 'flex', gap: 8, marginBottom: 6 }}>
      <input
        className={styles.dformInput}
        aria-label="Libellé de l'item"
        maxLength={500}
        value={saisie}
        onChange={(e) => setSaisie(e.target.value)}
        onBlur={(e) => {
          const libelle = e.target.value.trim()
          if (libelle && libelle !== item.libelle) onModifier(libelle, item.type)
        }}
      />
      <SelectType value={item.type} disabled={item.nbSaisies > 0} onChange={(type) => onModifier(saisie.trim() || item.libelle, type)} />
      <button type="button" aria-label={`Monter ${item.libelle}`} disabled={premier} onClick={() => onDeplacer(-1)}>↑</button>
      <button type="button" aria-label={`Descendre ${item.libelle}`} disabled={dernier} onClick={() => onDeplacer(1)}>↓</button>
      <button type="button" aria-label={`Supprimer ${item.libelle}`} onClick={onSupprimer}>🗑</button>
    </div>
  )
}

function NouvelItem({ onAjouter }: { onAjouter: (libelle: string, type: TypeChecklistItem) => void }) {
  const [libelle, setLibelle] = useState('')
  const [type, setType]       = useState<TypeChecklistItem>('CASE')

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
      <input className={styles.dformInput} aria-label="Nouvel item" maxLength={500} placeholder="Nouvel item"
        value={libelle} onChange={(e) => setLibelle(e.target.value)} />
      <SelectType value={type} onChange={setType} />
      <button type="submit">Ajouter</button>
    </form>
  )
}
