import { useState, useEffect } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import { lireMontant } from '../../utils/saisie'
import styles from '../responsable/Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { adminApi, ApiError } from '../../services/api'
import type { TarifPersonne } from '../../types'
import { formatEuros } from '../../utils/calcul'

const PRIX_INVALIDE = 'Indiquez un prix valide (exemple : 16,00).'

/** TR1 — Gestion des tarifs par personne / nuit */
export function TarifsPersonne() {
  const [tarifs, setTarifs] = useState<TarifPersonne[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)

  // Nouveau tarif
  const [newNom, setNewNom] = useState('')
  const [newPrix, setNewPrix] = useState('')
  const [newDesc, setNewDesc] = useState('')
  const [saving, setSaving] = useState(false)
  /** Formulaire dont le prix a été refusé à l'enregistrement */
  const [refusPrix, setRefusPrix] = useState<'nouveau' | 'edition' | null>(null)

  // Édition en ligne
  const [editingId, setEditingId] = useState<string | null>(null)
  const [editNom, setEditNom] = useState('')
  const [editPrix, setEditPrix] = useState('')
  const [editDesc, setEditDesc] = useState('')

  useEffect(() => {
    adminApi
      .getTarifs()
      .then(setTarifs)
      .catch((err) => {
        console.error('Erreur chargement tarifs:', err)
        setError('Impossible de charger les tarifs')
      })
      .finally(() => setLoading(false))
  }, [])

  const handleCreate = async () => {
    if (!newNom || !newPrix) return
    const prix = lireMontant(newPrix)
    if (prix === null) {
      setRefusPrix('nouveau')
      return
    }
    setSaving(true)
    setActionError(null)
    try {
      const created = await adminApi.createTarif({
        nom: newNom,
        prixNuit: prix,
        description: newDesc || undefined,
        actif: true,
        ordre: tarifs.length + 1,
      })
      setTarifs((prev) => [...prev, created])
      setNewNom('')
      setNewPrix('')
      setNewDesc('')
    } catch (err) {
      console.error('Erreur création tarif:', err)
      setActionError('Une erreur est survenue.')
    } finally {
      setSaving(false)
    }
  }

  /** Ligne dont le bouton « Modifier » reprend le focus à la sortie de l'édition */
  const [retourFocus, setRetourFocus] = useState<string | null>(null)
  const fermerEdition = () => {
    setRetourFocus(editingId)
    setEditingId(null)
    setRefusPrix(null)
  }

  const handleStartEdit = (t: TarifPersonne) => {
    setRefusPrix(null)
    setEditingId(t.id)
    setEditNom(t.nom)
    setEditPrix(t.prixNuit.toFixed(2).replace('.', ','))
    setEditDesc(t.description ?? '')
  }

  const [confirmDeactivateId, setConfirmDeactivateId] = useState<string | null>(null)

  const handleDelete = async (id: string) => {
    setActionError(null)
    setConfirmDeactivateId(null)
    try {
      await adminApi.deleteTarif(id)
      setTarifs((prev) => prev.filter((t) => t.id !== id))
    } catch (err) {
      if (err instanceof ApiError && err.status === 409) {
        setConfirmDeactivateId(id)
      } else {
        console.error('Erreur suppression tarif:', err)
        setActionError('Une erreur est survenue.')
      }
    }
  }

  const handleDeactivate = async (id: string) => {
    setConfirmDeactivateId(null)
    setActionError(null)
    try {
      await adminApi.updateTarif(id, { actif: false })
      setTarifs((prev) => prev.map((t) => (t.id === id ? { ...t, actif: false } : t)))
    } catch (err) {
      console.error('Erreur désactivation tarif:', err)
      setActionError('Une erreur est survenue.')
    }
  }

  const handleSaveEdit = async () => {
    if (!editingId) return
    const prix = lireMontant(editPrix)
    if (prix === null) {
      setRefusPrix('edition')
      return
    }
    setActionError(null)
    try {
      const updated = await adminApi.updateTarif(editingId, {
        nom: editNom,
        prixNuit: prix,
        description: editDesc || undefined,
      })
      setTarifs((prev) => prev.map((t) => (t.id === editingId ? updated : t)))
      fermerEdition()
    } catch (err) {
      console.error('Erreur mise à jour tarif:', err)
      setActionError('Une erreur est survenue.')
    }
  }

  if (loading) return <LoadingSpinner message="Chargement des tarifs..." />
  if (error) return <ErrorBanner message={error} />

  return (
    <div className={styles.dcard}>
      <h2 className={styles.dcardTitle}>
        Tarifs par personne / nuit
        <span style={{ fontSize: 12, color: 'var(--text-muted)', fontWeight: 400, fontFamily: 'Source Sans 3, sans-serif' }}>
          Ordre d'affichage : par ordre de création
        </span>
      </h2>

      <div className={styles.tealBox}>
        <span aria-hidden="true">⚠️</span> La modification d'un tarif n'affecte <strong>pas les séjours existants</strong> (les prix sont copiés au moment de la création du séjour).
      </div>

      {confirmDeactivateId && (
        <div className={styles.tealBox} role="alert">
          Ce tarif est utilisé par des séjours existants et ne peut pas être supprimé.{' '}
          <button
            type="button"
            className={styles.tblEdit}
            onClick={() => handleDeactivate(confirmDeactivateId)}
            autoFocus
            style={{ marginLeft: 8 }}
          >
            Désactiver à la place
          </button>
          <button
            type="button"
            className={styles.tblEdit}
            onClick={() => setConfirmDeactivateId(null)}
            style={{ marginLeft: 4 }}
          >
            Annuler
          </button>
        </div>
      )}

      {actionError && <ErrorBanner message={actionError} onDismiss={() => setActionError(null)} />}

      <figure className={styles.tableWrap} tabIndex={0}>
        <figcaption className="sr-only">Tableau défilable</figcaption>
        <table className={styles.table}>
          <caption className="sr-only">Tarifs par personne</caption>
          <thead>
            <tr>
              <th scope="col" style={{ width: 28 }}><span className="sr-only">Ordre</span></th>
              <th scope="col">Nom de la catégorie</th>
              <th scope="col">Prix / pers / nuit</th>
              <th scope="col">Description</th>
              <th scope="col">Statut</th>
              <th scope="col" style={{ width: 160 }}>Actions</th>
            </tr>
          </thead>
          <tbody>
            {tarifs.map((tarif) => (
              <tr key={tarif.id}>
                <td><span className={styles.dragHandle} aria-hidden="true">⠿</span></td>
                <td>
                  {editingId === tarif.id ? (
                    <>
                    <label className="sr-only" htmlFor={`nom-${tarif.id}`}>Nom de la catégorie {tarif.nom}</label>
                    <input
                      className={styles.dformInput}
                      id={`nom-${tarif.id}`} autoFocus value={editNom}
                      onChange={(e) => setEditNom(e.target.value)}
                      style={{ padding: '6px 10px' }}
                    />
                    </>
                  ) : (
                    <strong>{tarif.nom}</strong>
                  )}
                </td>
                <td>
                  {editingId === tarif.id ? (
                    <>
                    <label className="sr-only" htmlFor={`prix-${tarif.id}`}>Prix de {tarif.nom}</label>
                    <ChampNombre format="montant"
                      className={styles.dformInput}
                      id={`prix-${tarif.id}`} value={editPrix}
                      onChange={(v) => { setEditPrix(v); setRefusPrix(null) }}
                      erreur={refusPrix === 'edition' ? PRIX_INVALIDE : undefined}
                      style={{ width: 80, padding: '6px 10px' }}
                    />
                    </>
                  ) : (
                    <span className={styles.priceCell}>{formatEuros(tarif.prixNuit)}</span>
                  )}
                </td>
                <td style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                  {editingId === tarif.id ? (
                    <>
                    <label className="sr-only" htmlFor={`desc-${tarif.id}`}>Description de {tarif.nom}</label>
                    <input
                      className={styles.dformInput}
                      id={`desc-${tarif.id}`} value={editDesc}
                      onChange={(e) => setEditDesc(e.target.value)}
                      style={{ padding: '6px 10px' }}
                    />
                    </>
                  ) : (
                    tarif.description ?? '—'
                  )}
                </td>
                <td>
                  <span className={`${styles.actifBadge} ${tarif.actif ? styles.actifBadgeOn : styles.actifBadgeOff}`}>
                    {tarif.actif ? 'Actif' : 'Inactif'}
                  </span>
                </td>
                <td>
                  {editingId === tarif.id ? (
                    <div key="edition" style={{ display: 'flex', gap: 6 }}>
                      <button type="button" className={styles.btnValider} onClick={handleSaveEdit}><span className="sr-only">Enregistrer</span><span aria-hidden="true">✓</span></button>
                      <button type="button" className={styles.tblEdit} onClick={fermerEdition}><span className="sr-only">Annuler la modification</span><span aria-hidden="true">✕</span></button>
                    </div>
                  ) : (
                    <div style={{ display: 'flex', gap: 6 }}>
                      <button
                        type="button"
                        className={styles.tblEdit}
                        onClick={() => handleStartEdit(tarif)}
                        autoFocus={retourFocus === tarif.id}
                      >
                        <span aria-hidden="true">✎</span> Modifier{' '}<span className="sr-only">{tarif.nom}</span>
                      </button>
                      {tarif.actif && (
                        <button
                          type="button"
                          className={styles.tblDel}
                          onClick={() => handleDelete(tarif.id)}
                        >
                          Supprimer{' '}<span className="sr-only">{tarif.nom}</span>
                        </button>
                      )}
                    </div>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </figure>

      {/* Formulaire ajout */}
      <div className={styles.tarifNewForm}>
        <div>
          <label className={`${styles.tnfLabel} requis`} htmlFor="nouveau-tarif-nom">Nom de la catégorie</label>
          <input
            className={styles.tnfInput}
            type="text"
            id="nouveau-tarif-nom" required value={newNom}
            onChange={(e) => setNewNom(e.target.value)}
            placeholder="Ex: Membres actifs"
          />
        </div>
        <div>
          <label className={`${styles.tnfLabel} requis`} htmlFor="nouveau-tarif-prix">Prix / nuit (€)</label>
          <ChampNombre format="montant"
            className={styles.tnfInput}
            id="nouveau-tarif-prix" required value={newPrix}
            onChange={(v) => { setNewPrix(v); setRefusPrix(null) }}
            erreur={refusPrix === 'nouveau' ? PRIX_INVALIDE : undefined}
            placeholder="16,00"
          />
        </div>
        <div>
          <label className={`${styles.tnfLabel}`} htmlFor="nouveau-tarif-desc">Description (optionnelle)</label>
          <input
            className={styles.tnfInput}
            type="text"
            id="nouveau-tarif-desc" value={newDesc}
            onChange={(e) => setNewDesc(e.target.value)}
            placeholder="Ex: Membres de l'union locale"
          />
        </div>
        <button
          type="button"
          className={styles.tnfBtn}
          onClick={handleCreate}
          disabled={saving || !newNom || !newPrix}
        >
          <span aria-hidden="true">+</span> Ajouter
        </button>
      </div>
    </div>
  )
}
