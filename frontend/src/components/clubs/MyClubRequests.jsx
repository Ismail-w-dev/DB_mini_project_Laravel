import { CheckCircle2, Clock, Download, Eye, FileText, XCircle } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { formatDateTime } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import Avatar from '../Avatar.jsx'
import Modal from '../Modal.jsx'

const STATUS_META = {
  en_attente: { label: 'En attente de décision', tone: 'badge-warn', icon: Clock },
  acceptee: { label: 'Acceptée', tone: 'badge-success', icon: CheckCircle2 },
  refusee: { label: 'Refusée', tone: 'badge-error', icon: XCircle },
}

export default function MyClubRequests({ requests }) {
  const [previewDoc, setPreviewDoc] = useState(null)

  if (!requests || requests.length === 0) return null

  return (
    <section className="panel dash-section" aria-label={t('Mes demandes de création de club')}>
      <header className="panel-header">
        <h2>{t('Mes demandes de création de club')}</h2>
        <p>{t('Suivi des dossiers transmis à l’administration et téléchargement de l’attestation signée.')}</p>
      </header>

      <ul className="club-requests-list">
        {requests.map((req) => {
          const meta = STATUS_META[req.statut] ?? STATUS_META.en_attente
          const StatusIcon = meta.icon
          return (
            <li key={req.id} className="club-request-item">
              <div className="club-request-head">
                <div>
                  <strong>{req.nom}</strong>
                  <p className="item-meta">
                    <span>{t(req.categorie)}</span>
                    <span> · {formatDateTime(req.created_at)}</span>
                    {req.approval_reference && <span> · {req.approval_reference}</span>}
                  </p>
                </div>
                <span className={`badge ${meta.tone}`}>
                  <StatusIcon size={14} aria-hidden="true" />{' '}{t(meta.label)}
                </span>
              </div>

              {req.decision_motif && (
                <p className="item-comment">
                  <strong>{t('Motif de l’administration :')}</strong> {req.decision_motif}
                </p>
              )}

              {req.sponsor && (
                <p className="item-meta">
                  <strong>{t('Marraine / Parrain affecté(e) :')}</strong> {req.sponsor.prenom} {req.sponsor.nom}
                </p>
              )}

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
                {req.created_club_id && (
                  <Link to={`/clubs/${req.created_club_id}`} className="button button-primary button-sm">
                    {t('Ouvrir le club')}
                  </Link>
                )}
                {req.approval_pdf && (
                  <>
                    <button
                      type="button"
                      className="button button-outline button-sm"
                      onClick={() => setPreviewDoc({ title: `${t('Attestation signée')} — ${req.nom}`, url: req.approval_pdf.view_url, downloadUrl: req.approval_pdf.download_url })}
                    >
                      <Eye size={14} aria-hidden="true" />{' '}{t('Voir l’attestation signée')}
                    </button>
                    <a href={req.approval_pdf.download_url} download className="button button-outline button-sm">
                      <Download size={14} aria-hidden="true" />{' '}{t('Télécharger l’attestation')}
                    </a>
                  </>
                )}
                <a href={req.demande_pdf.download_url} download className="button button-quiet button-sm">
                  <FileText size={14} aria-hidden="true" />{' '}{t('Demande PDF')}
                </a>
                <a href={req.trombinoscope_pdf_url} download className="button button-quiet button-sm">
                  <Download size={14} aria-hidden="true" />{' '}{t('Trombinoscope PDF')}
                </a>
              </div>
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
