import { t } from './i18n.js'

export const NIVEAUX_GROUPS = [
  {
    label: 'Cycle d’Ingénieur',
    options: [
      { value: 'BDCC1', label: 'BDCC1 — Big Data & Cloud Computing (1re année)' },
      { value: 'BDCC2', label: 'BDCC2 — Big Data & Cloud Computing (2e année)' },
      { value: 'BDCC3', label: 'BDCC3 — Big Data & Cloud Computing (3e année)' },
      { value: 'CCN1', label: 'CCN1 — Cybersécurité & Confiance Numérique (1re année)' },
      { value: 'CCN2', label: 'CCN2 — Cybersécurité & Confiance Numérique (2e année)' },
      { value: 'CCN3', label: 'CCN3 — Cybersécurité & Confiance Numérique (3e année)' },
      { value: 'GLSID1', label: 'GLSID1 — Génie du Logiciel et Systèmes Distribués (1re année)' },
      { value: 'GLSID2', label: 'GLSID2 — Génie du Logiciel et Systèmes Distribués (2e année)' },
      { value: 'GLSID3', label: 'GLSID3 — Génie du Logiciel et Systèmes Distribués (3e année)' },
      { value: 'GIL1', label: 'GIL1 — Génie Industriel et Logistique (1re année)' },
      { value: 'GIL2', label: 'GIL2 — Génie Industriel et Logistique (2e année)' },
      { value: 'GIL3', label: 'GIL3 — Génie Industriel et Logistique (3e année)' },
      { value: 'GMSI1', label: 'GMSI1 — Génie Mécanique des Systèmes Industriels (1re année)' },
      { value: 'GMSI2', label: 'GMSI2 — Génie Mécanique des Systèmes Industriels (2e année)' },
      { value: 'GMSI3', label: 'GMSI3 — Génie Mécanique des Systèmes Industriels (3e année)' },
      { value: 'GECSI1', label: 'GECSI1 — Génie Électrique et Contrôle des Systèmes Industriels (1re année)' },
      { value: 'GECSI2', label: 'GECSI2 — Génie Électrique et Contrôle des Systèmes Industriels (2e année)' },
      { value: 'GECSI3', label: 'GECSI3 — Génie Électrique et Contrôle des Systèmes Industriels (3e année)' },
      { value: 'GEER1', label: 'GEER1 — Génie Électrique et Énergies Renouvelables (1re année)' },
      { value: 'GEER2', label: 'GEER2 — Génie Électrique et Énergies Renouvelables (2e année)' },
      { value: 'GEER3', label: 'GEER3 — Génie Électrique et Énergies Renouvelables (3e année)' },
    ],
  },
  {
    label: 'Cycle Master',
    options: [
      { value: 'SDIA1', label: 'SDIA1 — Systèmes Distribués et Intelligence Artificielle (M1)' },
      { value: 'SDIA2', label: 'SDIA2 — Systèmes Distribués et Intelligence Artificielle (M2)' },
      { value: 'MRMI1', label: 'MRMI1 — Mécanique, Robotique et Matériaux Innovants (M1)' },
      { value: 'MRMI2', label: 'MRMI2 — Mécanique, Robotique et Matériaux Innovants (M2)' },
      { value: 'GESII1', label: 'GESII1 — Génie Électrique et Systèmes Industriels Intelligents (M1)' },
      { value: 'GESII2', label: 'GESII2 — Génie Électrique et Systèmes Industriels Intelligents (M2)' },
      { value: 'ICMD1', label: 'ICMD1 — Ingénierie Commerciale et Marketing Digital (M1)' },
      { value: 'ICMD2', label: 'ICMD2 — Ingénierie Commerciale et Marketing Digital (M2)' },
      { value: 'TNPEIC1', label: 'TNPEIC1 — Transformation Numérique des Processus Éducatifs (M1)' },
      { value: 'TNPEIC2', label: 'TNPEIC2 — Transformation Numérique des Processus Éducatifs (M2)' },
    ],
  },
  {
    label: 'Licence d’Éducation',
    options: [
      { value: 'LE-SEG1', label: 'LE-SEG1 — Sciences Économiques et Gestion (1re année)' },
      { value: 'LE-SEG2', label: 'LE-SEG2 — Sciences Économiques et Gestion (2e année)' },
      { value: 'LE-SEG3', label: 'LE-SEG3 — Sciences Économiques et Gestion (3e année)' },
    ],
  },
]

export const NIVEAUX = NIVEAUX_GROUPS.flatMap((group) => group.options.map((option) => option.value))

export const FINAL_YEAR_NIVEAUX = new Set([
  'BDCC3', 'CCN3', 'GLSID3', 'GIL3', 'GMSI3', 'GECSI3', 'GEER3',
  'SDIA2', 'MRMI2', 'GESII2', 'ICMD2', 'TNPEIC2',
  'LE-SEG3',
  'Bac+5', 'Doctorat',
])

export const isFinalYearNiveau = (niveau) => Boolean(niveau && FINAL_YEAR_NIVEAUX.has(String(niveau).trim()))

export const ENGINEERING_SECOND_YEARS = new Set([
  'BDCC2', 'CCN2', 'GLSID2', 'GIL2', 'GMSI2', 'GECSI2', 'GEER2',
])

export const canPreside = (niveau) => Boolean(niveau && ENGINEERING_SECOND_YEARS.has(String(niveau).trim().toUpperCase()))

const STUDENT_EMAIL_REGEX = /^[a-z]+(?:-[a-z]+)*(?:\.[a-z]+(?:-[a-z]+)*)+[0-9]{0,2}-etu@etu\.univh2c\.ma$/

const BLOCKED_NAME_WORDS = new Set([
  'admin', 'administrateur', 'administration', 'root', 'system', 'systeme',
  'superadmin', 'moderator', 'moderateur', 'test', 'testing', 'tester',
  'user', 'utilisateur', 'guest', 'invite', 'anonymous', 'anonyme',
  'inconnu', 'unknown', 'null', 'none', 'undefined', 'fake', 'troll',
  'hacker', 'azerty', 'qwerty', 'asdf', 'lol', 'lmao', 'mdr', 'ptdr',
  'haha', 'hehe', 'hihi', 'xd', 'wtf', 'omg', 'enset', 'director',
  'directeur', 'president', 'presidente', 'fuck', 'shit', 'bitch',
  'asshole', 'pute', 'putain', 'merde', 'salope', 'encule', 'connard',
  'batard', 'zebi', 'nik', 'kahba', 'zamel',
])

const TRIVIAL_APOGEE = new Set([
  '0123456', '123456', '1234567', '12345678', '123456789',
  '01234567', '987654', '876543', '87654321', '98765432', '76543210',
])

export const PASSWORD_RULES = [
  { label: '8 caractères', test: (value) => value.length >= 8 },
  { label: 'une majuscule', test: (value) => /\p{Lu}/u.test(value) },
  { label: 'une minuscule', test: (value) => /\p{Ll}/u.test(value) },
  { label: 'un chiffre', test: (value) => /\p{N}/u.test(value) },
  { label: 'un symbole', test: (value) => /[^\p{L}\p{N}\s]/u.test(value) },
]

function normalizeName(value) {
  const base = typeof value.normalize === 'function' ? value.normalize('NFC') : value
  return base.trim().replace(/\s+/g, ' ')
}

function foldAscii(value) {
  return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
}

export function formatName(value) {
  const clean = normalizeName(value ?? '')
  if (!clean) return ''
  return clean.replace(/[\p{L}\p{M}]+/gu, (word) => {
    const chars = Array.from(word)
    return chars[0].toLocaleUpperCase() + chars.slice(1).join('').toLocaleLowerCase()
  })
}

export function deriveNamesFromEmail(value) {
  const clean = String(value ?? '').trim().toLowerCase()
  if (!STUDENT_EMAIL_REGEX.test(clean)) return null
  const local = clean.slice(0, -'@etu.univh2c.ma'.length).replace(/-etu$/, '').replace(/[0-9]{1,2}$/, '')
  const parts = local.split('.').filter(Boolean)
  if (parts.length < 2) return null
  return {
    prenom: formatName(parts[0]),
    nom: formatName(parts.slice(1).join(' ')),
  }
}

export const required = (message) => (value) => (value.trim() ? null : t(message))

function validatePersonNameText(value) {
  const clean = normalizeName(value)
  if (/\p{N}/u.test(clean)) return t('Ce champ ne doit contenir aucun chiffre.')
  if (clean.length < 2 || clean.length > 50) return t('Ce champ doit contenir entre 2 et 50 caractères.')
  if (!/^\p{L}(?:[\p{L}]|[ '\u2019-](?=\p{L}))+$/u.test(clean)) {
    return t('Utilisez uniquement des lettres, espaces, tirets ou apostrophes.')
  }
  if (/(.)\1\1/iu.test(clean)) return t('Saisissez un vrai nom professionnel.')
  const words = foldAscii(clean).split(/[ '\u2019-]+/).filter(Boolean)
  if (words.some((word) => BLOCKED_NAME_WORDS.has(word))) {
    return t('Saisissez un vrai nom professionnel.')
  }
  return null
}

export const personName = (missingMessage) => (value) => {
  if (!value.trim()) return t(missingMessage)
  return validatePersonNameText(value)
}

export const email = (value) => {
  if (!value.trim()) return t('Saisissez votre adresse e-mail.')
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim()) ? null : t('Saisissez une adresse e-mail valide.')
}

export const studentAddress = (value) => {
  const basic = email(value)
  if (basic) return basic
  return STUDENT_EMAIL_REGEX.test(value.trim().toLowerCase())
    ? null
    : t('Utilisez votre adresse étudiante, sous la forme prenom.nom-etu@etu.univh2c.ma.')
}

/** Same form as StudentIdentity::STUDENT_EMAIL in Laravel. */
export const studentEmail = (value) => {
  const basic = email(value)
  if (basic) return basic
  const clean = value.trim().toLowerCase()
  if (!STUDENT_EMAIL_REGEX.test(clean)) {
    return t('Utilisez votre adresse étudiante, sous la forme prenom.nom-etu@etu.univh2c.ma.')
  }
  const names = deriveNamesFromEmail(clean)
  if (!names || validatePersonNameText(names.prenom) || validatePersonNameText(names.nom)) {
    return t('Cette adresse e-mail ne permet pas de générer un nom et un prénom professionnels valides.')
  }
  return null
}

export const phone = (value) => {
  const clean = value.trim()
  if (!clean) return null
  const compact = clean.replace(/[ .-]+/g, '')
  if (!/^(?:(?:\+|00)212|0)[567][0-9]{8}$/.test(compact)) {
    return t('Saisissez un numéro marocain valide, par exemple 06 12 34 56 78.')
  }
  if (/^(.)\1{7}$/.test(compact.slice(-8))) {
    return t('Saisissez un numéro marocain valide, par exemple 06 12 34 56 78.')
  }
  return null
}

/** Masks an email as "a*************@domain.tld". */
export function maskEmail(value) {
  if (!value || !value.includes('@')) return value ?? ''
  const [local, domain] = value.split('@')
  if (local.length <= 1) return `${local}*@${domain}`
  return `${local[0]}${'*'.repeat(local.length - 1)}@${domain}`
}

export const apogee = (value) => {
  const clean = value.trim()
  if (!clean) return t('Saisissez votre numéro Apogée.')
  if (!/^[0-9]{6,10}$/.test(clean)) return t('Le numéro Apogée ne contient que des chiffres (6 à 10).')
  if (/^(.)\1+$/.test(clean) || clean.startsWith('000') || TRIVIAL_APOGEE.has(clean)) {
    return t('Saisissez un numéro Apogée valide.')
  }
  return null
}

function forbiddenPasswordTokens(values) {
  const tokens = []
  if (values?.email) {
    const local = String(values.email).trim().toLowerCase().split('@')[0].replace(/-etu$/, '')
    for (const part of local.split(/[._\-0-9]+/)) {
      if (part.length >= 3) tokens.push(part)
    }
    const derived = deriveNamesFromEmail(values.email)
    if (derived) {
      if (derived.prenom.length >= 3) tokens.push(derived.prenom.toLowerCase())
      if (derived.nom.length >= 3) tokens.push(derived.nom.toLowerCase())
    }
  }
  for (const name of [values?.prenom, values?.nom]) {
    if (name && name.length >= 3) tokens.push(name.toLowerCase())
  }
  if (values?.apogee) {
    const num = String(values.apogee).trim().toLowerCase()
    if (num.length >= 3) tokens.push(num)
  }
  return Array.from(new Set(tokens))
}

export const newPassword = (value, values = {}) => {
  if (!value) return t('Choisissez un mot de passe.')
  if (value.length > 72) return t('Le mot de passe ne doit pas dépasser 72 caractères.')
  const missing = PASSWORD_RULES.filter((rule) => !rule.test(value)).map((rule) => t(rule.label))
  if (missing.length) return t('Il manque : {liste}.', { liste: missing.join(', ') })
  const lower = value.toLowerCase()
  if (forbiddenPasswordTokens(values).some((token) => lower.includes(token))) {
    return t('Le mot de passe ne doit pas contenir votre nom, votre e-mail ou votre numéro Apogée.')
  }
  return null
}

export const samePassword = (value, values) => {
  if (!value) return t('Confirmez votre mot de passe.')
  return value === values.password ? null : t('Les deux mots de passe ne sont pas identiques.')
}
