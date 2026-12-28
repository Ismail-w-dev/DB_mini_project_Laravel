import { CheckCircle2, Clock, Download, RefreshCw, XCircle } from 'lucide-react'
import { useState } from 'react'
import { api } from '../../lib/api.js'
import { formatDateTime } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'
import Avatar from '../Avatar.jsx'
import Modal from '../Modal.jsx'
import { useToast } from '../useToast.js'
import TrombinoscopeBuilder from './TrombinoscopeBuilder.jsx'

const STATUS_META = {
  en_attente: { label: 'En attente de validation', tone: 'badge-warn', icon: Clock },
  acceptee: { label: 'Acceptée', tone: 'badge-success', icon: CheckCircle2 },
  refusee: { label: 'Refusée', tone: 'badge-error', icon: XCircle },
}

export default function BureauChangePanel({ club, activeMandat, requests, abilities, onChanged }) {
  const { notify } = useToast()
  const [proposing, setProposing] = useState(false)
  const [decisionModal, setDecisionModal] = useState(null)

  const pendingReq = requests?.find((r) => r.statut === 'en_attente') ?? null
  const showPanel = abilities.propose_bureau_change || abilities.review_bureau_change || (requests && requests.length > 0)
  if (!showPanel) return null

  return (
    <>
      <section className="panel dash-section" aria-label={t('Renouvellement du bureau')}>
        <header className="panel-header panel-header-row">
          <div>
            <h2>{t('Trombinoscope & changement de bureau')}</h2>
            <p>
              {abilities.review_bureau_change
                ? t('Examinez les propositions de changement de bureau envoyées par le président du club.')
                : t('Le président peut proposer un nouveau trombinoscope de bureau pour validation par la marraine / le parrain.')}
            </p>
          </div>
          {abilities.propose_bureau_change && !pendingReq && (
            <button type="button" className="button button-primary button-sm" onClick={() => setProposing(true)}>
              <RefreshCw size={15} aria-hidden="true" />{' '}{t('Proposer un changement de bureau')}
            </button>
          )}
        </header>

        {(!requests || requests.length === 0) ? (
          <p className="chart-empty">{t('Aucune demande de changement de bureau en cours.')}</p>
        ) : (
          <ul className="club-requests-list">
            {requests.map((req) => {
              const meta = STATUS_META[req.statut] ?? STATUS_META.en_attente
              const StatusIcon = meta.icon
              return (
                <li key={req.id} className="club-request-item">
                  <div className="club-request-head">
                    <div>
                      <strong>{t('Proposition du {date}', { date: formatDateTime(req.created_at) })}</strong>
                      {req.requested_by && <p className="item-meta">{t('Par')} {req.requested_by}</p>}
                    </div>
                    <span className={`badge ${meta.tone}`}>
                      <StatusIcon size={14} aria-hidden="true" />{' '}{t(meta.label)}
                    </span>
                  </div>

                  {req.note && <p className="item-comment">{req.note}</p>}
                  {req.decision_motif && (
                    <p className="item-comment">
                      <strong>{t('Motif :')}</strong> {req.decision_motif}
                      {req.decided_by ? ` (${req.decided_by})` : ''}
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
                    <a href={req.trombinoscope_pdf_url} download className="button button-outline button-sm">
                      <Download size={14} aria-hidden="true" />{' '}{t('Trombinoscope PDF')}
                    </a>
                    {req.statut === 'en_attente' && abilities.review_bureau_change && (
                      <>
                        <button
                          type="button"
                          className="button button-primary button-sm"
                          onClick={() => setDecisionModal({ req, action: 'approve' })}
                        >
                          <CheckCircle2 size={14} aria-hidden="true" />{' '}{t('Accepter')}
                        </button>
                        <button
                          type="button"
                          className="button button-danger-outline button-sm"
                          onClick={() => setDecisionModal({ req, action: 'refuse' })}
                        >
                          <XCircle size={14} aria-hidden="true" />{' '}{t('Refuser')}
                        </button>
                      </>
                    )}
                  </div>
                </li>
              )
            })}
          </ul>
        )}
      </section>

      {proposing && (
        <ProposeBureauDialog
          club={club}
          currentMembers={activeMandat?.membres ?? []}
          onClose={() => setProposing(false)}
          onDone={async (message) => {
            setProposing(false)
            notify(message, 'success')
            await onChanged()
          }}
        />
      )}

      {decisionModal && (
        <BureauDecisionDialog
          club={club}
          request={decisionModal.req}
          action={decisionModal.action}
          onClose={() => setDecisionModal(null)}
          onDone={async (message) => {
            setDecisionModal(null)
            notify(message, 'success')
            await onChanged()
          }}
        />
      )}
    </>
  )
}

function ProposeBureauDialog({ club, currentMembers, onClose, onDone }) {
  const [members, setMembers] = useState(() => currentMembers.map((m) => ({
    user_id: m.id,
    prenom: m.prenom,
    nom: m.nom,
    niveau: m.niveau ?? null,
    apogee: null,
    fonction: m.fonction,
    photo: m.photo ?? null,
    uploadedPhoto: null,
  })))
  const [note, setNote] = useState('')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    if (pending) return
    if (members.length === 0) {
      setError(t('Ajoutez au moins le président dans le trombinoscope.'))
      return
    }
    if (members.some((m) => !m.uploadedPhoto && !m.photo)) {
      setError(t('Chaque membre du trombinoscope doit disposer d’une photo.'))
      return
    }

    setPending(true)
    setError(null)
    try {
      const res = await api.post(`/clubs/${club.id}/bureau-requests`, {
        note: note.trim() || null,
        trombinoscope: members.map((m) => ({
          user_id: m.user_id,
          fonction: m.fonction.trim(),
          photo: m.uploadedPhoto ?? undefined,
        })),
      })
      await onDone(res.message)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal
      title={t('Proposer un changement de bureau')}
      description={t('Renvoyez le nouveau trombinoscope à votre marraine / parrain. Une fois accepté, le bureau public du club sera mis à jour automatiquement.')}
      onClose={onClose}
    >
      <form className="modal-form club-request-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>

        <TrombinoscopeBuilder
          members={members}
          onChange={setMembers}
          candidatesEndpoint={`/clubs/${club.id}/bureau-requests/candidates`}
        />

        <div className="field">
          <label htmlFor="bureau-note">{t('Explication du changement')} <span className="optional">{t('(facultatif)')}</span></label>
          <textarea
            id="bureau-note"
            rows="3"
            maxLength={1000}
            value={note}
            onChange={(e) => setNote(e.target.value)}
            placeholder={t('Précisez les raisons du changement de bureau…')}
          />
        </div>

        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending || members.length === 0}>
            {pending ? t('Envoi…') : t('Envoyer le trombinoscope')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose} disabled={pending}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}

function BureauDecisionDialog({ club, request, action, onClose, onDone }) {
  const [motif, setMotif] = useState('')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)
  const approving = action === 'approve'

  const submit = async (event) => {
    event.preventDefault()
    if (motif.trim().length < 5) {
      setError(t('Indiquez un motif clair (au moins 5 caractères).'))
      return
    }
    setPending(true)
    setError(null)
    try {
      const res = await api.post(`/clubs/${club.id}/bureau-requests/${request.id}/${action}`, { motif: motif.trim() })
      await onDone(res.message)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal
      title={approving ? t('Accepter le changement de bureau') : t('Refuser le changement de bureau')}
      description={approving
        ? t('En acceptant, les nouveaux membres du bureau et leurs photos remplaceront immédiatement l’affichage public du club.')
        : t('Le président du club sera notifié de votre refus avec le motif indiqué.')}
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="bureau-decision-motif">{t('Motif de la décision')}</label>
          <textarea
            id="bureau-decision-motif"
            rows="3"
            maxLength={1000}
            value={motif}
            onChange={(e) => setMotif(e.target.value)}
            autoFocus
          />
        </div>
        <div className="modal-actions">
          <button
            type="submit"
            className={`button ${approving ? 'button-primary' : 'button-danger'} button-wide`}
            disabled={pending}
          >
            {pending ? t('Enregistrement…') : approving ? t('Confirmer et mettre à jour le bureau') : t('Confirmer le refus')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose} disabled={pending}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}
