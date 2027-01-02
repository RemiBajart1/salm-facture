import { useRef, useState } from 'react'
import { useRattrapageFocus } from '../../hooks/useRattrapageFocus'

/**
 * Contenu principal de la page. L'administration WordPress et les thèmes du site fournissent
 * déjà un repère principal : on n'en ajoute pas un second.
 */
export function Principal({ className, children }: { className?: string; children: React.ReactNode }) {
  const ref = useRef<HTMLDivElement>(null)
  useRattrapageFocus(ref)
  // Décidé une fois : changer de balise remonterait toute la page.
  // Le nôtre est ignoré : au changement d'écran, celui de la page quittée est encore là.
  const [Balise] = useState(() => (document.querySelector('[role="main"]:not([data-locagest]), main:not([data-locagest])') ? 'div' : 'main') as 'div')
  return <Balise ref={ref} className={className} data-locagest>{children}</Balise>
}
