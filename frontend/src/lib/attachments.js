import { t } from './i18n.js'

export const MAX_ATTACHMENTS = 3
export const MAX_ATTACHMENT_BYTES = 2 * 1024 * 1024
export const MAX_TOTAL_ATTACHMENT_BYTES = 4 * 1024 * 1024
export const ACCEPT_ATTACHMENTS = '.jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt'

const ALLOWED_EXTENSIONS = new Set([
  'jpg', 'jpeg', 'png', 'webp', 'gif',
  'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt',
])

const IMAGE_EXTENSIONS = new Set(['jpg', 'jpeg', 'png', 'webp', 'gif'])

function fileExtension(name) {
  const index = String(name ?? '').lastIndexOf('.')
  return index >= 0 ? name.slice(index + 1).toLowerCase() : ''
}

export function revokeAttachmentEntries(entries) {
  for (const entry of entries ?? []) {
    if (entry?.previewUrl) URL.revokeObjectURL(entry.previewUrl)
  }
}

export function mergeAttachmentEntries(current, fileList) {
  const incoming = Array.from(fileList ?? [])
  if (incoming.length === 0) return { entries: current, error: null }

  if (current.length + incoming.length > MAX_ATTACHMENTS) {
    return {
      entries: current,
      error: t('Vous pouvez joindre au maximum {max} fichiers par message.', { max: MAX_ATTACHMENTS }),
    }
  }

  let totalBytes = current.reduce((sum, entry) => sum + entry.file.size, 0)
  const added = []

  for (const file of incoming) {
    const ext = fileExtension(file.name)
    if (!ALLOWED_EXTENSIONS.has(ext)) {
      revokeAttachmentEntries(added)
      return {
        entries: current,
        error: t('Format de fichier non autorisé ou invalide (images, PDF, Office, CSV ou TXT, 2 Mo max).'),
      }
    }
    if (file.size === 0) {
      revokeAttachmentEntries(added)
      return {
        entries: current,
        error: t('Le fichier joint est invalide ou vide.'),
      }
    }
    if (file.size > MAX_ATTACHMENT_BYTES) {
      revokeAttachmentEntries(added)
      return {
        entries: current,
        error: t('Chaque pièce jointe ne doit pas dépasser 2 Mo.'),
      }
    }
    totalBytes += file.size
    if (totalBytes > MAX_TOTAL_ATTACHMENT_BYTES) {
      revokeAttachmentEntries(added)
      return {
        entries: current,
        error: t('La taille totale des pièces jointes ne doit pas dépasser 4 Mo.'),
      }
    }

    const isImage = IMAGE_EXTENSIONS.has(ext)
    added.push({
      id: `${file.name}-${file.size}-${file.lastModified}-${Math.random().toString(36).slice(2, 8)}`,
      file,
      isImage,
      previewUrl: isImage ? URL.createObjectURL(file) : null,
    })
  }

  return { entries: [...current, ...added], error: null }
}
