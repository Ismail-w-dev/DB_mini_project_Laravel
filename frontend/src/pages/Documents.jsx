import { FileText, Printer, ThumbsDown, ThumbsUp } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import Alert from '../components/Alert.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDate } from '../lib/format.js'
import { t } from '../lib/i18n.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const TYPES = { affiche: 'Affiche', liste: 'Liste des participants', rapport: 'Rapport d’activité' }

function Avis({ document }) {
  if (document.type !== 'affiche') return '—'
  const { avis } = document
  if (!avis) return <span className="badge badge-neutral">{t('Sans avis')}</span>
  return (
    <>
      <span className={`badge badge-${avis.favorable ? 'success' : 'error'}`}>{avis.favorable ? t('Avis favorable') : t('Avis défavorable')}</span>
      {avis.commentaire && <p className="admin-cell-sub">{avis.commentaire}</p>}
    </>
  )
}

export default function Documents() {
  usePageTitle(t('Documents'))
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [type, setType] = useState('')
  const [aPreValider, setAPreValider] = useState(false)
  const [choisi, setChoisi] = useState(null)

  const charger = useCallback(() => api.get('/documents'), [])
  useEffect(() => {
    let ignore = false
    charger()
      .then((result) => !ignore && setData(result))
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [charger])

  const terminer = async (message) => {
    notify(message)
    setChoisi(null)
    setData(await charger())
  }

  const documents = (data?.documents ?? []).filter((d) => (!type || d.type === type) && (!aPreValider || (d.peut_donner_avis && !d.avis)))

  return (
    <div className="dash-page">
      <main className="account container">
        <div className="dash-top">
          <div>
            <h1>{t('Documents')}</h1>
            <p className="dash-scope">{t('Affiches, listes et rapports. Pour en créer un, ouvrez une activité validée puis « Documents ».')}</p>
          </div>
          <div className="cal-filters">
            {data?.membre_ade && (
              <label className="checkbox">
                <input type="checkbox" checked={aPreValider} onChange={(event) => setAPreValider(event.target.checked)} />
                <span>{t('À pré-valider')}</span>
              </label>
            )}
            <select className="admin-select" value={type} onChange={(event) => setType(event.target.value)} aria-label={t('Filtrer par type')}>
              <option value="">{t('Tous les documents')}</option>
              {Object.entries(TYPES).map(([id, label]) => <option key={id} value={id}>{t(label)}</option>)}
            </select>
          </div>
        </div>

        <div className="dash-section">
          <Alert>{error}</Alert>
          {!data && !error && <p className="chart-empty">{t('Chargement…')}</p>}
          {data && documents.length === 0 && <div className="panel empty-state"><FileText size={28} aria-hidden="true" /><p>{t('Aucun document pour cette sélection.')}</p></div>}
          {documents.length > 0 && (
            <section className="panel" aria-label={t('Documents')}>
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <thead><tr><th>{t('Document')}</th><th>{t('Activité')}</th><th>{t('Créé le')}</th><th>{t('Avis de l’ADE')}</th><th className="num">{t('Actions')}</th></tr></thead>
                  <tbody>
                    {documents.map((d) => (
                      <tr key={d.id}>
                        <td><p className="admin-cell-title">{t(TYPES[d.type] ?? d.type)}</p></td>
                        <td><p>{d.activite}</p><p className="admin-cell-sub">{d.organisateur} · {formatDate(d.date_activite)}</p></td>
                        <td>{formatDate(d.date_creation)}</td>
                        <td><Avis document={d} /></td>
                        <td className="num">
                          <div className="row-actions">
                            {d.peut_donner_avis && <button type="button" className="button button-primary button-sm" onClick={() => setChoisi(d)}>{t('Donner un avis')}</button>}
                            <a className="button button-outline button-sm" href={`/documents/activites/${d.id_activite}/${d.type}`} target="_blank" rel="noreferrer"><Printer size={15} aria-hidden="true" /> {t('Imprimer / PDF')}</a>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          )}
        </div>
      </main>
      {choisi && <AvisDialogue document={choisi} onClose={() => setChoisi(null)} onDone={terminer} />}
    </div>
  )
}

function AvisDialogue({ document, onClose, onDone }) {
  const [error, setError] = useState(null)
  const [commentaire, setCommentaire] = useState(document.avis?.commentaire ?? '')
  const [pending, setPending] = useState(false)

  const envoyer = async (favorable) => {
    setPending(true)
    setError(null)
    try {
      const { message } = await api.post(`/documents/${document.id}/avis`, { favorable, commentaire: commentaire.trim() || null })
      await onDone(message)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal title={t('Avis de l’ADE')} description={`${t(TYPES[document.type])} · ${document.activite} · ${document.organisateur}`} onClose={onClose}>
      <div className="modal-form">
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="avis-commentaire">{t('Commentaire (obligatoire pour un avis défavorable)')}</label>
          <textarea id="avis-commentaire" rows={3} maxLength={500} value={commentaire} onChange={(event) => setCommentaire(event.target.value)} />
        </div>
        <div className="avis-actions">
          <button type="button" className="button button-primary" disabled={pending} onClick={() => envoyer(true)}><ThumbsUp size={16} aria-hidden="true" /> {t('Favorable')}</button>
          <button type="button" className="button button-danger-outline" disabled={pending} onClick={() => envoyer(false)}><ThumbsDown size={16} aria-hidden="true" /> {t('Défavorable')}</button>
        </div>
      </div>
    </Modal>
  )
}
