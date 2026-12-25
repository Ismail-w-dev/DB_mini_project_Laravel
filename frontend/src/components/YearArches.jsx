import { formatMonthLong, formatMonthShort } from '../lib/format.js'
import { t, tn } from '../lib/i18n.js'

/*
 * The academic year as a row of arches, after the parallel lines of the school's UH emblem.
 * One arch per month and one line per activity, so the chart can be counted line by line.
 */

const HEIGHT = 262
const RADIUS = 44
const BASE = 88
const GROWTH = 148
const LABEL_ROOM = 34

// From the outer line to the inner one.
const ORDER = ['done', 'planned', 'waiting']

/** Two halves drawn from the ground up, so the dashes of both sides match. */
function archPath(radius, top) {
  const spring = top + RADIUS
  const half = (x, sweep) => `M${x} ${HEIGHT}V${spring}A${radius} ${radius} 0 0 ${sweep} 50 ${spring - radius}`
  return half(50 - radius, 1) + half(50 + radius, 0)
}

function Arch({ kinds, max }) {
  const pitch = Math.min(6.6, 40 / Math.max(max, 1))
  const topFor = (count) => HEIGHT - BASE - count * (GROWTH / Math.max(max, 6))
  const viewTop = topFor(max) - LABEL_ROOM
  const top = topFor(kinds.length)

  return (
    <svg viewBox={`0 ${viewTop} 100 ${HEIGHT - viewTop}`} aria-hidden="true">
      {kinds.length === 0 && <path className="arch-empty" strokeWidth="4" d={archPath(RADIUS, top)} />}
      {kinds.map((kind, i) => (
        <path key={i} className={`arch-${kind}`} strokeWidth={pitch * 0.62} d={archPath(RADIUS - i * pitch, top)} />
      ))}
      {kinds.length > 0 && <text x="50" y={top - 9}>{kinds.length}</text>}
    </svg>
  )
}

/**
 * months: ["2026-09", …]; activities: [{ date, kind: 'done' | 'planned' | 'waiting' }].
 * Choosing a month calls onSelect(month), choosing it again calls onSelect(null).
 */
export default function YearArches({ months, activities, selected, onSelect, today }) {
  const byMonth = months.map((month) => activities
    .filter((activity) => activity.date.startsWith(month))
    .map((activity) => activity.kind)
    .sort((a, b) => ORDER.indexOf(a) - ORDER.indexOf(b)))
  const max = Math.max(...byMonth.map((kinds) => kinds.length))

  return (
    <div className={selected ? 'arcade has-selection' : 'arcade'} role="group" aria-label={t('Activités par mois')}>
      {months.map((month, i) => {
        const count = byMonth[i].length
        const isNow = today.startsWith(month)
        return (
          <button
            key={month}
            type="button"
            className={isNow ? 'arcade-month is-now' : 'arcade-month'}
            disabled={count === 0}
            aria-pressed={selected === month}
            aria-label={`${formatMonthLong(month)}${isNow ? t(', mois en cours') : ''} : ${tn(count, '{count} activité', '{count} activités')}`}
            onClick={() => onSelect(selected === month ? null : month)}
          >
            <Arch kinds={byMonth[i]} max={max} />
            <span className="arcade-label">{formatMonthShort(month)}</span>
          </button>
        )
      })}
    </div>
  )
}

/** Shown while the year loads: twelve empty arches. */
export function YearArchesSkeleton() {
  return (
    <div className="arcade is-loading" aria-hidden="true">
      {Array.from({ length: 12 }, (_, i) => (
        <div key={i} className="arcade-month" style={{ '--i': i }}>
          <Arch kinds={[]} max={0} />
          <span className="arcade-label">&nbsp;</span>
        </div>
      ))}
    </div>
  )
}
