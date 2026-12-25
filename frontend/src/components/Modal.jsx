import { X } from 'lucide-react'
import { useEffect, useId } from 'react'
import { t } from '../lib/i18n.js'

/** Accessible dialog modal with Escape-to-close and scroll locking. */
export default function Modal({ open = true, title, description, onClose, dismissible = true, children }) {
  const titleId = useId()
  const descId = useId()

  useEffect(() => {
    if (!open) return undefined
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    const onKeyDown = (event) => {
      if (event.key === 'Escape' && dismissible && onClose) onClose()
    }
    window.addEventListener('keydown', onKeyDown)
    return () => {
      document.body.style.overflow = previousOverflow
      window.removeEventListener('keydown', onKeyDown)
    }
  }, [open, dismissible, onClose])

  if (!open) return null

  return (
    <div
      className="modal-backdrop"
      role="presentation"
      onClick={(event) => {
        if (event.target === event.currentTarget && dismissible && onClose) onClose()
      }}
    >
      <div
        className="modal-card"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={description ? descId : undefined}
      >
        <div className="modal-header">
          <div>
            <h2 id={titleId}>{title}</h2>
            {description && <p id={descId} className="modal-desc">{description}</p>}
          </div>
          {dismissible && onClose && (
            <button type="button" className="modal-close" onClick={onClose} aria-label={t('Fermer')}>
              <X size={20} aria-hidden="true" />
            </button>
          )}
        </div>
        <div className="modal-body">{children}</div>
      </div>
    </div>
  )
}
