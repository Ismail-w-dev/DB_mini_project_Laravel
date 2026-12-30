import { CheckCircle2, Clock, Download, Eye, FileText, Mail, Send, Upload, XCircle } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../../lib/api.js'
import { formatDateTime, formatFileSize } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import { preparerSignature } from '../../lib/photo.js'
import Alert from '../Alert.jsx'
import Avatar from '../Avatar.jsx'
import Modal from '../Modal.jsx'
import { useToast } from '../useToast.js'

const STATUS_META = {
  en_attente_parrain: { label: 'Attente parrain', tone: 'badge-neutral', icon: Clock },
  en_attente: { label: 'En attente', tone: 'badge-warn', icon: Clock },
  acceptee: { label: 'Acceptée', tone: 'badge-success', icon: CheckCircle2 },
  refusee_parrain: { label: 'Refusée (parrain)', tone: 'badge-error', icon: XCircle },
  refusee: { label: 'Refusée', tone: 'badge-error', icon: XCircle },
}

export default function ClubRequestsPanel({ onChanged, apiPrefix = '/admin/club-requests', listEndpoint }) {
  const endpoint = listEndpoint ?? apiPrefix
  const { notify } = useToast()
  const [items, setItems] = useState([])
  const [sponsors, setSponsors] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [selectedId, setSelectedId] = useState(null)
  const [sendModal, setSendModal] = useState(null)

  const load = useCallback(async () => {
    try {
      const res = await api.get(endpoint)
      setItems(res.data ?? [])
      setSponsors(res.sponsors ?? [])
      setError(null)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setLoading(false)
    }
  }, [endpoint])

  useEffect(() => {
    let ignore = false
    api.get(endpoint)
      .then((res) => {
        if (ignore) return
        setItems(res.data ?? [])
        setSponsors(res.sponsors ?? [])
        setError(null)
      })
      .catch((failure) => {
        if (!ignore) setError(failure.message)
      })
      .finally(() => {
        if (!ignore) setLoading(false)
      })
    return () => {
      ignore = true
    }
  }, [endpoint])

  const selected = items.find((item) => item.id === selectedId) ?? items[0] ?? null

  const handleUpdated = async (message, updatedItem) => {
    notify(message, 'success')
    setItems((prev) => prev.map((it) => (it.id === updatedItem.id ? updatedItem : it)))
    setSelectedId(updatedItem.id)
    await onChanged?.()
  }

  return (
    <section aria-labelledby="gc-club-requests">
      <div className="gc-head">
        <div>
          <h2 id="gc-club-requests">{t('Demandes de création de clubs')}</h2>
          <p>{t('Consultez simultanément la demande PDF et le trombinoscope, affectez une marraine / un parrain, puis envoyez l’attestation signée au président.')}</p>
        </div>
        <button type="button" className="button button-outline button-sm" onClick={load}>{t('Actualiser')}</button>
      </div>

      <Alert>{error}</Alert>

      {loading ? (
        <p className="gc-empty">{t('Chargement…')}</p>
      ) : items.length === 0 ? (
        <p className="gc-empty">{t('Aucune demande de création de club pour le moment.')}</p>
      ) : (
        <div className="club-req-admin-layout">
          <ul className="club-req-sidebar" aria-label={t('Liste des demandes')}>
            {items.map((item) => {
              const meta = STATUS_META[item.statut] ?? STATUS_META.en_attente
              const Icon = meta.icon
              const active = selected?.id === item.id
              return (
                <li key={item.id}>
                  <button
                    type="button"
                    className={active ? 'club-req-list-btn is-active' : 'club-req-list-btn'}
                    onClick={() => setSelectedId(item.id)}
                  >
                    <div className="club-req-list-top">
                      <strong>{item.nom}</strong>
                      <span className={`badge ${meta.tone}`}><Icon size={12} aria-hidden="true" /> {t(meta.label)}</span>
                    </div>
                    <small>
                      {item.applicant ? `${item.applicant.prenom} ${item.applicant.nom}` : '—'} · {t(item.categorie)}
                    </small>
                    <small>{formatDateTime(item.created_at)}</small>
                  </button>
                </li>
              )
            })}
          </ul>

          {selected && (
            <ClubRequestReview
              key={selected.id}
              item={selected}
              sponsors={sponsors}
              apiPrefix={apiPrefix}
              onUpdated={handleUpdated}
              onOpenSend={() => setSendModal(selected)}
            />
          )}
        </div>
      )}

      {sendModal && (
        <SendApprovalModal
          item={sendModal}
          apiPrefix={apiPrefix}
          onClose={() => setSendModal(null)}
          onSent={async (message, updatedItem) => {
            setSendModal(null)
            await handleUpdated(message, updatedItem)
          }}
        />
      )}
    </section>
  )
}

function ClubRequestReview({ item, sponsors, apiPrefix, onUpdated, onOpenSend }) {
  const [motif, setMotif] = useState('')
  const [sponsorId, setSponsorId] = useState(item.sponsor?.id ?? item.proposed_sponsor?.id ?? '')
  const [signature, setSignature] = useState(null)
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)
  const [showSignedPreview, setShowSignedPreview] = useState(false)
  const [apercu, setApercu] = useState(null)

  const meta = STATUS_META[item.statut] ?? STATUS_META.en_attente
  const StatusIcon = meta.icon

  const pickSignature = async (event) => {
    const [file] = event.target.files ?? []
    event.target.value = ''
    if (!file) return
    setError(null)
    try {
      setSignature(await preparerSignature(file))
    } catch (failure) {
      setError(failure.message)
    }
  }

  const approve = async (event) => {
    event.preventDefault()
    if (motif.trim().length < 5) {
      setError(t('Indiquez un motif administratif clair (au moins 5 caractères).'))
      return
    }
    if (!sponsorId) {
      setError(t('Vous devez obligatoirement affecter une marraine ou un parrain à ce club.'))
      return
    }
    setPending(true)
    setError(null)
    try {
      const res = await api.post(`${apiPrefix}/${item.id}/approve`, {
        motif: motif.trim(),
        sponsor_id: sponsorId,
        signature: signature ?? undefined,
      })
      await onUpdated(res.message, res.data)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  const refuse = async () => {
    if (motif.trim().length < 5) {
      setError(t('Indiquez le motif du refus (au moins 5 caractères).'))
      return
    }
    setPending(true)
    setError(null)
    try {
      const res = await api.post(`${apiPrefix}/${item.id}/refuse`, { motif: motif.trim() })
      await onUpdated(res.message, res.data)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <div className="club-req-detail">
      <div className="club-req-detail-head">
        <div>
          <h3>{item.nom}</h3>
          <p className="item-meta">
            <span>{t(item.categorie)}</span>
            {item.email_club && <span> · {item.email_club}</span>}
            {item.applicant && <span> · {t('Demandeur :')} {item.applicant.prenom} {item.applicant.nom} ({item.applicant.email})</span>}
          </p>
        </div>
        <span className={`badge ${meta.tone}`}><StatusIcon size={14} aria-hidden="true" /> {t(meta.label)}</span>
      </div>

      <p className="club-req-description" dir="auto">{item.description}</p>

      {/* Side-by-side Demande PDF + Trombinoscope at once */}
      <div className="club-req-pair">
        <section className="club-req-pane" aria-label={t('Demande officielle (PDF)')}>
          <div className="club-req-pane-head">
            <h4><FileText size={16} aria-hidden="true" /> {t('Demande officielle (PDF)')}</h4>
            <a href={item.demande_pdf.download_url} download className="button button-outline button-sm">
              <Download size={14} aria-hidden="true" /> {t('Télécharger')} ({formatFileSize(item.demande_pdf.size)})
            </a>
          </div>
          {apercu === item.id ? (
            <iframe
              title={`${t('Demande officielle (PDF)')} — ${item.nom}`}
              src={item.demande_pdf.view_url}
              className="pdf-preview-frame"
            />
          ) : (
            <button type="button" className="pdf-preview-open" onClick={() => setApercu(item.id)}>
              <FileText size={26} aria-hidden="true" />
              <span>{t('Afficher le PDF ici')}</span>
            </button>
          )}
        </section>

        <section className="club-req-pane" aria-label={t('Trombinoscope du bureau')}>
          <div className="club-req-pane-head">
            <h4>{t('Trombinoscope du bureau')} ({item.trombinoscope.length})</h4>
            <a href={item.trombinoscope_pdf_url} download className="button button-outline button-sm">
              <Download size={14} aria-hidden="true" /> {t('Trombinoscope PDF')}
            </a>
          </div>
          <ul className="trombi-review-grid">
            {item.trombinoscope.map((m) => (
              <li key={m.user_id} className="trombi-card">
                <Avatar personne={m} className="trombi-photo" />
                <strong>{m.prenom} {m.nom}</strong>
                <span className="trombi-role">{t(m.fonction)}</span>
                <small>{[m.niveau, m.apogee].filter(Boolean).join(' · ')}</small>
              </li>
            ))}
          </ul>
        </section>
      </div>

      {/* Waiting for proposed sponsor */}
      {item.statut === 'en_attente_parrain' && (
        <div className="club-req-decision-box">
          <p className="item-comment">
            {t('Cette demande attend encore l’accord de la marraine / du parrain proposé(e) ({name}) avant de pouvoir être décidée.', {
              name: item.proposed_sponsor ? `${item.proposed_sponsor.prenom} ${item.proposed_sponsor.nom}` : '—',
            })}
          </p>
        </div>
      )}

      {item.statut === 'refusee_parrain' && (
        <div className="club-req-decision-box">
          <p className="item-comment">
            <strong>{t('Parrainage refusé par {name} :', { name: item.proposed_sponsor ? `${item.proposed_sponsor.prenom} ${item.proposed_sponsor.nom}` : '—' })}</strong>{' '}
            {item.sponsor_decision_motif}
          </p>
        </div>
      )}

      {/* Decision form when pending */}
      {item.statut === 'en_attente' && (
        <form className="club-req-decision-box" onSubmit={approve} noValidate>
          <h4>{t('Décision de la Vie étudiante')}</h4>
          {item.sponsor && item.sponsor_accepted_at && (
            <p className="item-meta">
              {t('Parrainage accepté par {name} le {date}.', {
                name: `${item.sponsor.prenom} ${item.sponsor.nom}`,
                date: formatDateTime(item.sponsor_accepted_at),
              })}
            </p>
          )}
          <Alert>{error}</Alert>

          <div className="form-grid">
            <div className="field">
              <label htmlFor="req-sponsor">{t('Marraine / Parrain à affecter')} *</label>
              <select id="req-sponsor" value={sponsorId} onChange={(e) => setSponsorId(e.target.value)} disabled={pending}>
                <option value="">{t('Choisir une marraine / un parrain…')}</option>
                {sponsors.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.prenom} {s.nom}{s.departement ? ` (${s.departement})` : ''}
                  </option>
                ))}
              </select>
            </div>

            <div className="field">
              <label htmlFor="req-signature">{t('Cachet / signature (image)')} <span className="optional">{t('(facultatif)')}</span></label>
              <div className="row-actions" style={{ justifyContent: 'flex-start' }}>
                <input id="req-signature" type="file" accept="image/*" hidden onChange={pickSignature} disabled={pending} />
                <label htmlFor="req-signature" className="button button-outline button-sm">
                  <Upload size={14} aria-hidden="true" />{' '}
                  {signature ? t('Changer la signature') : t('Importer une signature')}
                </label>
                {signature && (
                  <button type="button" className="button button-quiet button-sm" onClick={() => setSignature(null)}>
                    {t('Retirer')}
                  </button>
                )}
              </div>
              {signature && <img src={signature} alt="" className="sig-preview-thumb" />}
            </div>
          </div>

          <div className="field">
            <label htmlFor="req-motif">{t('Motif de la décision')} *</label>
            <textarea
              id="req-motif"
              rows="3"
              maxLength={1000}
              value={motif}
              onChange={(e) => setMotif(e.target.value)}
              placeholder={t('Indiquez la décision officielle ou les raisons du refus…')}
              disabled={pending}
            />
          </div>

          <div className="row-actions" style={{ justifyContent: 'flex-start' }}>
            <button type="submit" className="button button-primary" disabled={pending}>
              <CheckCircle2 size={16} aria-hidden="true" />{' '}
              {pending ? t('Validation en cours…') : t('Accepter, affecter le parrain et générer le document signé')}
            </button>
            <button type="button" className="button button-danger-outline" disabled={pending} onClick={refuse}>
              <XCircle size={16} aria-hidden="true" />{' '}{t('Refuser avec motif')}
            </button>
          </div>
        </form>
      )}

      {/* Approved state: inline signed PDF + download + one-click Send */}
      {item.statut === 'acceptee' && item.approval_pdf && (
        <div className="club-req-signed-box">
          <div className="club-req-pane-head">
            <div>
              <h4>{t('Document officiel signé')} — {item.approval_reference}</h4>
              <p className="item-meta">
                {item.sponsor && <span>{t('Marraine / Parrain :')} {item.sponsor.prenom} {item.sponsor.nom} · </span>}
                {item.decided_at && <span>{t('Approuvé le')} {formatDateTime(item.decided_at)}</span>}
                {item.approval_sent_at && <span> · <strong>{t('Envoyé au président le {date}', { date: formatDateTime(item.approval_sent_at) })}</strong></span>}
              </p>
            </div>
            <div className="row-actions">
              {item.created_club_id && (
                <Link to={`/clubs/${item.created_club_id}`} className="button button-outline button-sm">
                  {t('Ouvrir le club')}
                </Link>
              )}
              <button type="button" className="button button-outline button-sm" onClick={() => setShowSignedPreview((v) => !v)}>
                <Eye size={14} aria-hidden="true" />{' '}
                {showSignedPreview ? t('Masquer l’aperçu') : t('Voir dans l’application')}
              </button>
              <a href={item.approval_pdf.download_url} download className="button button-outline button-sm">
                <Download size={14} aria-hidden="true" />{' '}{t('Télécharger le PDF signé')}
              </a>
              <button type="button" className="button button-primary button-sm" onClick={onOpenSend}>
                <Mail size={14} aria-hidden="true" />{' '}
                {item.approval_sent_at ? t('Renvoyer au président') : t('Envoyer au président')}
              </button>
            </div>
          </div>

          {item.decision_motif && (
            <p className="item-comment"><strong>{t('Motif :')}</strong> {item.decision_motif}</p>
          )}

          {showSignedPreview && (
            <iframe
              title={`${t('Document officiel signé')} — ${item.nom}`}
              src={item.approval_pdf.view_url}
              className="pdf-preview-frame"
            />
          )}
        </div>
      )}

      {item.statut === 'refusee' && (
        <div className="club-req-decision-box">
          <p className="item-comment">
            <strong>{t('Motif du refus :')}</strong> {item.decision_motif}
            {item.decided_by ? ` (${item.decided_by})` : ''}
          </p>
        </div>
      )}
    </div>
  )
}

function SendApprovalModal({ item, apiPrefix, onClose, onSent }) {
  const [subject, setSubject] = useState(item.default_email?.subject ?? '')
  const [body, setBody] = useState(item.default_email?.body ?? '')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    if (pending) return
    setPending(true)
    setError(null)
    try {
      const res = await api.post(`${apiPrefix}/${item.id}/send-approval`, {
        subject: subject.trim(),
        body: body.trim(),
      })
      await onSent(res.message, res.data)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal
      title={t('Envoyer l’attestation signée au président')}
      description={t('L’e-mail est pré-rempli et le document officiel signé (PDF) est joint automatiquement. Un exemplaire est aussi déposé dans sa messagerie interne.')}
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>
        <p className="item-meta">
          <strong>{t('Destinataire :')}</strong> {item.applicant?.prenom} {item.applicant?.nom} ({item.applicant?.email})
        </p>
        <p className="club-pdf-chip">
          <FileText size={15} aria-hidden="true" />{' '}
          {t('Pièce jointe automatique : attestation signée')} ({item.approval_reference}, {formatFileSize(item.approval_pdf?.size ?? 0)})
        </p>
        <div className="field">
          <label htmlFor="send-approval-subject">{t('Objet')}</label>
          <input id="send-approval-subject" type="text" maxLength={180} value={subject} onChange={(e) => setSubject(e.target.value)} />
        </div>
        <div className="field">
          <label htmlFor="send-approval-body">{t('Message')}</label>
          <textarea id="send-approval-body" rows="7" maxLength={5000} value={body} onChange={(e) => setBody(e.target.value)} />
        </div>
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending}>
            <Send size={15} aria-hidden="true" />{' '}
            {pending ? t('Envoi en cours…') : t('Envoyer au président')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose} disabled={pending}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}
