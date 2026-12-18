const number = new Intl.NumberFormat('fr-FR')
const oneDecimal = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 })
const percent = new Intl.NumberFormat('fr-FR', { style: 'percent', maximumFractionDigits: 0 })
const dayMonth = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' })
const weekday = new Intl.DateTimeFormat('fr-FR', { weekday: 'long' })
const longDay = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long' })
const fullDate = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' })
const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
const monthLong = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' })

export const formatNumber = (value) => number.format(value ?? 0)
export const formatHours = (value) => `${oneDecimal.format(value ?? 0)} h`
export const formatPercent = (value) => percent.format(value)
export const formatMoney = (value) => `${number.format(Math.round(value ?? 0))} DH`

/** "2026-12-14" is a calendar date: read it in local time, not as UTC midnight. */
export function parseDay(value) {
  const [year, month, day] = value.slice(0, 10).split('-').map(Number)
  return new Date(year, month - 1, day)
}

export const formatDay = (value) => dayMonth.format(parseDay(value))
/** "lundi" */
export const formatWeekday = (value) => weekday.format(parseDay(value))
/** "4 janvier" */
export const formatLongDay = (value) => longDay.format(parseDay(value))
export const formatDate = (value) => {
  if (!value) return ''
  return fullDate.format(value.length > 10 ? new Date(value) : parseDay(value))
}
export const formatTime = (value) => value?.slice(0, 5).replace(':', 'h') ?? ''

/** "2026-09" → "sept." */
export const formatMonthShort = (month) => monthShort.format(parseDay(`${month}-01`))
/** "2026-09" → "septembre 2026" */
export const formatMonthLong = (month) => monthLong.format(parseDay(`${month}-01`))

export function formatTimeRange(start, end) {
  if (!start) return ''
  return end ? `${formatTime(start)} – ${formatTime(end)}` : formatTime(start)
}
