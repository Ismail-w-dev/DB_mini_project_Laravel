import { getLocale, localeTag, t } from './i18n.js'

const DAY = { day: 'numeric', month: 'short', year: 'numeric' }
const cache = new Map()

function intl(Type, options = {}) {
  const key = `${Type.name}:${localeTag()}:${JSON.stringify(options)}`
  if (!cache.has(key)) cache.set(key, new Type(localeTag(), options))
  return cache.get(key)
}

const isoler = (text) => (getLocale() === 'ar' && text ? `\u2068${text}\u2069` : text)
const numberFormat = (options) => intl(Intl.NumberFormat, options)
const dateFormat = (options) => intl(Intl.DateTimeFormat, options)

export const formatNumber = (value) => numberFormat().format(value ?? 0)
export const formatHours = (value) =>
  isoler(t('{nombre} h', { nombre: numberFormat({ maximumFractionDigits: 1 }).format(value ?? 0) }))
export const formatPercent = (value) => numberFormat({ style: 'percent', maximumFractionDigits: 0 }).format(value)
export const formatMoney = (value) => isoler(t('{montant} DH', { montant: formatNumber(Math.round(value ?? 0)) }))

/** "2026-12-14" is a calendar date: read it in local time, not as UTC midnight. */
export function parseDay(value) {
  const [year, month, day] = value.slice(0, 10).split('-').map(Number)
  return new Date(year, month - 1, day)
}

export const toDay = (date) =>
  [date.getFullYear(), date.getMonth() + 1, date.getDate()].map((n) => String(n).padStart(2, '0')).join('-')

/** Today as "2026-12-14", in local time. */
export const localToday = () => toDay(new Date())
export const dansJours = (jours) => {
  const date = new Date()
  date.setDate(date.getDate() + jours)
  return toDay(date)
}

export const formatDay = (value) => dateFormat({ weekday: 'short', day: 'numeric', month: 'short' }).format(parseDay(value))
/** "lundi" */
export const formatWeekday = (value) => dateFormat({ weekday: 'long' }).format(parseDay(value))
/** "4 janvier" */
export const formatLongDay = (value) => isoler(dateFormat({ day: 'numeric', month: 'long' }).format(parseDay(value)))
export const formatFullDay = (value) =>
  isoler(dateFormat({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(parseDay(value)))
export const formatDate = (value) => {
  if (!value) return ''
  return isoler(dateFormat(DAY).format(value.length > 10 ? new Date(value) : parseDay(value)))
}
export const formatLongDate = (value) => isoler(dateFormat({ dateStyle: 'long' }).format(new Date(value)))
export const formatClock = (value) => dateFormat({ timeStyle: 'short' }).format(new Date(value))
export const formatDateTime = (value) =>
  value ? isoler(dateFormat({ ...DAY, hour: '2-digit', minute: '2-digit' }).format(new Date(value))) : ''
export const formatTime = (value) => {
  const time = value?.slice(0, 5) ?? ''
  return localeTag() === 'fr-FR' ? time.replace(':', 'h') : time
}

/** "2026-09" → "sept." */
export const formatMonthShort = (month) => dateFormat({ month: 'short' }).format(parseDay(`${month}-01`))
/** "2026-09" → "septembre 2026" */
export const formatMonthLong = (month) => dateFormat({ month: 'long', year: 'numeric' }).format(parseDay(`${month}-01`))

export function formatTimeRange(start, end) {
  if (!start) return ''
  return isoler(end ? `${formatTime(start)} – ${formatTime(end)}` : formatTime(start))
}

export function formatFileSize(bytes) {
  const value = Number(bytes ?? 0)
  if (value < 1024) return isoler(t('{taille} o', { taille: formatNumber(value) }))
  if (value < 1024 * 1024) {
    return isoler(t('{taille} Ko', { taille: numberFormat({ maximumFractionDigits: 1 }).format(value / 1024) }))
  }
  return isoler(t('{taille} Mo', { taille: numberFormat({ maximumFractionDigits: 2 }).format(value / (1024 * 1024)) }))
}
