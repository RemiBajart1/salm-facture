import { useEffect, useState, type ReactNode } from 'react'
import { acompteApi } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import { formatDateCourt } from '../../utils/dates'
import { ErrorBanner } from './ErrorBanner'
import type { DocumentHistorique, TypeDocument } from '../../types'

const NOMS: Record<TypeDocument, string> = {
  FACTURE: 'Facture', AVOIR: 'Avoir', COMPLEMENT: 'Facture complémentaire', ACOMPTE: "Facture d'acompte",
}

function etat(d: DocumentHistorique) {
  if (d.statut === 'INVALIDE') return d.remplaceePar ? `annulée et remplacée par ${d.remplaceePar}` : 'annulée'
  if (d.avoirs.length > 0) return `avoir ${d.avoirs.join(', ')}`
  if (d.statut === 'EMISE') return d.type === 'AVOIR' ? 'à rembourser' : 'à régler'
  if (d.type !== 'AVOIR') return 'payée'
  if (!d.remboursement) return 'soldé'
  return `remboursé le ${formatDateCourt(d.remboursement.date)} par ${d.remboursement.mode === 'VIREMENT' ? 'virement' : 'chèque'}`
}

/** Historique des factures d'un séjour. `version` change quand un document a pu être établi. */
export function HistoriqueFactures({ sejourId, version, actions, classes, titre: Titre = 'h3' }: {
  sejourId: string
  version?: unknown
  actions?: (document: DocumentHistorique) => ReactNode
  /** Habillage de l'écran qui l'accueille. */
  classes?: { bloc?: string; titre?: string }
  titre?: 'h2' | 'h3'
}) {
  const [documents, setDocuments] = useState<DocumentHistorique[]>([])
  const [erreur, setErreur]       = useState(false)

  useEffect(() => {
    acompteApi.historique(sejourId)
      .then((recus) => { setDocuments(recus); setErreur(false) })
      .catch(() => setErreur(true))
  }, [sejourId, version])

  if (erreur) return <ErrorBanner message="Impossible de charger l'historique des factures." />
  if (documents.length === 0) return null
  return (
    <section className={classes?.bloc}>
      <Titre className={classes?.titre}>Historique des factures</Titre>
      <ul>
        {documents.map((d) => (
          <li key={d.id}>
            {NOMS[d.type]} <strong>{d.numero}</strong> du {formatDateCourt(d.dateEmission)} : {formatEuros(d.montantTotal)} ({etat(d)})
            {d.pdfUrl && (
              <>
                {' '}<a href={d.pdfUrl} target="_blank" rel="noreferrer">
                  Ouvrir<span className="sr-only"> {d.numero} (nouvel onglet)</span>
                </a>
              </>
            )}
            {actions?.(d)}
          </li>
        ))}
      </ul>
    </section>
  )
}
