import { useRef, useState } from 'react'
import { useRattrapageFocus } from '../../hooks/useRattrapageFocus'

/**
 * Contenu principal de la page. Dans l'administration WordPress, la page fournit déjà
 * un repère `role="main"` : on n'en ajoute pas un second.
 */
export function Principal({ className, children }: { className?: string; children: React.ReactNode }) {
  const ref = useRef<HTMLDivElement>(null)
  useRattrapageFocus(ref)
  // Décidé une fois : changer de balise remonterait toute la page
  const [Balise] = useState(() => (document.querySelector('[role="main"]') ? 'div' : 'main') as 'div')
  return <Balise ref={ref} className={className}>{children}</Balise>
}
