import { useRef, useState } from 'react'
import { api } from '../../lib/api.js'
import { t, tn } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'

const COUNTS = [
  { key: 'nouveaux', one: '{count} nouvel étudiant', many: '{count} nouveaux étudiants', note: 'Ils devront activer leur compte.' },
  { key: 'comptes_gardes', one: '{count} compte gardé', many: '{count} comptes gardés', note: 'Même mot de passe, niveau mis à jour.' },
  { key: 'comptes_retrouves', one: '{count} compte retrouvé', many: '{count} comptes retrouvés', note: 'Ils étaient dans les archives.' },
  { key: 'comptes_archives', one: '{count} compte archivé', many: '{count} comptes archivés', note: 'Absents du fichier, ils ne pourront plus se connecter.' },
  { key: 'adhesions', one: '{count} adhésion remise à zéro', many: '{count} adhésions remises à zéro', note: 'Chaque club refait ses inscriptions.' },
  { key: 'bureaux', one: '{count} bureau clôturé', many: '{count} bureaux clôturés', note: 'Ils restent dans l’historique des clubs.' },
]

function Preview({ preview, newYear, pending, onConfirm, onCancel }) {
  const { resume, absents, annee } = preview
  const [checked, setChecked] = useState(false)
  const unexpected = resume.departs_inattendus
  return (
    <div className="import-preview">
      <h3>{newYear ? t('Voici ce qui changera pour {annee}', { annee }) : t('Voici ce qui sera ajouté')}</h3>
      <dl>
        {COUNTS.filter(({ key }) => resume[key] > 0).map(({ key, one, many, note }) => (
          <div key={key}><dt>{tn(resume[key], one, many)}</dt><dd>{t(note)}</dd></div>
        ))}
      </dl>
      {unexpected > 0 && (
        <Alert>
          {tn(
            unexpected,
            '{count} étudiant absent du fichier n’était pas en dernière année :',
            '{count} étudiants absents du fichier n’étaient pas en dernière année :',
          )}{' '}
          {absents.map((student) => `${student.nom} (${student.niveau ?? '?'})`).join(', ')}{unexpected > absents.length ? '…' : '.'}{' '}
          {t('Vérifiez que le fichier est complet.')}
        </Alert>
      )}
      {newYear && (
        <label className="checkbox">
          <input type="checkbox" checked={checked} onChange={(event) => setChecked(event.target.checked)} />
          <span>{t('J’ai vérifié ces nombres')}</span>
        </label>
      )}
      <div className="gc-filters">
        <button type="button" className="button button-primary" onClick={onConfirm} disabled={pending || (newYear && !checked)}>
          {pending ? t('Import en cours…') : newYear ? t('Commencer l’année {annee}', { annee }) : t('Compléter la liste')}
        </button>
        <button type="button" className="button button-quiet" onClick={onCancel} disabled={pending}>{t('Annuler')}</button>
      </div>
      <p className="field-hint">{t('Une sauvegarde est faite avant chaque import. Vous pouvez l’annuler depuis les Archives.')}</p>
    </div>
  )
}

export default function ImportPanel({ summary, onImported }) {
  const years = summary?.annees_suivantes ?? []
  const listYear = summary?.annee_liste
  const late = Boolean(listYear && years.includes(summary.annee_courante))
  const [chosenMode, setMode] = useState(null)
  const [chosenYear, setYear] = useState(null)
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState(null)
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)
  const fileRef = useRef(null)

  const mode = chosenMode ?? (late ? 'nouvelle_annee' : 'complement')
  const newYear = mode === 'nouvelle_annee'
  const year = chosenYear ?? years[0]

  const change = (setter) => (value) => {
    setter(value)
    setPreview(null)
    setResult(null)
    setError(null)
  }

  const send = async (extra) => {
    const form = new FormData()
    form.append('file', file)
    form.append('mode', mode)
    if (newYear) form.append('annee', year)
    for (const [key, value] of Object.entries(extra)) form.append(key, value)
    setPending(true)
    setError(null)
    try {
      return await api.post('/admin/roster/import', form)
    } catch (failure) {
      setError(failure.message)
      return null
    } finally {
      setPending(false)
    }
  }

  const showPreview = async (event) => {
    event.preventDefault()
    if (!file || pending) return
    setResult(null)
    setPreview(await send({ apercu: '1' }))
  }

  const confirm = async () => {
    const done = await send(newYear ? { departs: String(preview.resume.comptes_archives) } : {})
    setPreview(null)
    if (!done) return
    setResult(done)
    setFile(null)
    setMode(null)
    setYear(null)
    if (fileRef.current) fileRef.current.value = ''
    await onImported(done.message)
  }

  return (
    <div className="gc-import">
      <p>
        {t('Fichier Excel (.xlsx) ou CSV, avec les colonnes email, apogee, niveau, nom et prenom.')}{' '}
        <a href="/api/admin/roster/template" download>{t('Télécharger le modèle')}</a>
      </p>
      <form className="modal-form" onSubmit={showPreview} noValidate>
        <Alert>{error}</Alert>
        {result && (
          <Alert tone="success">
            {result.message}{' '}
            {result.retires.length > 0 && t('Retirés de leur bureau : {liste}.', {
              liste: result.retires.map((seat) => `${seat.nom} (${t(seat.fonction)}, ${seat.lieu})`).join(', '),
            })}
          </Alert>
        )}
        <fieldset className="import-mode">
          <legend>{t('Que contient ce fichier ?')}</legend>
          <label>
            <input type="radio" name="mode" checked={!newYear} onChange={() => change(setMode)('complement')} />
            <span>
              <strong>{t('Des étudiants à ajouter')}</strong>
              {t('Rien n’est effacé. Les clubs ne changent pas.')}
            </span>
          </label>
          <label>
            <input type="radio" name="mode" checked={newYear} disabled={years.length === 0} onChange={() => change(setMode)('nouvelle_annee')} />
            <span>
              <strong>{t('La liste complète d’une nouvelle année')}</strong>
              {t('Les comptes sont gardés, les clubs repartent à zéro et les absents vont aux archives.')}
            </span>
          </label>
        </fieldset>
        {newYear && years.length > 1 && (
          <div className="field import-year">
            <label htmlFor="import-year">{t('Année universitaire')}</label>
            <select id="import-year" value={year} onChange={(event) => change(setYear)(event.target.value)}>
              {years.map((value) => <option key={value}>{value}</option>)}
            </select>
          </div>
        )}
        {newYear && year > summary.annee_courante && (
          <Alert>{t('L’année {annee} n’est pas terminée. Les clubs et les bureaux seront vidés dès maintenant.', { annee: summary.annee_courante })}</Alert>
        )}
        <input
          ref={fileRef}
          type="file"
          accept=".csv,.xlsx"
          onChange={(event) => change(setFile)(event.target.files?.[0] ?? null)}
          disabled={pending}
          aria-label={t('Fichier CSV ou Excel de la scolarité')}
        />
        {!preview && (
          <div>
            <button type="submit" className="button button-primary" disabled={!file || pending}>
              {pending ? t('Lecture du fichier…') : t('Voir l’aperçu')}
            </button>
          </div>
        )}
      </form>
      {preview && <Preview preview={preview} newYear={newYear} pending={pending} onConfirm={confirm} onCancel={() => setPreview(null)} />}
    </div>
  )
}
