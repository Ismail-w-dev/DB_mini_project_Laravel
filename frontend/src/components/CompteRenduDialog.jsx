import { CheckCircle2, ClipboardCheck, Search, Send, UserPlus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { api } from '../lib/api.js'
import { formatDate, formatDateTime, formatMoney } from '../lib/format.js'
import { t, tn } from '../lib/i18n.js'
import Alert from './Alert.jsx'
import { TextField } from './Field.jsx'
import { useToast } from './useToast.js'

export default function CompteRenduDialog({ activite, onDone }) {
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const [summary, setSummary] = useState('')
  const [outcomes, setOutcomes] = useState('')
  const [issues, setIssues] = useState('')
  const [actualCost, setActualCost] = useState('')
  const [students, setStudents] = useState([])
  const [presentIds, setPresentIds] = useState(new Set())

  const [search, setSearch] = useState('')
  const [candidates, setCandidates] = useState([])
  const [searching, setSearching] = useState(false)

  useEffect(() => {
    let ignore = false
    api.get(`/activites/${activite.id_activite}/compte-rendu`)
      .then((res) => {
        if (ignore) return
        setData(res)
        if (res.report) {
          setSummary(res.report.summary ?? '')
          setOutcomes(res.report.outcomes ?? '')
          setIssues(res.report.issues ?? '')
          setActualCost(res.report.actual_cost != null ? String(res.report.actual_cost) : '')
          const merged = new Map()
          for (const s of res.registered_students ?? []) merged.set(s.id, s)
          for (const s of res.report.present_students ?? []) merged.set(s.id, s)
          const list = [...merged.values()].sort((a, b) => `${a.nom} ${a.prenom}`.localeCompare(`${b.nom} ${b.prenom}`))
          setStudents(list)
          setPresentIds(new Set((res.report.present_students ?? []).map((s) => s.id)))
        } else {
          setActualCost(res.activite?.cout_reel != null ? String(res.activite.cout_reel) : (res.activite?.budget != null ? String(res.activite.budget) : ''))
          const list = res.registered_students ?? []
          setStudents(list)
          setPresentIds(new Set(list.map((s) => s.id)))
        }
      })
      .catch((failure) => {
        if (!ignore) setError(failure.message)
      })
    return () => {
      ignore = true
    }
  }, [activite.id_activite])

  useEffect(() => {
    if (!data?.can_submit) return undefined
    const q = search.trim()
    if (q.length < 2) return undefined
    let ignore = false
    const timer = window.setTimeout(() => {
      if (ignore) return
      setSearching(true)
      api.get(`/activites/${activite.id_activite}/compte-rendu/candidats?q=${encodeURIComponent(q)}`)
        .then((res) => {
          if (!ignore) setCandidates(res.data)
        })
        .catch(() => {})
        .finally(() => {
          if (!ignore) setSearching(false)
        })
    }, 200)
    return () => {
      ignore = true
      window.clearTimeout(timer)
    }
  }, [activite.id_activite, data?.can_submit, search])

  if (!data) {
    return error ? <Alert>{error}</Alert> : <p className="chart-empty">{t('Chargement…')}</p>
  }

  const toggleStudent = (id) => {
    setPresentIds((prev) => {
      const next = new Set(prev)
      if (!next.delete(id)) next.add(id)
      return next
    })
  }

  const addCandidate = (student) => {
    setStudents((prev) => {
      if (prev.some((s) => s.id === student.id)) return prev
      return [...prev, student].sort((a, b) => `${a.nom} ${a.prenom}`.localeCompare(`${b.nom} ${b.prenom}`))
    })
    setPresentIds((prev) => new Set(prev).add(student.id))
    setSearch('')
    setCandidates([])
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (pending) return
    setPending(true)
    setError(null)
    try {
      const res = await api.post(`/activites/${activite.id_activite}/compte-rendu`, {
        summary,
        outcomes: outcomes.trim() || null,
        issues: issues.trim() || null,
        actual_cost: actualCost === '' ? null : Number(actualCost),
        present_student_ids: [...presentIds],
      })
      notify(res.message, 'success')
      onDone(res)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  if (!data.can_submit) {
    const report = data.report
    if (!report) {
      return (
        <div className="modal-form">
          <p className="chart-empty">
            {data.terminee
              ? t('Aucun compte rendu n’a encore été envoyé à l’administration pour cette activité.')
              : t('Le compte rendu s’envoie une fois l’activité terminée.')}
          </p>
        </div>
      )
    }

    return (
      <div className="modal-form cr-view">
        <div className="cr-meta">
          <span className="badge badge-success">
            <CheckCircle2 size={14} aria-hidden="true" />{' '}{t('Envoyé à l’administration')}
          </span>
          {report.submitted_at && <small>{formatDateTime(report.submitted_at)}</small>}
          {report.submitted_by && <small>{t('Par')} : {report.submitted_by}</small>}
          {report.actual_cost != null && <small>{t('Coût réel')} : {formatMoney(report.actual_cost)}</small>}
        </div>

        <section className="cr-block">
          <h3>{t('Déroulement et bilan')}</h3>
          <p dir="auto" className="cr-text">{report.summary}</p>
        </section>

        {report.outcomes && (
          <section className="cr-block">
            <h3>{t('Résultats et points forts')}</h3>
            <p dir="auto" className="cr-text">{report.outcomes}</p>
          </section>
        )}

        {report.issues && (
          <section className="cr-block">
            <h3>{t('Difficultés et recommandations')}</h3>
            <p dir="auto" className="cr-text">{report.issues}</p>
          </section>
        )}

        <section className="cr-block">
          <h3>{t('Liste des étudiants présents')} ({report.present_count})</h3>
          {report.present_students.length === 0 ? (
            <p className="chart-empty">{t('Aucun étudiant présent déclaré.')}</p>
          ) : (
            <ul className="club-rows participants">
              {report.present_students.map((s) => (
                <li key={s.id}>
                  <span>
                    <strong>{s.prenom} {s.nom}</strong>
                    <small>{[s.apogee, s.niveau].filter(Boolean).join(' · ')}</small>
                  </span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    )
  }

  return (
    <form className="act-form cr-form" onSubmit={handleSubmit}>
      <Alert>{error}</Alert>

      {data.report ? (
        <p className="cr-banner is-sent">
          <CheckCircle2 size={16} aria-hidden="true" />
          <span>
            {t('Déjà envoyé à l’administration le {date}. Vous pouvez le mettre à jour et le renvoyer.', {
              date: formatDateTime(data.report.submitted_at),
            })}
          </span>
        </p>
      ) : (
        <p className="cr-banner is-pending">
          <ClipboardCheck size={16} aria-hidden="true" />
          <span>
            {t('Activité terminée ({date}) : transmettez le compte rendu et la liste des présents à l’administration.', {
              date: formatDate(data.activite.date_activite),
            })}
          </span>
        </p>
      )}

      <label>
        {t('Déroulement et bilan de l’activité')}
        <textarea
          name="summary"
          rows={4}
          minLength={20}
          maxLength={5000}
          value={summary}
          onChange={(event) => setSummary(event.target.value)}
          placeholder={t('Résumez le déroulement, les moments clés et l’atteinte des objectifs…')}
          required
        />
      </label>

      <label>
        {t('Résultats et points forts')} <small>({t('facultatif')})</small>
        <textarea
          name="outcomes"
          rows={2}
          maxLength={2000}
          value={outcomes}
          onChange={(event) => setOutcomes(event.target.value)}
        />
      </label>

      <label>
        {t('Difficultés rencontrées et recommandations')} <small>({t('facultatif')})</small>
        <textarea
          name="issues"
          rows={2}
          maxLength={2000}
          value={issues}
          onChange={(event) => setIssues(event.target.value)}
        />
      </label>

      <TextField
        name="actual_cost"
        label={t('Coût réel (DH)')}
        optional
        type="number"
        min="0"
        step="0.01"
        value={actualCost}
        onChange={(event) => setActualCost(event.target.value)}
      />

      <fieldset className="cr-students">
        <legend>
          {t('Liste des étudiants présents')} — {tn(presentIds.size, '{count} présent', '{count} présents')}
        </legend>
        <p className="field-hint">
          {t('Cochez les étudiants effectivement présents ou ajoutez un étudiant non pré-inscrit.')}
        </p>

        <div className="cr-add-student">
          <label className="chat-search-box">
            <Search size={15} aria-hidden="true" />
            <input
              type="search"
              value={search}
              onChange={(event) => {
                const next = event.target.value
                setSearch(next)
                if (next.trim().length < 2) {
                  setCandidates([])
                  setSearching(false)
                }
              }}
              placeholder={t('Ajouter un étudiant présent (nom ou Apogée)…')}
            />
          </label>
          {searching && <small className="field-hint">{t('Recherche…')}</small>}
          {candidates.length > 0 && (
            <ul className="club-rows cr-candidates">
              {candidates.map((cand) => {
                const already = presentIds.has(cand.id)
                return (
                  <li key={cand.id}>
                    <span>
                      <strong>{cand.prenom} {cand.nom}</strong>
                      <small>{[cand.apogee, cand.niveau].filter(Boolean).join(' · ')}</small>
                    </span>
                    <button
                      type="button"
                      className="button button-outline button-sm"
                      disabled={already}
                      onClick={() => addCandidate(cand)}
                    >
                      <UserPlus size={14} aria-hidden="true" />{' '}{already ? t('Déjà présent') : t('Ajouter')}
                    </button>
                  </li>
                )
              })}
            </ul>
          )}
        </div>

        {students.length === 0 ? (
          <p className="chart-empty">{t('Aucun étudiant dans la liste pour le moment. Utilisez la recherche ci-dessus pour ajouter les présents.')}</p>
        ) : (
          <ul className="club-rows participants">
            {students.map((student) => (
              <li key={student.id}>
                <span>
                  <strong>{student.prenom} {student.nom}</strong>
                  <small>{[student.apogee, student.niveau].filter(Boolean).join(' · ')}</small>
                </span>
                <label className="checkbox">
                  <input
                    type="checkbox"
                    checked={presentIds.has(student.id)}
                    onChange={() => toggleStudent(student.id)}
                    aria-label={t('{nom} est présent', { nom: `${student.prenom} ${student.nom}` })}
                  />
                  <span>{t('Présent')}</span>
                </label>
              </li>
            ))}
          </ul>
        )}
      </fieldset>

      <button type="submit" className="button button-primary" disabled={pending}>
        <Send size={16} aria-hidden="true" />{' '}
        {data.report ? t('Mettre à jour et renvoyer à l’administration') : t('Envoyer le compte rendu à l’administration')}
      </button>
    </form>
  )
}
