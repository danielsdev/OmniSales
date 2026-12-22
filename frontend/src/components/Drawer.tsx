import { useLayoutEffect, useRef, type ReactNode } from 'react'
import { X } from 'lucide-react'

export function Drawer({ title, children, close }: { title: string; children: ReactNode; close: () => void }) {
  const ref = useRef<HTMLDialogElement>(null)

  // Close before React detaches the dialog so the browser restores focus to the opener.
  useLayoutEffect(() => {
    const dialog = ref.current!
    dialog.showModal()
    return () => dialog.close()
  }, [])

  return (
    <dialog
      ref={ref} aria-labelledby="drawer-title" onCancel={close}
      onClick={event => { if (event.target === event.currentTarget) close() }}
    >
      <div className="flex min-h-full flex-col">
        <div className="drawer-heading">
          <h2 id="drawer-title">{title}</h2>
          <button className="icon-button" type="button" aria-label="Fechar" onClick={close}><X /></button>
        </div>
        {children}
      </div>
    </dialog>
  )
}
