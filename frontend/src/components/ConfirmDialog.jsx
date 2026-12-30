import { useState } from 'react'
import { t } from '../lib/i18n.js'
import Modal from './Modal.jsx'

export default function ConfirmDialog({ title, confirm, danger, children, options, onConfirm, onClose }) {
  const [pending, setPending] = useState(false)

  const valider = async () => {
    setPending(true)
    try {
      await onConfirm()
    } finally {
      setPending(false)
    }
  }

  return (
    <Modal title={title} description={children} onClose={onClose} dismissible={!pending}>
      {options}
      <div className="modal-actions">
        <button type="button" className={`button ${danger ? 'button-danger' : 'button-primary'} button-wide`} disabled={pending} onClick={valider}>
          {pending ? t('En cours…') : confirm}
        </button>
        <button type="button" className="button button-quiet" onClick={onClose} disabled={pending}>{t('Annuler')}</button>
      </div>
    </Modal>
  )
}
