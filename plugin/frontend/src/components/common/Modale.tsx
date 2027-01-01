import { useEffect, useRef } from 'react'
import { useRattrapageFocus } from '../../hooks/useRattrapageFocus'

interface ModaleProps {
  className: string
  titreId: string
  onFermer: () => void
  children: React.ReactNode
}

/**
 * Fenêtre modale sur `<dialog>` : le navigateur retient le focus, ferme avec Échap
 * et rend le reste de la page inaccessible. Un clic hors du panneau ferme aussi.
 */
export function Modale({ className, titreId, onFermer, children }: ModaleProps) {
  const ref = useRef<HTMLDialogElement>(null)

  useRattrapageFocus(ref)

  useEffect(() => {
    const dialog = ref.current!
    const origine = document.activeElement as HTMLElement | null
    // jsdom n'implémente pas showModal
    if (dialog.showModal) dialog.showModal()
    else dialog.setAttribute('open', '')
    return () => {
      dialog.close?.()
      origine?.focus()
    }
  }, [])

  return (
    <dialog
      ref={ref}
      className={className}
      aria-labelledby={titreId}
      onCancel={(e) => { e.preventDefault(); onFermer() }}
      onClick={(e) => { if (e.target === e.currentTarget) onFermer() }}
    >
      {children}
    </dialog>
  )
}
