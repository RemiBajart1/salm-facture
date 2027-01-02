import type { ReleveFioul } from '../../types'
import { MOBILE, useMediaQuery } from '../../hooks/useMediaQuery'
import { formatDateCourt } from '../../utils/dates'
import styles from '../responsable/Desktop.module.css'

const H = 220, GAUCHE = 56, DROITE = 16, HAUT = 12, BAS = 28
const litres = (n: number) => `${n.toLocaleString('fr-FR')} L`
const MOMENTS = { ARRIVEE: 'Arrivée', DEPART: 'Départ' }

/** Stock de la cuve relevé au fil du temps ; le tableau en donne la version texte. */
export function GrapheFioul({ releves }: { releves: ReleveFioul[] }) {
  // Largeur proche de l'affichage réel : le texte du SVG garde une taille lisible.
  const L = useMediaQuery(MOBILE) ? 300 : 900
  if (releves.length === 0) return <p>Aucun relevé de la cuve sur les douze derniers mois.</p>

  const jour = (r: ReleveFioul) => Date.parse(r.date)
  const debut = jour(releves[0]!)
  const duree = jour(releves[releves.length - 1]!) - debut
  // Plafond au millier supérieur, pour des graduations lisibles.
  const max = Math.max(1000, Math.ceil(Math.max(...releves.map((r) => r.litres)) / 1000) * 1000)
  const x = (r: ReleveFioul) => GAUCHE + (duree ? (jour(r) - debut) / duree : 0.5) * (L - GAUCHE - DROITE)
  const y = (n: number) => HAUT + (1 - n / max) * (H - HAUT - BAS)
  const dernier = releves[releves.length - 1]!

  return (
    <>
      <p>Dernier relevé : <strong>{litres(dernier.litres)}</strong> le {formatDateCourt(dernier.date)}.</p>
      <svg viewBox={`0 0 ${L} ${H}`} width="100%" aria-hidden="true" focusable="false">
        {[0, max / 2, max].map((n) => (
          <g key={n}>
            <line x1={GAUCHE} x2={L - DROITE} y1={y(n)} y2={y(n)} stroke="var(--border)" />
            <text x={GAUCHE - 8} y={y(n) + 4} textAnchor="end" fontSize="11" fill="var(--text-muted)">{litres(n)}</text>
          </g>
        ))}
        <polyline
          points={releves.map((r) => `${x(r)},${y(r.litres)}`).join(' ')}
          fill="none" stroke="var(--forest)" strokeWidth="2" strokeLinejoin="round"
        />
        {releves.map((r, i) => (
          <circle key={i} cx={x(r)} cy={y(r.litres)} r="4" fill="var(--forest)" stroke="white" strokeWidth="2">
            <title>{`${formatDateCourt(r.date)} : ${litres(r.litres)}`}</title>
          </circle>
        ))}
        <text x={GAUCHE} y={H - 8} fontSize="11" fill="var(--text-muted)">{formatDateCourt(releves[0]!.date)}</text>
        {duree > 0 && (
          <text x={L - DROITE} y={H - 8} textAnchor="end" fontSize="11" fill="var(--text-muted)">{formatDateCourt(dernier.date)}</text>
        )}
      </svg>
      <details>
        <summary>Voir les relevés ({releves.length})</summary>
        <figure className={styles.tableWrap} tabIndex={0}>
          <figcaption className="sr-only">Tableau défilable</figcaption>
          <table className={styles.table}>
            <caption className="sr-only">Relevés de la cuve à fioul</caption>
            <thead>
              <tr><th scope="col">Date</th><th scope="col">Moment</th><th scope="col">Séjour</th><th scope="col">Stock</th></tr>
            </thead>
            <tbody>
              {releves.map((r, i) => (
                <tr key={i}>
                  <td>{formatDateCourt(r.date)}</td>
                  <td>{MOMENTS[r.moment]}</td>
                  <td>{r.locataire}</td>
                  <td>{litres(r.litres)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </figure>
      </details>
    </>
  )
}
