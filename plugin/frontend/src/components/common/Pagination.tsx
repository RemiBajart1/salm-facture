const TAILLES_PAGE = [10, 25, 100]

interface PaginationProps {
  /** Ex : « Séjours par page » */
  libelle: string
  taille: number
  onTaille: (taille: number) => void
  /** Numérotée à partir de 0 */
  page: number
  nbPages: number
  onPage: (page: number) => void
  classeListe: string
  classeBouton: string
}

export function Pagination({ libelle, taille, onTaille, page, nbPages, onPage, classeListe, classeBouton }: PaginationProps) {
  return (
    <nav aria-label="Pagination" style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', flexWrap: 'wrap', gap: 12, marginTop: 12 }}>
      <label style={{ fontSize: 13 }}>
        {libelle}{' '}
        <select className={classeListe} style={{ width: 'auto', padding: '4px 8px', fontSize: 13 }}
          value={taille} onChange={(e) => onTaille(Number(e.target.value))}>
          {TAILLES_PAGE.map((n) => <option key={n} value={n}>{n}</option>)}
        </select>
      </label>
      {nbPages > 1 && (
        <>
          <button type="button" className={classeBouton} disabled={page === 0} onClick={() => onPage(page - 1)}>
            <span aria-hidden="true">←</span> Précédent
          </button>
          <span style={{ fontSize: 13 }}>Page {page + 1} sur {nbPages}</span>
          <button type="button" className={classeBouton} disabled={page >= nbPages - 1} onClick={() => onPage(page + 1)}>
            Suivant <span aria-hidden="true">→</span>
          </button>
        </>
      )}
    </nav>
  )
}
