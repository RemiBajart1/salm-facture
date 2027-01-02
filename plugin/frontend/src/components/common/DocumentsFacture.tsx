import { formatEuros } from '../../utils/calcul'
import type { DocumentFacture, TypeDocument } from '../../types'

const NOMS: Record<TypeDocument, string> = { FACTURE: 'Facture', AVOIR: 'Avoir', COMPLEMENT: 'Facture complémentaire' }

/** Factures, avoirs et compléments d'un séjour, chacun avec son PDF. */
export function DocumentsFacture({ documents }: { documents: DocumentFacture[] }) {
  if (documents.length === 0) return null
  return (
    <ul>
      {documents.map((d) => (
        <li key={d.id}>
          {NOMS[d.type]} <strong>{d.numero}</strong> : {formatEuros(d.montantTotal)}
          {d.statut === 'EMISE' && (d.type === 'AVOIR' ? ' (à rembourser)' : ' (à régler)')}
          {d.pdfUrl && (
            <>
              {' '}<a href={d.pdfUrl} target="_blank" rel="noreferrer">
                Ouvrir<span className="sr-only"> {d.numero} (nouvel onglet)</span>
              </a>
            </>
          )}
        </li>
      ))}
    </ul>
  )
}
