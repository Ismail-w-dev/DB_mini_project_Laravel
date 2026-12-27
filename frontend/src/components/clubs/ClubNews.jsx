import { useState } from 'react'
import { api } from '../../lib/api.js'
import { formatDay, formatLongDate, formatTimeRange } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'
import Modal from '../Modal.jsx'

export function AnnouncementDialog({ club, onClose, onDone }) {
  const [titre, setTitre] = useState('')
  const [contenu, setContenu] = useState('')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    setPending(true)
    setError(null)
    try {
      const { message } = await api.post(`/clubs/${club.id}/annonces`, { titre: titre.trim(), contenu: contenu.trim() })
      await onDone(message)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal title={t('Nouvelle annonce')} description={t('Tous les membres de {nom} la verront dans leur tableau de bord.', { nom: club.nom })} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="news-title">{t('Titre')}</label>
          <input id="news-title" value={titre} onChange={(event) => setTitre(event.target.value)} maxLength={120} autoFocus />
        </div>
        <div className="field">
          <label htmlFor="news-body">{t('Message')}</label>
          <textarea id="news-body" rows="5" value={contenu} onChange={(event) => setContenu(event.target.value)} maxLength={1500} />
        </div>
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending || titre.trim().length < 3 || contenu.trim().length < 3}>{t('Publier l’annonce')}</button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}

export default function ClubNews({ inside, annonces, activites, canPublish, onPublish, onRemove }) {
  return (
    <div className="club-grid dash-section">
      <section className="panel" aria-label={t('Annonces du club')}>
        <header className="panel-header panel-header-row">
          <h2>{t('Annonces')}</h2>
          {canPublish && <button type="button" className="button button-outline button-sm" onClick={onPublish}>{t('Écrire une annonce')}</button>}
        </header>
        {!inside ? <p className="chart-empty">{t('Les annonces sont réservées aux membres du club.')}</p>
          : annonces.length === 0 ? <p className="chart-empty">{t('Aucune annonce cette année.')}</p> : (
            <ul className="club-news">
              {annonces.map((news) => (
                <li key={news.id}>
                  <h3 dir="auto">{news.titre}</h3>
                  <p dir="auto">{news.contenu}</p>
                  <small>{formatLongDate(news.created_at)}{news.prenom && `, ${news.prenom} ${news.nom}`}</small>
                  {canPublish && <button type="button" className="link-button" onClick={() => onRemove(news)}>{t('Supprimer')}</button>}
                </li>
              ))}
            </ul>
          )}
      </section>
      <section className="panel" aria-label={t('Prochaines activités')}>
        <header className="panel-header"><h2>{t('Prochaines activités')}</h2></header>
        {activites.length === 0 ? <p className="chart-empty">{t('Rien de prévu pour le moment')}</p> : (
          <ul className="club-rows">
            {activites.map((activity) => (
              <li key={activity.id}>
                <span>
                  <strong>{activity.nom}</strong>
                  <small>{[formatDay(activity.date), formatTimeRange(activity.heure_debut, activity.heure_fin), activity.lieu].filter(Boolean).join(', ')}</small>
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  )
}
