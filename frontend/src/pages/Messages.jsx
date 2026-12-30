import { CheckCheck, Inbox, Mail, MailCheck, Paperclip } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { AttachmentGallery, ImageLightbox } from '../components/MessageAttachments.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDateTime } from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t } from '../lib/i18n.js'

const CATEGORY_META = {
  information: { label: 'Information', tone: 'neutral' },
  officiel: { label: 'Officiel', tone: 'success' },
  important: { label: 'Important', tone: 'warn' },
  avertissement: { label: 'Avertissement', tone: 'error' },
}

export default function Messages() {
  usePageTitle(t('Messagerie'))
  const { setUser } = useAuth()
  const { notify } = useToast()
  const [items, setItems] = useState([])
  const [selectedId, setSelectedId] = useState(null)
  const [filter, setFilter] = useState('all')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [previewImage, setPreviewImage] = useState(null)

  useEffect(() => {
    let ignore = false
    api.get('/messages')
      .then((res) => {
        if (ignore) return
        setItems(res.data)
        setUser((prev) => (prev ? { ...prev, unread_messages_count: res.unread_count } : prev))
        setSelectedId((prev) => prev ?? res.data[0]?.id ?? null)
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
  }, [setUser])

  const openMessage = async (msg) => {
    setSelectedId(msg.id)
    if (msg.read_at) return
    try {
      const { read_at: readAt } = await api.post(`/messages/${msg.id}/read`)
      setItems((list) => list.map((item) => (item.id === msg.id ? { ...item, read_at: readAt } : item)))
      setUser((prev) =>
        prev ? { ...prev, unread_messages_count: Math.max(0, (prev.unread_messages_count ?? 1) - 1) } : prev,
      )
    } catch {
      // Non-blocking read receipt update.
    }
  }

  const markAllRead = async () => {
    try {
      const { message } = await api.post('/messages/read-all')
      const now = new Date().toISOString()
      setItems((list) => list.map((item) => ({ ...item, read_at: item.read_at ?? now })))
      setUser((prev) => (prev ? { ...prev, unread_messages_count: 0 } : prev))
      notify(message, 'success')
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const visible = filter === 'unread' ? items.filter((item) => !item.read_at) : items
  const selected = visible.find((item) => item.id === selectedId) ?? visible[0] ?? null
  const unreadCount = items.filter((item) => !item.read_at).length

  return (
      <div className="dash-page">
        <main className="account container">
          <div className="dash-top">
            <div>
              <h1>{t('Messagerie officielle')}</h1>
              <p className="dash-scope">
                <span className="scope-pill">{t('ENSET Mohammedia')}</span>
                <span>{t('Communications officielles de l’administration (synchronisées avec votre boîte e-mail).')}</span>
              </p>
            </div>
            <div className="inbox-toolbar">
              <div className="segmented-tabs" role="tablist" aria-label={t('Filtrer les messages')}>
                <button
                  type="button"
                  role="tab"
                  aria-selected={filter === 'all'}
                  className={filter === 'all' ? 'seg-tab is-active' : 'seg-tab'}
                  onClick={() => setFilter('all')}
                >
                  {t('Tous ({length})', { length: items.length })}
                </button>
                <button
                  type="button"
                  role="tab"
                  aria-selected={filter === 'unread'}
                  className={filter === 'unread' ? 'seg-tab is-active' : 'seg-tab'}
                  onClick={() => setFilter('unread')}
                >
                  {t('Non lus ({unreadCount})', { unreadCount })}
                </button>
              </div>
              {unreadCount > 0 && (
                <button type="button" className="button button-outline button-sm" onClick={markAllRead}>
                  <CheckCheck size={16} aria-hidden="true" />{' '}{t('Tout marquer lu')}
                </button>
              )}
            </div>
          </div>

          {error && <div className="dash-section"><Alert>{error}</Alert></div>}

          <div className="inbox-grid dash-section">
            <section className="panel inbox-list-panel" aria-label={t('Liste des messages')}>
              {loading ? (
                <p className="chart-empty">{t('Chargement de la messagerie…')}</p>
              ) : visible.length === 0 ? (
                <div className="empty-state">
                  <Inbox size={28} aria-hidden="true" />
                  <p>{filter === 'unread' ? t('Aucun message non lu.') : t('Aucun message reçu pour le moment.')}</p>
                </div>
              ) : (
                <ul className="inbox-list">
                  {visible.map((msg) => {
                    const cat = CATEGORY_META[msg.category] ?? CATEGORY_META.information
                    const isSelected = selected?.id === msg.id
                    return (
                      <li key={msg.id}>
                        <button
                          type="button"
                          className={`inbox-row${isSelected ? ' is-selected' : ''}${msg.read_at ? '' : ' is-unread'}`}
                          onClick={() => openMessage(msg)}
                        >
                          <div className="inbox-row-top">
                            <span className="inbox-sender">
                              {!msg.read_at && <span className="unread-dot" aria-label={t('Non lu')} />}
                              {msg.sender_name}
                            </span>
                            <span className={`badge badge-${cat.tone}`}>{t(cat.label)}</span>
                          </div>
                          <p className="inbox-subject">{msg.subject}</p>
                          <p className="inbox-date">
                            {formatDateTime(msg.created_at)}
                            {msg.attachments?.length > 0 && (
                              <span className="att-inline-badge" title={t('Pièces jointes')}>
                                {' '}<Paperclip size={12} aria-hidden="true" /> {msg.attachments.length}
                              </span>
                            )}
                          </p>
                        </button>
                      </li>
                    )
                  })}
                </ul>
              )}
            </section>

            <section className="panel inbox-reader" aria-label={t('Contenu du message')}>
              {selected ? (
                <>
                  <header className="reader-header">
                    <div className="reader-badges">
                      <span className={`badge badge-${(CATEGORY_META[selected.category] ?? CATEGORY_META.information).tone}`}>
                        {t((CATEGORY_META[selected.category] ?? CATEGORY_META.information).label)}
                      </span>
                      {selected.emailed_at && (
                        <span className="badge badge-neutral">
                          <MailCheck size={13} aria-hidden="true" />{' '}{t('Copie envoyée par e-mail')}
                        </span>
                      )}
                    </div>
                    <h2>{selected.subject}</h2>
                    <p className="reader-meta">
                      <span><strong>{t('De :')}</strong> {selected.sender_name}</span>
                      <span><strong>{t('Destinataire :')}</strong> {selected.audience_label}</span>
                      <span>{formatDateTime(selected.created_at)}</span>
                    </p>
                  </header>
                  <div className="reader-body">
                    {selected.body.split(/\n+/).map((paragraph, i) => (
                      <p key={i} dir="auto">{paragraph}</p>
                    ))}
                    <AttachmentGallery attachments={selected.attachments} onPreview={setPreviewImage} />
                  </div>
                </>
              ) : (
                <div className="empty-state">
                  <Mail size={28} aria-hidden="true" />
                  <p>{t('Sélectionnez un message pour le lire.')}</p>
                </div>
              )}
            </section>
          </div>
        </main>
        <ImageLightbox attachment={previewImage} onClose={() => setPreviewImage(null)} />
      </div>
  )
}
