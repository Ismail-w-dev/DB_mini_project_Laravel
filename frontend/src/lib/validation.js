import { t } from './i18n.js'

export const NIVEAUX = ['Bac+1', 'Bac+2', 'Bac+3', 'Bac+4', 'Bac+5', 'Doctorat']

export const PASSWORD_RULES = [
  { label: '8 caractères', test: (value) => value.length >= 8 },
  { label: 'une lettre', test: (value) => /\p{L}/u.test(value) },
  { label: 'un chiffre', test: (value) => /\p{N}/u.test(value) },
]

export const required = (message) => (value) => (value.trim() ? null : t(message))

export const personName = (missingMessage) => (value) => {
  if (!value.trim()) return t(missingMessage)
  return /^[\p{L}\p{M} '\u2019-]+$/u.test(value.trim())
    ? null
    : t('Utilisez uniquement des lettres, espaces, tirets ou apostrophes.')
}

export const email = (value) => {
  if (!value.trim()) return t('Saisissez votre adresse e-mail.')
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim()) ? null : t('Saisissez une adresse e-mail valide.')
}

/** Same form as RegisterRequest::STUDENT_EMAIL in Laravel. */
export const studentEmail = (value) =>
  email(value) ??
  (/^[a-z0-9_-]+(\.[a-z0-9_-]+)+-etu@etu\.univh2c\.ma$/i.test(value.trim())
    ? null
    : t('Utilisez votre adresse étudiante, sous la forme prenom.nom-etu@etu.univh2c.ma.'))

export const phone = (value) =>
  !value.trim() || /^(?=(?:[^0-9]*[0-9]){9,})\+?[0-9 .-]{9,20}$/.test(value.trim())
    ? null
    : t('Saisissez un numéro valide, par exemple 06 12 34 56 78.')

/** Masks an email as "a*************@domain.tld". */
export function maskEmail(value) {
  if (!value || !value.includes('@')) return value ?? ''
  const [local, domain] = value.split('@')
  if (local.length <= 1) return `${local}*@${domain}`
  return `${local[0]}${'*'.repeat(local.length - 1)}@${domain}`
}

export const apogee = (value) => {
  if (!value.trim()) return t('Saisissez votre numéro Apogée.')
  return /^[0-9]{5,12}$/.test(value.trim()) ? null : t('Le numéro Apogée ne contient que des chiffres (5 à 12).')
}

export const newPassword = (value) => {
  if (!value) return t('Choisissez un mot de passe.')
  if (value.length > 72) return t('Le mot de passe ne doit pas dépasser 72 caractères.')
  const missing = PASSWORD_RULES.filter((rule) => !rule.test(value)).map((rule) => t(rule.label))
  return missing.length ? t('Il manque : {liste}.', { liste: missing.join(', ') }) : null
}

export const samePassword = (value, values) => {
  if (!value) return t('Confirmez votre mot de passe.')
  return value === values.password ? null : t('Les deux mots de passe ne sont pas identiques.')
}
