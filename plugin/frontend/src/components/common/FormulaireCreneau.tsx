import { useEffect, useRef, useState, type FormEvent } from 'react'
import styles from '../gardien/Gardien.module.css'
import type { Creneau } from '../../types'

/** Date et heure d'arrivée puis de départ d'un gardien. */
export function FormulaireCreneau({ titre, initial, libelleValider, rappel, onValider, onAnnuler }: {
  titre: string
  initial?: Partial<Creneau>
  libelleValider: string
  rappel?: (creneau: Creneau) => string | null
  onValider: (creneau: Creneau) => void
  onAnnuler: () => void
}) {
  const [saisie, setSaisie] = useState({
    dateArrivee: initial?.arrivee?.slice(0, 10) ?? '', heureArrivee: initial?.arrivee?.slice(11, 16) ?? '',
    dateDepart: initial?.depart?.slice(0, 10) ?? '', heureDepart: initial?.depart?.slice(11, 16) ?? '',
  })
  const premier = useRef<HTMLInputElement>(null)
  useEffect(() => { premier.current?.focus() }, [])

  const creneau = { arrivee: `${saisie.dateArrivee} ${saisie.heureArrivee}`, depart: `${saisie.dateDepart} ${saisie.heureDepart}` }
  const complet = Object.values(saisie).every(Boolean)
  const avertissement = complet && rappel ? rappel(creneau) : null

  const champ = (cle: keyof typeof saisie, libelle: string, type: 'date' | 'time') => (
    <label style={{ display: 'flex', flexDirection: 'column', gap: 4, flex: '1 1 9rem' }}>
      {libelle}
      <input type={type} required ref={cle === 'dateArrivee' ? premier : undefined} value={saisie[cle]}
        onChange={(e) => setSaisie((s) => ({ ...s, [cle]: e.target.value }))} style={{ minHeight: 44, fontSize: 16 }} />
    </label>
  )

  const valider = (e: FormEvent) => {
    e.preventDefault()
    onValider(creneau)
  }

  return (
    <form onSubmit={valider} className={styles.infoBox} style={{ flexDirection: 'column', alignItems: 'stretch' }}>
      <fieldset style={{ border: 0, padding: 0, margin: 0 }}>
        <legend>{titre} (tous les champs sont obligatoires)</legend>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, margin: '8px 0' }}>
          {champ('dateArrivee', "Date d'arrivée", 'date')}
          {champ('heureArrivee', "Heure d'arrivée", 'time')}
        </div>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, margin: '8px 0' }}>
          {champ('dateDepart', 'Date de départ', 'date')}
          {champ('heureDepart', 'Heure de départ', 'time')}
        </div>
      </fieldset>
      <output>{avertissement}</output>
      <button type="submit" className="btn-primary">{libelleValider}</button>
      <button type="button" className={styles.libreBtn} onClick={onAnnuler}>Fermer sans enregistrer</button>
    </form>
  )
}
