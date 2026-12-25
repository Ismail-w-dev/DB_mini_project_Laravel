import { CircleAlert, CircleCheck, Info, X } from 'lucide-react'
import { useCallback, useRef, useState } from 'react'
import { ToastContext } from './useToast.js'
import { t } from '../lib/i18n.js'

const ICONS = {
  success: CircleCheck,
  error: CircleAlert,
  info: Info,
}

export default function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([])
  const counter = useRef(0)

  const dismiss = useCallback((id) => {
    setToasts((list) => list.filter((item) => item.id !== id))
  }, [])

  const notify = useCallback((message, tone = 'success') => {
    if (!message) return
    const id = ++counter.current
    setToasts((list) => [...list.slice(-3), { id, message, tone }])
    window.setTimeout(() => dismiss(id), 4500)
  }, [dismiss])

  return (
    <ToastContext value={{ notify }}>
      {children}
      {toasts.length > 0 && (
        <div className="toast-stack" aria-live="polite" aria-atomic="false">
          {toasts.map((toast) => {
            const Icon = ICONS[toast.tone] ?? Info
            return (
              <div key={toast.id} className={`toast toast-${toast.tone}`} role={toast.tone === 'error' ? 'alert' : 'status'}>
                <Icon size={18} aria-hidden="true" />
                <p>{toast.message}</p>
                <button type="button" className="toast-close" onClick={() => dismiss(toast.id)} aria-label={t('Fermer la notification')}>
                  <X size={16} aria-hidden="true" />
                </button>
              </div>
            )
          })}
        </div>
      )}
    </ToastContext>
  )
}
