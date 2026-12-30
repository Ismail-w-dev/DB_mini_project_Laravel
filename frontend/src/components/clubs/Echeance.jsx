import { dansJours } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'

export default function Echeance({ value, onChange }) {
  return (
    <div className="field">
      <label htmlFor="echeance">{t('Trombinoscope attendu avant le')}</label>
      <input id="echeance" type="date" value={value} min={dansJours(1)} max={dansJours(85)} onChange={(event) => onChange(event.target.value)} required />
    </div>
  )
}
