import { Download } from 'lucide-react'
import { useState } from 'react'
import { formatNumber, formatPercent } from '../lib/format.js'
import { useElementWidth } from '../lib/useElementWidth.js'
import { t } from '../lib/i18n.js'

/*
 * Small SVG/HTML charts, no library. Each chart has a hover and focus tooltip, and its ChartCard
 * holds a data table, so no value is told by colour alone.
 */

export function ChartCard({ title, description, legend, table, className = '', children }) {
  return (
    <section className={`panel chart-card ${className}`} aria-label={title}>
      <header className="panel-header">
        <h2>{title}</h2>
        {description && <p>{description}</p>}
      </header>
      {legend && <Legend items={legend} />}
      {children}
      {table && <DataTable {...table} />}
    </section>
  )
}

export function Legend({ items }) {
  return (
    <ul className="legend">
      {items.map((item) => (
        <li key={item.label}>
          <span className="swatch" style={{ background: item.color }} aria-hidden="true" />
          {item.label}
          {item.value !== undefined && <strong>{item.value}</strong>}
        </li>
      ))}
    </ul>
  )
}

function exportCsv(caption, columns, rows) {
  const escape = (cell) => `"${String(cell ?? '').replace(/[\u2068\u2069]/g, '').replaceAll('"', '""')}"`
  const lines = [columns.map(escape).join(';'), ...rows.map((row) => row.map(escape).join(';'))]
  const blob = new Blob([`\uFEFF${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `${caption.toLowerCase().replace(/[^a-z0-9]+/gi, '-')}.csv`
  link.click()
  URL.revokeObjectURL(url)
}

export function DataTable({ label = t('Voir les données'), caption, columns, rows }) {
  return (
    <details className="data-table">
      <summary>
        <span>{label}</span>
        {rows.length > 0 && (
          <button
            type="button"
            className="csv-button"
            onClick={(event) => {
              event.preventDefault()
              exportCsv(caption, columns, rows)
            }}
          >
            <Download size={14} aria-hidden="true" />{' '}CSV
          </button>
        )}
      </summary>
      <div className="data-table-scroll">
        <table>
          <caption className="sr-only">{caption}</caption>
          <thead>
            <tr>{columns.map((column, i) => <th key={column} scope="col" className={i ? 'num' : undefined}>{column}</th>)}</tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row[0]}>
                {row.map((cell, i) => (i === 0
                  ? <th key={i} scope="row">{cell}</th>
                  : <td key={i} className="num">{cell}</td>))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </details>
  )
}

function Tooltip({ title, lines, style }) {
  return (
    <div className="chart-tooltip" style={style} role="presentation">
      <p className="chart-tooltip-title">{title}</p>
      {lines.map((line) => (
        <p key={line.label} className="chart-tooltip-line">
          {line.color && <span className="swatch" style={{ background: line.color }} aria-hidden="true" />}
          <span>{line.label}</span>
          <strong>{line.value}</strong>
        </p>
      ))}
    </div>
  )
}

/** Rounded steps for a count axis: 0, 1, 2… or 0, 5, 10… */
function countTicks(max) {
  if (max <= 0) return [0, 1]
  const rough = max / 4
  const step = [1, 2, 5, 10, 20, 25, 50, 100].find((candidate) => candidate >= rough) ?? Math.ceil(rough / 100) * 100
  const top = Math.ceil(max / step) * step
  return Array.from({ length: top / step + 1 }, (_, i) => i * step)
}

/** A rectangle whose top corners are rounded: the data end of a column. */
function roundedTop(x, y, width, height, radius) {
  const r = Math.min(radius, height, width / 2)
  return `M${x},${y + height}V${y + r}Q${x},${y} ${x + r},${y}H${x + width - r}Q${x + width},${y} ${x + width},${y + r}V${y + height}Z`
}

/**
 * Stacked columns on one baseline.
 * data: [{ key, label, title, values: { [seriesKey]: number } }]
 */
export function ColumnChart({ data, series, height = 232, formatValue = formatNumber, emptyText }) {
  const [ref, width] = useElementWidth()
  const [active, setActive] = useState(null)

  const totals = data.map((d) => series.reduce((sum, s) => sum + (d.values[s.key] ?? 0), 0))
  const ticks = countTicks(Math.max(...totals))
  const top = ticks.at(-1)

  const margin = { top: 12, right: 4, bottom: 28, left: 30 }
  const plotWidth = Math.max(width - margin.left - margin.right, 10)
  const plotHeight = height - margin.top - margin.bottom
  const band = plotWidth / data.length
  const barWidth = Math.min(24, band * 0.62)
  const y = (value) => margin.top + plotHeight - (value / top) * plotHeight
  const labelEvery = band < 30 ? 2 : 1

  // The wrapper is always rendered, so its width is measured even while the chart is empty.
  if (totals.every((total) => total === 0)) {
    return <div className="chart" ref={ref}><p className="chart-empty">{emptyText}</p></div>
  }

  return (
    <div className="chart" ref={ref} onMouseLeave={() => setActive(null)}>
      <svg width={width} height={height} role="img" aria-label={t('{count} colonnes, voir les données pour le détail', { count: data.length })}>
        {ticks.map((tick) => (
          <g key={tick}>
            <line className={tick === 0 ? 'axis-base' : 'grid'} x1={margin.left} x2={width - margin.right} y1={y(tick)} y2={y(tick)} />
            <text className="axis-label" x={margin.left - 8} y={y(tick)} dy="0.32em" textAnchor="end">{tick}</text>
          </g>
        ))}

        {data.map((d, i) => {
          const x = margin.left + i * band + (band - barWidth) / 2
          const visible = series.filter((s) => (d.values[s.key] ?? 0) > 0)
          let base = 0
          return (
            <g key={d.key} opacity={active === null || active === i ? 1 : 0.45}>
              {visible.map((s, k) => {
                const value = d.values[s.key]
                const isTop = k === visible.length - 1
                const yTop = y(base + value)
                // 2px of surface between stacked segments.
                const segmentHeight = Math.max(y(base) - yTop - (k > 0 ? 2 : 0), 1)
                base += value
                return isTop
                  ? <path key={s.key} d={roundedTop(x, yTop, barWidth, segmentHeight, 4)} fill={s.color} />
                  : <rect key={s.key} x={x} y={yTop} width={barWidth} height={segmentHeight} fill={s.color} />
              })}
              {i % labelEvery === 0 && (
                <text className="axis-label" x={x + barWidth / 2} y={height - 8} textAnchor="middle">{d.label}</text>
              )}
              <rect
                className="hit"
                x={margin.left + i * band}
                y={margin.top}
                width={band}
                height={plotHeight}
                tabIndex={0}
                aria-label={`${d.title} : ${series.map((s) => `${s.label} ${formatValue(d.values[s.key] ?? 0)}`).join(', ')}`}
                onMouseEnter={() => setActive(i)}
                onFocus={() => setActive(i)}
                onBlur={() => setActive(null)}
              />
            </g>
          )
        })}
      </svg>
      {active !== null && data[active] && (
        <Tooltip
          title={data[active].title}
          lines={series.map((s) => ({ label: s.label, color: s.color, value: formatValue(data[active].values[s.key] ?? 0) }))}
          style={{
            left: Math.min(Math.max(margin.left + (active + 0.5) * band, 90), width - 90),
            top: margin.top,
          }}
        />
      )}
    </div>
  )
}

/**
 * Horizontal bars, stacked when there are several series, with the total at the end of each bar.
 * rows: [{ key, label, values: { [seriesKey]: number } }]
 */
export function BarChart({ rows, series, formatValue = formatNumber, formatTotal = formatValue, emptyText }) {
  const [active, setActive] = useState(null)
  const totals = rows.map((row) => series.reduce((sum, s) => sum + (row.values[s.key] ?? 0), 0))
  const max = Math.max(...totals, 0)

  if (max === 0) return <p className="chart-empty">{emptyText}</p>

  return (
    <ul className="bar-chart" onMouseLeave={() => setActive(null)}>
      {rows.map((row, i) => {
        const visible = series.filter((s) => (row.values[s.key] ?? 0) > 0)
        return (
          <li
            key={row.key}
            className={active === null || active === i ? undefined : 'dimmed'}
            tabIndex={0}
            aria-label={`${row.label} : ${series.map((s) => `${s.label} ${formatValue(row.values[s.key] ?? 0)}`).join(', ')}`}
            onMouseEnter={() => setActive(i)}
            onFocus={() => setActive(i)}
            onBlur={() => setActive(null)}
          >
            <span className="bar-label">{row.label}</span>
            <span className="bar-track">
              <span
                className={totals[i] === 0 ? 'bar-fill is-zero' : 'bar-fill'}
                style={{ width: `${(totals[i] / max) * 100}%` }}
              >
                {visible.map((s) => (
                  <span key={s.key} className="bar-segment" style={{ flexGrow: row.values[s.key], background: s.color }} />
                ))}
              </span>
              <span className="bar-value">{formatTotal(totals[i])}</span>
            </span>
            {active === i && series.length > 1 && (
              <Tooltip
                title={row.label}
                lines={series.map((s) => ({ label: s.label, color: s.color, value: formatValue(row.values[s.key] ?? 0) }))}
                style={{ left: 'auto', right: 0, top: '100%', transform: 'none' }}
              />
            )}
          </li>
        )
      })}
    </ul>
  )
}

/**
 * One whole split into parts (tall segmented bar): every part prints its share when it fits,
 * and the legend below names the parts in the same order.
 * parts: [{ key, label, value, color }]
 */
export function SegmentedBar({ parts, emptyText }) {
  const [active, setActive] = useState(null)
  const shown = parts.filter((part) => part.value > 0)
  const total = shown.reduce((sum, part) => sum + part.value, 0)
  const activePart = active !== null ? shown.find((part) => part.key === active) : null

  if (total === 0) return <p className="chart-empty">{emptyText}</p>

  return (
    <div className="segmented" onMouseLeave={() => setActive(null)}>
      <div className="segmented-bar">
        {shown.map((part) => {
          const share = part.value / total
          return (
            <span
              key={part.key}
              className={`segment${!activePart || activePart.key === part.key ? '' : ' dimmed'}`}
              style={{ flexGrow: part.value, background: part.color }}
              tabIndex={0}
              aria-label={`${part.label} : ${formatNumber(part.value)} (${formatPercent(share)})`}
              onMouseEnter={() => setActive(part.key)}
              onFocus={() => setActive(part.key)}
              onBlur={() => setActive(null)}
            >
              {share >= 0.1 && (
                <span className="segment-share" style={{ color: part.textColor ?? 'var(--ink)' }}>
                  {formatPercent(share)}
                </span>
              )}
            </span>
          )
        })}
        {activePart && (
          <Tooltip
            title={activePart.label}
            lines={[
              { label: t('Activités'), value: formatNumber(activePart.value) },
              { label: t('Part'), value: formatPercent(activePart.value / total) },
            ]}
            style={{ left: '50%', top: 'calc(100% + 6px)' }}
          />
        )}
      </div>
      <Legend items={shown.map((part) => ({ label: part.label, color: part.color, value: formatNumber(part.value) }))} />
    </div>
  )
}
