import { X } from 'lucide-react'
import { useEffect, useId, useRef } from 'react'
import { t } from '../lib/i18n.js'

const FOCUSABLES = 'a[href], button:not([disabled]), input:not([disabled]):not([hidden]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex]:not([tabindex="-1"])'

/** Accessible dialog modal with Escape-to-close, focus trap and scroll locking. */
export default function Modal({ open = true, title, description, onClose, dismissible = true, wide = false, children }) {
  const titleId = useId()
  const descId = useId()
  const cardRef = useRef(null)

  useEffect(() => {
    if (!open) return undefined
    const card = cardRef.current
    const previous = document.activeElement
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    if (!card.contains(document.activeElement)) card.focus()

    const onTab = (event) => {
      if (event.key !== 'Tab') return
      const items = [...card.querySelectorAll(FOCUSABLES)].filter((item) => item.offsetParent !== null)
      if (items.length === 0) return
      const first = items[0]
      const last = items.at(-1)
      const outside = !card.contains(document.activeElement) || document.activeElement === card
      if (event.shiftKey && (outside || document.activeElement === first)) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && (outside || document.activeElement === last)) {
        event.preventDefault()
        first.focus()
      }
    }
    window.addEventListener('keydown', onTab)
    return () => {
      document.body.style.overflow = previousOverflow
      window.removeEventListener('keydown', onTab)
      if (previous instanceof HTMLElement && document.contains(previous)) previous.focus()
    }
  }, [open])

  useEffect(() => {
    if (!open) return undefined
    const onKeyDown = (event) => {
      if (event.key === 'Escape' && dismissible && onClose) onClose()
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [open, dismissible, onClose])

  if (!open) return null

  return (
    <div
      className="modal-backdrop"
      role="presentation"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget && dismissible && onClose) onClose()
      }}
    >
      <div
        ref={cardRef}
        tabIndex={-1}
        className={wide ? 'modal-card is-wide' : 'modal-card'}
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
