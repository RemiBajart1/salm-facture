import { useState, useEffect } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import { lireMontant } from '../../utils/saisie'
import styles from '../responsable/Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { adminApi, ApiError } from '../../services/api'
import type { ConfigItem } from '../../types'
import { formatEuros } from '../../utils/calcul'

const PRIX_INVALIDE = 'Indiquez un prix valide (exemple : 16,00).'

/** TR2 — Gestion du catalogue d'items suppléments */
export function ItemsSupplements() {
  const [items, setItems] = useState<ConfigItem[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)

  const [newNom, setNewNom] = useState('')
  const [newPrix, setNewPrix] = useState('')
  const [newUnite, setNewUnite] = useState<'UNITE' | 'SEJOUR'>('UNITE')
  const [newCategorie, setNewCategorie] = useState('CASSE')
  const [saving, setSaving] = useState(false)
  /** Formulaire dont le prix a été refusé à l'enregistrement */
  const [refusPrix, setRefusPrix] = useState<'nouveau' | 'edition' | null>(null)

  // Édition en ligne
  const [editingId, setEditingId] = useState<string | null>(null)
  const [editNom, setEditNom] = useState('')
  const [editPrix, setEditPrix] = useState('')
  const [editUnite, setEditUnite] = useState<'UNITE' | 'SEJOUR'>('UNITE')
  const [editCategorie, setEditCategorie] = useState('')

  useEffect(() => {
    adminApi
      .getItems()
      .then(setItems)
      .catch((err) => {
        console.error('Erreur chargement items:', err)
        setError('Impossible de charger les items')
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
      const created = await adminApi.createItem({
        designation: newNom,
        prixUnitaire: prix,
        unite: newUnite,
        categorie: newCategorie,
        actif: true,
      })
      setItems((prev) => [...prev, created])
      setNewNom('')
      setNewPrix('')
    } catch (err) {
      console.error('Erreur création item:', err)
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

  const handleStartEdit = (item: ConfigItem) => {
    setRefusPrix(null)
    setEditingId(item.id)
    setEditNom(item.designation)
    setEditPrix(item.prixUnitaire.toFixed(2).replace('.', ','))
    setEditUnite(item.unite)
    setEditCategorie(item.categorie)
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
      const updated = await adminApi.updateItem(editingId, {
        designation: editNom,
        prixUnitaire: prix,
        unite: editUnite,
        categorie: editCategorie,
      })
      setItems((prev) => prev.map((i) => (i.id === editingId ? updated : i)))
      fermerEdition()
    } catch (err) {
      console.error('Erreur mise à jour item:', err)
      setActionError('Une erreur est survenue.')
    }
  }

  const [confirmDeactivateId, setConfirmDeactivateId] = useState<string | null>(null)

  const handleDelete = async (id: string) => {
    setActionError(null)
    setConfirmDeactivateId(null)
    try {
      await adminApi.deleteItem(id)
      setItems((prev) => prev.filter((i) => i.id !== id))
    } catch (err) {
      if (err instanceof ApiError && err.status === 409) {
        setConfirmDeactivateId(id)
      } else {
        console.error('Erreur suppression item:', err)
        setActionError('Une erreur est survenue.')
      }
    }
  }

  const handleDeactivate = async (id: string) => {
    setConfirmDeactivateId(null)
    setActionError(null)
    try {
      await adminApi.updateItem(id, { actif: false })
      setItems((prev) => prev.map((i) => (i.id === id ? { ...i, actif: false } : i)))
    } catch (err) {
      console.error('Erreur désactivation item:', err)
      setActionError('Une erreur est survenue.')
    }
  }

  const categoryLabels: Record<string, string> = {
    CASSE: 'Casse',
    LOCATION: 'Location',
    INTERVENTION: 'Intervention',
    ADHESION: 'Adhésion',
  }

  if (loading) return <LoadingSpinner message="Chargement des items..." />
  if (error) return <ErrorBanner message={error} />

  return (
    <div className={styles.dcard}>
      <h2 className={styles.dcardTitle}>Catalogue d'items facturables</h2>

      {confirmDeactivateId && (
        <div className={styles.tealBox} role="alert">
          Cet item est utilisé par des séjours existants et ne peut pas être supprimé.{' '}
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
          <caption className="sr-only">Catalogue d'items</caption>
          <thead>
            <tr>
              <th scope="col">Nom</th>
              <th scope="col">Catégorie</th>
              <th scope="col">Prix unitaire</th>
              <th scope="col">Unité</th>
              <th scope="col">Statut</th>
              <th scope="col" style={{ width: 160 }}>Actions</th>
            </tr>
          </thead>
          <tbody>
            {items.map((item) => (
              <tr key={item.id}>
                <td>
                  {editingId === item.id ? (
                    <>
                    <label className="sr-only" htmlFor={`nom-${item.id}`}>Nom de {item.designation}</label>
                    <input
                      className={styles.dformInput}
                      id={`nom-${item.id}`} autoFocus value={editNom}
                      onChange={(e) => setEditNom(e.target.value)}
                      style={{ padding: '6px 10px' }}
                    />
                    </>
                  ) : (
                    <strong>{item.designation}</strong>
                  )}
                </td>
                <td style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                  {editingId === item.id ? (
                    <>
                    <label className="sr-only" htmlFor={`categorie-${item.id}`}>Catégorie de {item.designation}</label>
                    <select
                      className={styles.dformInput}
                      id={`categorie-${item.id}`} value={editCategorie}
                      onChange={(e) => setEditCategorie(e.target.value)}
                      style={{ padding: '6px 10px' }}
                    >
                      <option value="CASSE">Casse</option>
                      <option value="LOCATION">Location</option>
                      <option value="INTERVENTION">Intervention</option>
                      <option value="ADHESION">Adhésion</option>
                    </select>
                    </>
                  ) : (
                    categoryLabels[item.categorie] ?? item.categorie
                  )}
                </td>
                <td>
                  {editingId === item.id ? (
                    <>
                    <label className="sr-only" htmlFor={`prix-${item.id}`}>Prix de {item.designation}</label>
                    <ChampNombre format="montant"
                      className={styles.dformInput}
                      id={`prix-${item.id}`} value={editPrix}
                      onChange={(v) => { setEditPrix(v); setRefusPrix(null) }}
                      erreur={refusPrix === 'edition' ? PRIX_INVALIDE : undefined}
                      style={{ width: 80, padding: '6px 10px' }}
                    />
                    </>
                  ) : (
                    <span className={styles.priceCell}>{formatEuros(item.prixUnitaire)}</span>
                  )}
                </td>
                <td style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                  {editingId === item.id ? (
                    <>
                    <label className="sr-only" htmlFor={`unite-${item.id}`}>Unité de {item.designation}</label>
                    <select
                      className={styles.dformInput}
                      id={`unite-${item.id}`} value={editUnite}
                      onChange={(e) => setEditUnite(e.target.value as 'UNITE' | 'SEJOUR')}
                      style={{ padding: '6px 10px' }}
                    >
                      <option value="UNITE">Unité</option>
                      <option value="SEJOUR">Séjour</option>
                    </select>
                    </>
                  ) : (
                    item.unite === 'UNITE' ? 'Unité' : 'Séjour'
                  )}
                </td>
                <td>
                  <span className={`${styles.actifBadge} ${item.actif ? styles.actifBadgeOn : styles.actifBadgeOff}`}>
                    {item.actif ? 'Actif' : 'Inactif'}
                  </span>
                </td>
                <td>
                  {editingId === item.id ? (
                    <div key="edition" style={{ display: 'flex', gap: 6 }}>
                      <button type="button" className={styles.btnValider} onClick={handleSaveEdit}><span className="sr-only">Enregistrer</span><span aria-hidden="true">✓</span></button>
                      <button type="button" className={styles.tblEdit} onClick={fermerEdition}><span className="sr-only">Annuler la modification</span><span aria-hidden="true">✕</span></button>
                    </div>
                  ) : (
                    item.actif && (
                      <div style={{ display: 'flex', gap: 6 }}>
                        {!item.obligatoire && (
                          <button
                            type="button"
                            className={styles.tblEdit}
                            onClick={() => handleStartEdit(item)}
                            autoFocus={retourFocus === item.id}
                          >
                            <span aria-hidden="true">✎</span> Modifier{' '}<span className="sr-only">{item.designation}</span>
                          </button>
                        )}
                        {!item.obligatoire && (
                          <button
                            type="button"
                            className={styles.tblDel}
                            onClick={() => handleDelete(item.id)}
                          >
                            Supprimer{' '}<span className="sr-only">{item.designation}</span>
                          </button>
                        )}
                      </div>
                    )
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </figure>

      <div className={`${styles.tarifNewForm} ${styles.tarifNewFormItems}`}>
        <div>
          <label className={`${styles.tnfLabel} requis`} htmlFor="nouvel-item-nom">Nom de l'item</label>
          <input
            className={styles.tnfInput}
            type="text"
            id="nouvel-item-nom" required value={newNom}
            onChange={(e) => setNewNom(e.target.value)}
            placeholder="Ex: Tasse cassée"
          />
        </div>
        <div>
          <label className={`${styles.tnfLabel} requis`} htmlFor="nouvel-item-prix">Prix (€)</label>
          <ChampNombre format="montant"
            className={styles.tnfInput}
            id="nouvel-item-prix" required value={newPrix}
            onChange={(v) => { setNewPrix(v); setRefusPrix(null) }}
            erreur={refusPrix === 'nouveau' ? PRIX_INVALIDE : undefined}
            placeholder="3,00"
          />
        </div>
        <div>
          <label className={`${styles.tnfLabel}`} htmlFor="nouvel-item-unite">Unité</label>
          <select
            className={styles.tnfInput}
            id="nouvel-item-unite" value={newUnite}
            onChange={(e) => setNewUnite(e.target.value as 'UNITE' | 'SEJOUR')}
          >
            <option value="UNITE">Unité</option>
            <option value="SEJOUR">Séjour</option>
          </select>
        </div>
        <div>
          <label className={`${styles.tnfLabel}`} htmlFor="nouvel-item-categorie">Catégorie</label>
          <select
            className={styles.tnfInput}
            id="nouvel-item-categorie" value={newCategorie}
            onChange={(e) => setNewCategorie(e.target.value)}
          >
            <option value="CASSE">Casse</option>
            <option value="LOCATION">Location</option>
            <option value="INTERVENTION">Intervention</option>
          </select>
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
