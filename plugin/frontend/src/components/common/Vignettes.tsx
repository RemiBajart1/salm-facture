interface VignettesProps {
  photos: { id: number | string; url: string }[]
  /** Absent : les photos ne peuvent pas être retirées */
  onRetirer?: (id: number | string, rang: number) => void
  /** « Retirer » une photo pas encore envoyée, « Supprimer » une photo enregistrée */
  action?: 'Retirer' | 'Supprimer'
  desactive?: boolean
}

/** Vignettes numérotées ; un appui ouvre la photo en grand. */
export function Vignettes({ photos, onRetirer, action = 'Retirer', desactive }: VignettesProps) {
  if (photos.length === 0) return null
  return (
    <ul style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 8, listStyle: 'none', padding: 0 }}>
      {photos.map((photo, i) => (
        <li key={photo.id} style={{ position: 'relative' }}>
          <a href={photo.url} target="_blank" rel="noreferrer">
            <img src={photo.url} alt={`Photo ${i + 1}`} style={{ width: 96, height: 96, objectFit: 'cover', borderRadius: 8 }} />
          </a>
          {onRetirer && (
            <button type="button" data-retirer disabled={desactive} style={{ position: 'absolute', top: 2, right: 2, width: 28, height: 28 }}
              onClick={() => onRetirer(photo.id, i)}>
              <span aria-hidden="true">✕</span><span className="sr-only">{action} la photo {i + 1}</span>
            </button>
          )}
        </li>
      ))}
    </ul>
  )
}
