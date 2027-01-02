import { useState, useEffect } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import { lireMontant, REGLAGES_NOMBRE } from '../../utils/saisie'
import styles from '../responsable/Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { adminApi } from '../../services/api'
import type { ConfigSiteEntry } from '../../types'

/** TR3 — Réglages du site retenus par `filtre` (édition inline) */
export function ConfigSite({ titre, filtre }: { titre: string; filtre: (cle: string) => boolean }) {
  const [config, setConfig] = useState<ConfigSiteEntry[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [editingCle, setEditingCle] = useState<string | null>(null)
  const [editingValeur, setEditingValeur] = useState('')
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)
  const [refus, setRefus] = useState('')
  const [saveSuccess, setSaveSuccess] = useState<string | null>(null)

  useEffect(() => {
    adminApi
      .getConfig()
      .then(setConfig)
      .catch((err) => {
        console.error('Erreur chargement config:', err)
        setError('Impossible de charger la configuration')
      })
      .finally(() => setLoading(false))
  }, [])

  /** Paramètre dont le bouton « Modifier » reprend le focus à la sortie de l'édition */
  const [retourFocus, setRetourFocus] = useState<string | null>(null)
  const fermerEdition = () => {
    setRetourFocus(editingCle)
    setEditingCle(null)
  }

  const handleEdit = (entry: ConfigSiteEntry) => {
    setEditingCle(entry.cle)
    setEditingValeur(entry.valeur)
    setRefus('')
    setSaveError(null)
    setSaveSuccess(null)
  }

  const handleSave = async () => {
    if (!editingCle) return
    if (REGLAGES_NOMBRE[editingCle] && lireMontant(editingValeur) === null) {
      setRefus('Indiquez un nombre (exemple : 12).')
      return
    }
    // La virgule est admise à la saisie ; le réglage est enregistré avec un point.
    const valeur = REGLAGES_NOMBRE[editingCle] ? editingValeur.replace(',', '.') : editingValeur
    setSaving(true)
    setSaveError(null)
    try {
      await adminApi.patchConfig([{ cle: editingCle, valeur }])
      setConfig((prev) =>
        prev.map((e) => (e.cle === editingCle ? { ...e, valeur } : e)),
      )
      setSaveSuccess(`Paramètre "${editingCle}" mis à jour.`)
      fermerEdition()
    } catch (err) {
      console.error('Erreur mise à jour config:', err)
      setSaveError('Une erreur est survenue. Veuillez réessayer.')
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingSpinner message="Chargement de la configuration..." />
  if (error) return <ErrorBanner message={error} />

  return (
    <div className={styles.dcard}>
      <h2 className={styles.dcardTitle}>{titre}</h2>

      {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}
      <output>
        {saveSuccess && (
          <span className={styles.infoBox} style={{ display: 'block', marginBottom: 12 }}>
            <span aria-hidden="true">✓</span> {saveSuccess}
          </span>
        )}
      </output>

      <table className={styles.configTable}>
          <caption className="sr-only">Paramètres : {titre}</caption>
        <thead className="sr-only">
          <tr>
            <th scope="col">Paramètre</th>
            <th scope="col">Valeur</th>
            <th scope="col">Actions</th>
          </tr>
        </thead>
        <tbody>
          {config.filter((entry) => filtre(entry.cle)).map((entry) => (
            <tr key={entry.cle}>
              <th scope="row">
                {entry.description ?? entry.cle}
                <div style={{ fontSize: 10, color: 'var(--text-muted)', marginTop: 2, fontFamily: 'JetBrains Mono, monospace' }}>
                  {entry.cle}
                </div>
              </th>
              <td>
                {editingCle === entry.cle && entry.cle.startsWith('bon_') ? (
                  <>
                  <label className="sr-only" htmlFor={`valeur-${entry.cle}`}>Valeur de {entry.cle}</label>
                  <textarea
                    className={styles.dformInput}
                    value={editingValeur}
                    onChange={(e) => setEditingValeur(e.target.value)}
                    rows={6}
                    autoFocus
                    id={`valeur-${entry.cle}`}
                  />
                  </>
                ) : editingCle === entry.cle && REGLAGES_NOMBRE[entry.cle] ? (
                  <>
                  <label className="sr-only" htmlFor={`valeur-${entry.cle}`}>Valeur de {entry.cle}</label>
                  <ChampNombre
                    format={REGLAGES_NOMBRE[entry.cle]}
                    className={styles.dformInput}
                    value={editingValeur}
                    onChange={(v) => { setEditingValeur(v); setRefus('') }}
                    erreur={refus}
                    style={{ padding: '6px 10px' }}
                    autoFocus
                    onKeyDown={(e) => {
                      if (e.key === 'Enter') handleSave()
                      if (e.key === 'Escape') fermerEdition()
                    }}
                    id={`valeur-${entry.cle}`}
                  />
                  </>
                ) : editingCle === entry.cle ? (
                  <>
                  <label className="sr-only" htmlFor={`valeur-${entry.cle}`}>Valeur de {entry.cle}</label>
                  <input
                    className={styles.dformInput}
                    value={editingValeur}
                    onChange={(e) => setEditingValeur(e.target.value)}
                    style={{ padding: '6px 10px' }}
                    autoFocus
                    onKeyDown={(e) => {
                      if (e.key === 'Enter') handleSave()
                      if (e.key === 'Escape') fermerEdition()
                    }}
                    id={`valeur-${entry.cle}`}
                  />
                  </>
                ) : (
                  <span style={{ whiteSpace: 'pre-wrap' }}>{entry.valeur}</span>
                )}
              </td>
              <td>
                {editingCle === entry.cle ? (
                  <div key="edition" style={{ display: 'flex', gap: 6 }}>
                    <button
                      type="button"
                      className={styles.btnValider}
                      onClick={handleSave}
                      disabled={saving}
                      style={{ fontSize: 11 }}
                    >
                      <span className="sr-only">Enregistrer {entry.cle}</span>
                      <span aria-hidden="true">✓</span>
                    </button>
                    <button
                      type="button"
                      className={styles.tblEdit}
                      onClick={fermerEdition}
                    >
                      <span className="sr-only">Annuler la modification de {entry.cle}</span>
                      <span aria-hidden="true">✕</span>
                    </button>
                  </div>
                ) : (
                  <button
                    type="button"
                    className={styles.tblEdit}
                    onClick={() => handleEdit(entry)}
                    autoFocus={retourFocus === entry.cle}
                  >
                    <span className="sr-only">Modifier {entry.cle}</span>
                    <span aria-hidden="true">✎</span>
                  </button>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
