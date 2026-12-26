import { Download, FileText, X } from 'lucide-react'
import { formatFileSize } from '../lib/format.js'
import { t } from '../lib/i18n.js'
import Modal from './Modal.jsx'

export function AttachmentDraftStrip({ entries, onRemove, disabled }) {
  if (!entries || entries.length === 0) return null

  return (
    <ul className="att-draft-list" aria-label={t('Pièces jointes sélectionnées')}>
      {entries.map((entry) => (
        <li key={entry.id} className="att-draft-chip">
          {entry.isImage && entry.previewUrl ? (
            <img src={entry.previewUrl} alt="" className="att-draft-thumb" />
          ) : (
            <span className="att-draft-icon" aria-hidden="true">
              <FileText size={16} />
            </span>
          )}
          <span className="att-draft-meta">
            <strong dir="auto">{entry.file.name}</strong>
            <small>{formatFileSize(entry.file.size)}</small>
          </span>
          <button
            type="button"
            className="att-draft-remove"
            disabled={disabled}
            onClick={() => onRemove(entry.id)}
            aria-label={t('Retirer {nom}', { nom: entry.file.name })}
          >
            <X size={14} aria-hidden="true" />
          </button>
        </li>
      ))}
    </ul>
  )
}

export function AttachmentGallery({ attachments, onPreview }) {
  if (!attachments || attachments.length === 0) return null

  const images = attachments.filter((att) => att.is_image && att.preview_url)
  const files = attachments.filter((att) => !att.is_image || !att.preview_url)

  return (
    <div className="att-gallery">
      {images.length > 0 && (
        <div className="att-images">
          {images.map((att) => (
            <button
              key={att.id}
              type="button"
              className="att-image-btn"
              onClick={() => onPreview?.(att)}
              aria-label={t('Agrandir {nom}', { nom: att.name })}
            >
              <img src={att.preview_url} alt={att.name} loading="lazy" />
            </button>
          ))}
        </div>
      )}
      {files.length > 0 && (
        <ul className="att-files">
          {files.map((att) => (
            <li key={att.id}>
              <a href={att.url} download className="att-file-card">
                <FileText size={16} aria-hidden="true" />
                <span className="att-file-meta">
                  <strong dir="auto">{att.name}</strong>
                  <small>{formatFileSize(att.size)}</small>
                </span>
                <Download size={15} aria-hidden="true" />
              </a>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

export function ImageLightbox({ attachment, onClose }) {
  if (!attachment) return null

  return (
    <Modal title={attachment.name} description={formatFileSize(attachment.size)} onClose={onClose}>
      <div className="att-lightbox">
        <img src={attachment.preview_url} alt={attachment.name} className="att-lightbox-img" />
        <div className="modal-actions">
          <a href={attachment.url} download className="button button-primary button-wide">
            <Download size={16} aria-hidden="true" />{' '}{t('Télécharger')}
          </a>
          <button type="button" className="button button-quiet" onClick={onClose}>
            {t('Fermer')}
          </button>
        </div>
      </div>
    </Modal>
  )
}
