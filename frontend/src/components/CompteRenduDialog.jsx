import { CheckCircle2, ClipboardCheck, Download, FileSpreadsheet, FileText, Send, Upload } from 'lucide-react'
import { useEffect, useState } from 'react'
import { api } from '../lib/api.js'
import { formatDate, formatDateTime, formatFileSize, formatMoney } from '../lib/format.js'
import { t } from '../lib/i18n.js'
import Alert from './Alert.jsx'
import { TextField } from './Field.jsx'
import { useToast } from './useToast.js'

const DEFAULT_PDF_MAX = 2 * 1024 * 1024
const DEFAULT_EXCEL_MAX = 1024 * 1024
const EXCEL_EXTENSIONS = new Set(['xlsx', 'xls', 'csv'])

function fileExtension(file) {
  const parts = file.name.split('.')
  return parts.length > 1 ? parts.pop().toLowerCase() : ''
}

function ReportAttachments({ report }) {
  return (
    <ul className="cr-file-list">
      <li className="cr-file-card">
        <div className="cr-file-meta">
          <FileText size={20} aria-hidden="true" />
          <div>
            <strong>{t('Compte rendu (PDF)')}</strong>
            <small><bdi>{report.pdf_name}</bdi> · {formatFileSize(report.pdf_size)}</small>
          </div>
        </div>
        <a href={report.pdf_url} download className="button button-outline button-sm">
          <Download size={15} aria-hidden="true" />{' '}{t('Télécharger')}
        </a>
      </li>
      <li className="cr-file-card">
        <div className="cr-file-meta">
          <FileSpreadsheet size={20} aria-hidden="true" />
          <div>
            <strong>{t('Liste des présents (Excel)')}</strong>
            <small><bdi>{report.excel_name}</bdi> · {formatFileSize(report.excel_size)}</small>
          </div>
        </div>
        <a href={report.excel_url} download className="button button-outline button-sm">
          <Download size={15} aria-hidden="true" />{' '}{t('Télécharger')}
        </a>
      </li>
    </ul>
  )
}

export default function CompteRenduDialog({ activite, onDone }) {
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const [pdfFile, setPdfFile] = useState(null)
  const [excelFile, setExcelFile] = useState(null)
  const [notes, setNotes] = useState('')
  const [actualCost, setActualCost] = useState('')

  useEffect(() => {
    let ignore = false
    api.get(`/activites/${activite.id_activite}/compte-rendu`)
      .then((res) => {
        if (ignore) return
        setData(res)
        if (res.report) {
          setNotes(res.report.notes ?? '')
          setActualCost(res.report.actual_cost != null ? String(res.report.actual_cost) : '')
        } else {
          setActualCost(
            res.activite?.cout_reel != null
              ? String(res.activite.cout_reel)
              : (res.activite?.budget != null ? String(res.activite.budget) : ''),
          )
        }
      })
      .catch((failure) => {
        if (!ignore) setError(failure.message)
      })
    return () => {
      ignore = true
    }
  }, [activite.id_activite])

  if (!data) {
    return error ? <Alert>{error}</Alert> : <p className="chart-empty">{t('Chargement…')}</p>
  }

  const pdfMaxBytes = data.limits?.pdf_max_bytes ?? DEFAULT_PDF_MAX
  const excelMaxBytes = data.limits?.excel_max_bytes ?? DEFAULT_EXCEL_MAX
  const isUpdate = Boolean(data.report)

  const onSelectPdf = (event) => {
    const file = event.target.files?.[0] ?? null
    setError(null)
    if (!file) {
      setPdfFile(null)
      return
    }
    if (fileExtension(file) !== 'pdf') {
      setPdfFile(null)
      event.target.value = ''
      setError(t('Le compte rendu doit être un fichier PDF valide (2 Mo maximum).'))
      return
    }
    if (file.size === 0 || file.size > pdfMaxBytes) {
      setPdfFile(null)
      event.target.value = ''
      setError(t('Le fichier PDF du compte rendu ne doit pas dépasser 2 Mo.'))
      return
    }
    setPdfFile(file)
  }

  const onSelectExcel = (event) => {
    const file = event.target.files?.[0] ?? null
    setError(null)
    if (!file) {
      setExcelFile(null)
      return
    }
    if (!EXCEL_EXTENSIONS.has(fileExtension(file))) {
      setExcelFile(null)
      event.target.value = ''
      setError(t('La liste des présents doit être un fichier Excel valide (.xlsx, .xls ou .csv, 1 Mo maximum).'))
      return
    }
    if (file.size === 0 || file.size > excelMaxBytes) {
      setExcelFile(null)
      event.target.value = ''
      setError(t('Le fichier Excel de présence ne doit pas dépasser 1 Mo.'))
      return
    }
    setExcelFile(file)
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (pending) return

    if (!isUpdate && !pdfFile) {
      setError(t('Joignez le compte rendu au format PDF (2 Mo maximum).'))
      return
    }
    if (!isUpdate && !excelFile) {
      setError(t('Joignez la liste des présents au format Excel (.xlsx, .xls ou .csv, 1 Mo maximum).'))
      return
    }

    const formData = new FormData()
    if (pdfFile) formData.append('compte_rendu_pdf', pdfFile)
    if (excelFile) formData.append('presence_excel', excelFile)
    formData.append('notes', notes.trim())
    if (actualCost !== '') formData.append('actual_cost', actualCost)

    setPending(true)
    setError(null)
    try {
      const res = await api.post(`/activites/${activite.id_activite}/compte-rendu`, formData)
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
          <h3>{t('Fichiers transmis')}</h3>
          <ReportAttachments report={report} />
        </section>

        {report.notes && (
          <section className="cr-block">
            <h3>{t('Remarque complémentaire')}</h3>
            <p dir="auto" className="cr-text">{report.notes}</p>
          </section>
        )}
      </div>
    )
  }

  return (
    <form className="act-form cr-form" onSubmit={handleSubmit}>
      <Alert>{error}</Alert>

      {data.report ? (
        <>
          <p className="cr-banner is-sent">
            <CheckCircle2 size={16} aria-hidden="true" />
            <span>
              {t('Déjà envoyé à l’administration le {date}. Vous pouvez remplacer l’un ou l’autre fichier.', {
                date: formatDateTime(data.report.submitted_at),
              })}
            </span>
          </p>
          <ReportAttachments report={data.report} />
        </>
      ) : (
        <p className="cr-banner is-pending">
          <ClipboardCheck size={16} aria-hidden="true" />
          <span>
            {t('Activité terminée ({date}) : importez le compte rendu (PDF) et la liste des présents (Excel) pour l’administration.', {
              date: formatDate(data.activite.date_activite),
            })}
          </span>
        </p>
      )}

      <label className="cr-file-drop">
        <div className="cr-file-head">
          <span className="cr-file-title">
            <FileText size={17} aria-hidden="true" />{' '}
            {t('Compte rendu (PDF)')}
          </span>
          <span className="badge badge-neutral">{t('PDF · max 2 Mo')}</span>
        </div>
        <input
          type="file"
          name="compte_rendu_pdf"
          accept=".pdf,application/pdf"
          required={!isUpdate}
          onChange={onSelectPdf}
        />
        <small className="field-hint">
          {pdfFile
            ? `${pdfFile.name} · ${formatFileSize(pdfFile.size)}`
            : (isUpdate ? t('Laissez vide pour conserver le fichier actuel.') : t('Format PDF uniquement, taille maximale 2 Mo.'))}
        </small>
      </label>

      <label className="cr-file-drop">
        <div className="cr-file-head">
          <span className="cr-file-title">
            <FileSpreadsheet size={17} aria-hidden="true" />{' '}
            {t('Liste des présents (Excel)')}
          </span>
          <span className="badge badge-neutral">{t('Excel (.xlsx, .xls, .csv) · max 1 Mo')}</span>
        </div>
        <input
          type="file"
          name="presence_excel"
          accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
          required={!isUpdate}
          onChange={onSelectExcel}
        />
        <small className="field-hint">
          {excelFile
            ? `${excelFile.name} · ${formatFileSize(excelFile.size)}`
            : (isUpdate ? t('Laissez vide pour conserver le fichier actuel.') : t('Formats .xlsx, .xls ou .csv, taille maximale 1 Mo.'))}
        </small>
      </label>

      <label>
        {t('Remarque complémentaire')} <small>({t('facultatif')})</small>
        <textarea
          name="notes"
          rows={2}
          maxLength={1000}
          value={notes}
          onChange={(event) => setNotes(event.target.value)}
          placeholder={t('Précision éventuelle pour l’administration…')}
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

      <p className="field-hint">
        {t('Limite d’envoi : 2 envois par minute et 10 par heure.')}
      </p>

      <button type="submit" className="button button-primary" disabled={pending}>
        {isUpdate ? <Upload size={16} aria-hidden="true" /> : <Send size={16} aria-hidden="true" />}{' '}
        {isUpdate ? t('Mettre à jour et renvoyer à l’administration') : t('Envoyer le compte rendu à l’administration')}
      </button>
    </form>
  )
}
