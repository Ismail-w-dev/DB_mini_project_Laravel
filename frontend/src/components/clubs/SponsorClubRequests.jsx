import { CheckCircle2, Clock, Download, Eye, FileText, XCircle } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { api } from '../../lib/api.js'
import { formatDateTime } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'
import Avatar from '../Avatar.jsx'
import Modal from '../Modal.jsx'
import { useToast } from '../useToast.js'

const STATUS_META = {
  en_attente_parrain: { label: 'En attente de votre accord', tone: 'badge-warn', icon: Clock },
  en_attente: { label: 'Accord transmis à la Vie étudiante', tone: 'badge-warn', icon: Clock },
  acceptee: { label: 'Club créé', tone: 'badge-success', icon: CheckCircle2 },
  refusee_parrain: { label: 'Parrainage refusé', tone: 'badge-error', icon: XCircle },
  refusee: { label: 'Refusée par la Vie étudiante', tone: 'badge-error', icon: XCircle },
}

export default function SponsorClubRequests({ requests, onChanged }) {
  const { notify } = useToast()
  const [motifs, setMotifs] = useState({})
  const [busyId, setBusyId] = useState(null)
  const [error, setError] = useState(null)
  const [previewDoc, setPreviewDoc] = useState(null)

  if (!requests || requests.length === 0) return null

  const accept = async (req) => {
    if (busyId) return
    setBusyId(req.id)
    setError(null)
    try {
      const res = await api.post(`/club-requests/${req.id}/sponsor-accept`, {})
      notify(res.message, 'success')
      await onChanged()
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusyId(null)
    }
  }

  const refuse = async (req) => {
    if (busyId) return
    const motif = (motifs[req.id] ?? '').trim()
    if (motif.length < 5) {
      setError(t('Indiquez le motif de votre refus (au moins 5 caractères).'))
      return
    }
    setBusyId(req.id)
    setError(null)
    try {
      const res = await api.post(`/club-requests/${req.id}/sponsor-refuse`, { motif })
      notify(res.message, 'success')
      await onChanged()
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusyId(null)
    }
  }

  return (
    <section className="panel dash-section" aria-label={t('Demandes de parrainage de clubs')}>
      <header className="panel-header">
        <h2>{t('Demandes de parrainage de clubs')}</h2>
        <p>{t('Des étudiants de 2e année vous proposent comme marraine ou parrain pour créer un nouveau club. Votre accord transmet la demande à la Vie étudiante.')}</p>
      </header>

      <Alert>{error}</Alert>

      <ul className="club-requests-list">
        {requests.map((req) => {
          const meta = STATUS_META[req.statut] ?? STATUS_META.en_attente_parrain
          const StatusIcon = meta.icon
          const isPending = req.statut === 'en_attente_parrain'
          const busy = busyId === req.id

          return (
            <li key={req.id} className="club-request-item">
              <div className="club-request-head">
                <div>
                  <strong>{req.nom}</strong>
                  <p className="item-meta">
                    <span>{t(req.categorie)}</span>
                    {req.applicant && <span> · {req.applicant.prenom} {req.applicant.nom}</span>}
                    <span> · {formatDateTime(req.created_at)}</span>
                  </p>
                </div>
                <span className={`badge ${meta.tone}`}>
                  <StatusIcon size={14} aria-hidden="true" />{' '}{t(meta.label)}
                </span>
              </div>

              <p className="club-req-description" dir="auto">{req.description}</p>

              <ul className="trombi-mini-grid">
                {req.trombinoscope.map((m) => (
                  <li key={m.user_id} className="trombi-mini-card">
                    <Avatar personne={m} className="trombi-mini-avatar" />
                    <div>
                      <strong>{m.prenom} {m.nom}</strong>
                      <small>{t(m.fonction)}{m.niveau ? ` · ${m.niveau}` : ''}</small>
                    </div>
                  </li>
                ))}
              </ul>

              <div className="row-actions club-request-actions">
                <button
                  type="button"
                  className="button button-outline button-sm"
                  onClick={() => setPreviewDoc({ title: `${t('Demande officielle (PDF)')} — ${req.nom}`, url: req.demande_pdf.view_url, downloadUrl: req.demande_pdf.download_url })}
                >
                  <Eye size={14} aria-hidden="true" />{' '}{t('Consulter la demande PDF')}
                </button>
                <a href={req.demande_pdf.download_url} download className="button button-quiet button-sm">
                  <FileText size={14} aria-hidden="true" />{' '}{t('Demande PDF')}
                </a>
                <a href={req.trombinoscope_pdf_url} download className="button button-quiet button-sm">
                  <Download size={14} aria-hidden="true" />{' '}{t('Trombinoscope PDF')}
                </a>
                {req.created_club_id && (
                  <Link to={`/clubs/${req.created_club_id}`} className="button button-primary button-sm">
                    {t('Ouvrir le club')}
                  </Link>
                )}
              </div>

              {isPending && (
                <div className="club-req-decision-box" style={{ marginTop: '0.75rem' }}>
                  <div className="field">
                    <label htmlFor={`sponsor-motif-${req.id}`}>
                      {t('Motif en cas de refus')} <span className="optional">{t('(requis uniquement pour refuser)')}</span>
                    </label>
                    <textarea
                      id={`sponsor-motif-${req.id}`}
                      rows="2"
                      maxLength={1000}
                      value={motifs[req.id] ?? ''}
                      onChange={(e) => setMotifs((prev) => ({ ...prev, [req.id]: e.target.value }))}
                      placeholder={t('Indiquez la raison si vous ne pouvez pas parrainer ce club…')}
                      disabled={busy}
                    />
                  </div>
                  <div className="row-actions" style={{ justifyContent: 'flex-start' }}>
                    <button type="button" className="button button-primary button-sm" disabled={busy} onClick={() => accept(req)}>
                      <CheckCircle2 size={15} aria-hidden="true" />{' '}
                      {busy ? t('Enregistrement…') : t('Accepter le parrainage')}
                    </button>
                    <button type="button" className="button button-danger-outline button-sm" disabled={busy} onClick={() => refuse(req)}>
                      <XCircle size={15} aria-hidden="true" />{' '}{t('Refuser le parrainage')}
                    </button>
                  </div>
                </div>
              )}

              {req.sponsor_decision_motif && req.statut === 'refusee_parrain' && (
                <p className="item-comment">
                  <strong>{t('Votre motif de refus :')}</strong> {req.sponsor_decision_motif}
                </p>
              )}
            </li>
          )
        })}
      </ul>

      {previewDoc && (
        <Modal title={previewDoc.title} onClose={() => setPreviewDoc(null)}>
          <div className="pdf-preview-modal">
            <iframe title={previewDoc.title} src={previewDoc.url} className="pdf-preview-frame" />
            <div className="modal-actions">
              <a href={previewDoc.downloadUrl} download className="button button-primary">
                <Download size={15} aria-hidden="true" />{' '}{t('Télécharger le PDF')}
              </a>
              <button type="button" className="button button-quiet" onClick={() => setPreviewDoc(null)}>{t('Fermer')}</button>
            </div>
          </div>
        </Modal>
      )}
    </section>
  )
}
