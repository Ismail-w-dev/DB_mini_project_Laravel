import { t } from './i18n.js'

const COTE = 400

export async function preparerPhoto(fichier) {
  let image
  try {
    image = await createImageBitmap(fichier, { imageOrientation: 'from-image' })
  } catch {
    throw new Error(t('Cette image ne peut pas être lue. Choisissez une photo JPG, PNG ou WebP.'))
  }
  const cote = Math.min(image.width, image.height)
  const canvas = document.createElement('canvas')
  canvas.width = COTE
  canvas.height = COTE
  const contexte = canvas.getContext('2d')
  contexte.fillStyle = '#fff'
  contexte.fillRect(0, 0, COTE, COTE)
  contexte.drawImage(image, (image.width - cote) / 2, (image.height - cote) / 2, cote, cote, 0, 0, COTE, COTE)
  image.close()
  return canvas.toDataURL('image/jpeg', 0.85)
}

export async function preparerSignature(fichier) {
  let image
  try {
    image = await createImageBitmap(fichier, { imageOrientation: 'from-image' })
  } catch {
    throw new Error(t('Cette image ne peut pas être lue. Choisissez une photo JPG, PNG ou WebP.'))
  }
  const scale = Math.min(1, 720 / image.width, 360 / image.height)
  const width = Math.max(1, Math.round(image.width * scale))
  const height = Math.max(1, Math.round(image.height * scale))
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const contexte = canvas.getContext('2d')
  contexte.fillStyle = '#fff'
  contexte.fillRect(0, 0, width, height)
  contexte.drawImage(image, 0, 0, width, height)
  image.close()
  return canvas.toDataURL('image/jpeg', 0.88)
}
