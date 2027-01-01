import styles from '../gardien/Gardien.module.css'

export function AvertissementDacp() {
  return (
    <div className={styles.warnBox}>
      ⚠️ N'écrivez aucune donnée personnelle (noms, téléphones, santé…) et ne photographiez pas de personnes :
      uniquement des faits matériels ou des travaux nécessaires dans la maison.
    </div>
  )
}
