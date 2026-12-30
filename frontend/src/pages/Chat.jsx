import { MessageSquare, Paperclip, Plus, RefreshCw, Search, Send, Shield } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import Avatar from '../components/Avatar.jsx'
import {
  AttachmentDraftStrip,
  AttachmentGallery,
  ImageLightbox,
} from '../components/MessageAttachments.jsx'
import {
  ACCEPT_ATTACHMENTS,
  MAX_ATTACHMENTS,
  mergeAttachmentEntries,
  revokeAttachmentEntries,
} from '../lib/attachments.js'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDateTime } from '../lib/format.js'
import { t } from '../lib/i18n.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const POLL_INTERVAL_MS = 20000

function ContactAvatar({ contact, sizeClass = 'chat-avatar' }) {
  if (contact?.type === 'administration' || contact?.role === 'administration') {
    return (
      <span className={`${sizeClass} chat-avatar-admin`} aria-hidden="true">
        <Shield size={18} />
      </span>
    )
  }
  const personne = contact?.prenom
    ? contact
    : { prenom: contact?.name?.split(' ')[0] ?? '', nom: contact?.name?.split(' ').slice(1).join(' ') ?? '', photo: contact?.photo ?? null }
  return <Avatar personne={personne} className={sizeClass} />
}

export default function Chat() {
  usePageTitle(t('Discussions'))
  const { user, setUser } = useAuth()
  const { notify } = useToast()

  const [conversations, setConversations] = useState([])
  const [selectedId, setSelectedId] = useState(null)
  const [thread, setThread] = useState(null)
  const [messages, setMessages] = useState([])
  const [canReply, setCanReply] = useState(true)
  const [loadingList, setLoadingList] = useState(true)
  const [loadingThread, setLoadingThread] = useState(false)
  const [error, setError] = useState(null)
  const [draft, setDraft] = useState('')
  const [attachments, setAttachments] = useState([])
  const [previewImage, setPreviewImage] = useState(null)
  const [sending, setSending] = useState(false)

  const [pickerOpen, setPickerOpen] = useState(false)
  const [search, setSearch] = useState('')
  const [contacts, setContacts] = useState([])
  const [loadingContacts, setLoadingContacts] = useState(false)
  const [openingContact, setOpeningContact] = useState(false)

  const bottomRef = useRef(null)
  const selectedIdRef = useRef(null)
  const lastMessageRef = useRef(0)
  const fileInputRef = useRef(null)
  const attachmentsRef = useRef([])

  useEffect(() => {
    attachmentsRef.current = attachments
  }, [attachments])

  useEffect(() => () => {
    revokeAttachmentEntries(attachmentsRef.current)
  }, [])

  useEffect(() => {
    selectedIdRef.current = selectedId
  }, [selectedId])

  useEffect(() => {
    lastMessageRef.current = messages.at(-1)?.id ?? 0
  }, [messages])

  const syncUnread = useCallback((count) => {
    if (typeof count !== 'number') return
    setUser((prev) => (prev && prev.unread_chat_count !== count ? { ...prev, unread_chat_count: count } : prev))
  }, [setUser])

  const fetchConversations = useCallback(async ({ silent = false } = {}) => {
    try {
      const res = await api.get('/chat/conversations')
      setConversations(res.data)
      syncUnread(res.unread_count)
      setSelectedId((prev) => prev ?? res.data[0]?.id ?? null)
      setError(null)
      return res.data
    } catch (failure) {
      if (!silent) setError(failure.message)
      return null
    } finally {
      setLoadingList(false)
    }
  }, [syncUnread])

  const fetchMessages = useCallback(async (conversationId, { silent = false } = {}) => {
    if (!conversationId) return
    const apres = silent ? lastMessageRef.current : 0
    try {
      const res = await api.get(`/chat/conversations/${conversationId}/messages${apres ? `?apres=${apres}` : ''}`)
      if (selectedIdRef.current !== conversationId) return
      setThread(res.conversation)
      setCanReply(res.can_reply)
      setMessages((prev) => {
        if (!apres) return res.messages
        const connus = new Set(prev.map((message) => message.id))
        return [...prev, ...res.messages.filter((message) => !connus.has(message.id))]
      })
      syncUnread(res.unread_count)
      setConversations((prev) => prev.map((c) => (c.id === conversationId ? { ...c, ...res.conversation, unread: false } : c)))
    } catch (failure) {
      if (!silent) setError(failure.message)
    } finally {
      setLoadingThread(false)
    }
  }, [syncUnread])

  useEffect(() => {
    let ignore = false
    api.get('/chat/conversations')
      .then((res) => {
        if (ignore) return
        setConversations(res.data)
        syncUnread(res.unread_count)
        setSelectedId((prev) => prev ?? res.data[0]?.id ?? null)
        setError(null)
      })
      .catch((failure) => {
        if (!ignore) setError(failure.message)
      })
      .finally(() => {
        if (!ignore) setLoadingList(false)
      })
    return () => {
      ignore = true
    }
  }, [syncUnread])

  useEffect(() => {
    if (!selectedId) return undefined
    let ignore = false
    api.get(`/chat/conversations/${selectedId}/messages`)
      .then((res) => {
        if (ignore) return
        setThread(res.conversation)
        setCanReply(res.can_reply)
        setMessages(res.messages)
        syncUnread(res.unread_count)
        setConversations((prev) => prev.map((c) => (c.id === selectedId ? { ...c, ...res.conversation, unread: false } : c)))
      })
      .catch((failure) => {
        if (!ignore) setError(failure.message)
      })
      .finally(() => {
        if (!ignore) setLoadingThread(false)
      })
    return () => {
      ignore = true
    }
  }, [selectedId, syncUnread])

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  }, [messages.length, selectedId])

  useEffect(() => {
    const timer = window.setInterval(async () => {
      if (document.visibilityState !== 'visible') return
      const liste = await fetchConversations({ silent: true })
      const ouverte = liste?.find((conversation) => conversation.id === selectedIdRef.current)
      if (ouverte?.last_message && ouverte.last_message.id > lastMessageRef.current) {
        fetchMessages(ouverte.id, { silent: true })
      }
    }, POLL_INTERVAL_MS)
    return () => window.clearInterval(timer)
  }, [fetchConversations, fetchMessages])

  useEffect(() => {
    if (!pickerOpen) return undefined
    let ignore = false
    const timer = window.setTimeout(() => {
      if (ignore) return
      setLoadingContacts(true)
      const params = search.trim() ? `?q=${encodeURIComponent(search.trim())}` : ''
      api.get(`/chat/contacts${params}`)
        .then((res) => {
          if (!ignore) setContacts(res.data)
        })
        .catch((failure) => {
          if (!ignore) notify(failure.message, 'error')
        })
        .finally(() => {
          if (!ignore) setLoadingContacts(false)
        })
    }, 300)
    return () => {
      ignore = true
      window.clearTimeout(timer)
    }
  }, [pickerOpen, search, notify])

  const selectConversation = (id) => {
    if (id === selectedId) return
    setLoadingThread(true)
    setMessages([])
    setSelectedId(id)
  }

  const startConversation = async (contact) => {
    if (openingContact) return
    setOpeningContact(true)
    try {
      const payload = contact.type === 'administration'
        ? { target_type: 'administration' }
        : { target_type: 'user', target_id: contact.id }
      const res = await api.post('/chat/conversations', payload)
      const conv = res.conversation
      setConversations((prev) => [conv, ...prev.filter((item) => item.id !== conv.id)])
      setLoadingThread(true)
      setSelectedId(conv.id)
      setThread(conv)
      setPickerOpen(false)
      setSearch('')
      fetchMessages(conv.id)
    } catch (failure) {
      notify(failure.message, 'error')
    } finally {
      setOpeningContact(false)
    }
  }

  const handlePickAttachments = (event) => {
    const { entries, error: fileError } = mergeAttachmentEntries(attachments, event.target.files)
    event.target.value = ''
    if (fileError) {
      notify(fileError, 'error')
      return
    }
    setAttachments(entries)
  }

  const handleRemoveAttachment = (entryId) => {
    setAttachments((prev) => {
      const removed = prev.filter((item) => item.id === entryId)
      revokeAttachmentEntries(removed)
      return prev.filter((item) => item.id !== entryId)
    })
  }

  const handleSend = async (event) => {
    event.preventDefault()
    const body = draft.trim()
    if ((!body && attachments.length === 0) || !selectedId || sending) return
    setSending(true)
    try {
      let payload
      if (attachments.length > 0) {
        payload = new FormData()
        if (body) payload.append('body', body)
        for (const entry of attachments) {
          payload.append('attachments[]', entry.file)
        }
      } else {
        payload = { body }
      }

      const res = await api.post(`/chat/conversations/${selectedId}/messages`, payload)
      const msg = res.message
      setDraft('')
      revokeAttachmentEntries(attachments)
      setAttachments([])
      setMessages((prev) => [...prev, msg])
      syncUnread(res.unread_count)
      const hasAtt = (msg.attachments?.length ?? 0) > 0
      const onlyImages = hasAtt && msg.attachments.every((att) => att.is_image)
      const preview = msg.body
        ? msg.body.slice(0, 120)
        : hasAtt
          ? `📎 ${t(onlyImages ? 'Image' : 'Pièce jointe')}`
          : ''
      setConversations((prev) => {
        const updated = prev.map((c) => (
          c.id === selectedId
            ? {
                ...c,
                unread: false,
                last_message_at: msg.created_at,
                last_message: {
                  id: msg.id,
                  body: preview,
                  has_attachments: hasAtt,
                  attachment_count: msg.attachments?.length ?? 0,
                  from_me: true,
                  created_at: msg.created_at,
                },
              }
            : c
        ))
        const current = updated.find((c) => c.id === selectedId)
        return current ? [current, ...updated.filter((c) => c.id !== selectedId)] : updated
      })
    } catch (failure) {
      notify(failure.message, 'error')
    } finally {
      setSending(false)
    }
  }

  const onComposerKeyDown = (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault()
      handleSend(event)
    }
  }

  const activeConversation = thread ?? conversations.find((c) => c.id === selectedId) ?? null

  return (
    <div className="dash-page">
      <main className="account container">
        <div className="dash-top">
          <div>
            <h1>{t('Discussions')}</h1>
            <p className="dash-scope">
              <span className="scope-pill">{user?.is_administration ? t('Administration') : t('ENSET Mohammedia')}</span>
              <span>
                {user?.is_administration
                  ? t('Discussions reçues et envoyées au nom de l’Administration (anonymat des comptes administrateurs préservé).')
                  : t('Échangez directement avec les membres autorisés ou avec l’Administration.')}
              </span>
            </p>
          </div>
          <div className="inbox-toolbar">
            <button type="button" className="button button-primary button-sm" onClick={() => setPickerOpen(true)}>
              <Plus size={16} aria-hidden="true" />{' '}{t('Nouvelle discussion')}
            </button>
            <button
              type="button"
              className="button button-outline button-sm"
              onClick={() => {
                setLoadingList(true)
                fetchConversations()
                if (selectedId) {
                  setLoadingThread(true)
                  fetchMessages(selectedId)
                }
              }}
            >
              <RefreshCw size={15} aria-hidden="true" />{' '}{t('Actualiser')}
            </button>
          </div>
        </div>

        {error && <div className="dash-section"><Alert>{error}</Alert></div>}

        <div className={conversations.length === 0 ? 'chat-grid is-vide dash-section' : 'chat-grid dash-section'}>
          <section className="panel chat-list-panel" aria-label={t('Vos discussions')}>
            {loadingList ? (
              <p className="chart-empty">{t('Chargement…')}</p>
            ) : conversations.length === 0 ? (
              <div className="empty-state">
                <MessageSquare size={28} aria-hidden="true" />
                <p>{t('Aucune discussion pour le moment.')}</p>
                <button type="button" className="button button-outline button-sm" onClick={() => setPickerOpen(true)}>
                  <Plus size={15} aria-hidden="true" />{' '}{t('Démarrer une discussion')}
                </button>
              </div>
            ) : (
              <ul className="inbox-list">
                {conversations.map((conv) => {
                  const isSelected = conv.id === selectedId
                  return (
                    <li key={conv.id}>
                      <button
                        type="button"
                        className={`inbox-row chat-list-row${isSelected ? ' is-selected' : ''}${conv.unread ? ' is-unread' : ''}`}
                        onClick={() => selectConversation(conv.id)}
                      >
                        <ContactAvatar contact={conv.counterpart} />
                        <div className="chat-list-body">
                          <div className="inbox-row-top">
                            <span className="inbox-sender">
                              {conv.unread && <span className="unread-dot" aria-label={t('Non lu')} />}
                              {conv.counterpart?.name}
                            </span>
                            {conv.last_message_at && (
                              <span className="chat-time">{formatDateTime(conv.last_message_at)}</span>
                            )}
                          </div>
                          <p className="chat-preview" dir="auto">
                            {conv.last_message
                              ? `${conv.last_message.from_me ? `${t('Vous :')} ` : ''}${conv.last_message.body}`
                              : t('Aucun message pour le moment.')}
                          </p>
                        </div>
                      </button>
                    </li>
                  )
                })}
              </ul>
            )}
          </section>

          <section className="panel chat-thread-panel" aria-label={t('Fil de discussion')}>
            {activeConversation ? (
              <>
                <header className="chat-thread-header">
                  <ContactAvatar contact={activeConversation.counterpart} />
                  <div>
                    <h2>{activeConversation.counterpart?.name}</h2>
                    {activeConversation.counterpart?.subtitle && (
                      <p className="chat-thread-sub">{activeConversation.counterpart.subtitle}</p>
                    )}
                  </div>
                </header>

                <div className="chat-messages">
                  {loadingThread && messages.length === 0 ? (
                    <p className="chart-empty">{t('Chargement…')}</p>
                  ) : messages.length === 0 ? (
                    <p className="chart-empty">{t('Envoyez le premier message pour démarrer la discussion.')}</p>
                  ) : (
                    messages.map((msg) => (
                      <div key={msg.id} className={`chat-bubble-row${msg.from_me ? ' is-mine' : ' is-theirs'}`}>
                        <div className="chat-bubble">
                          {!msg.from_me && <span className="chat-bubble-sender">{msg.sender_name}</span>}
                          {msg.body && <p dir="auto">{msg.body}</p>}
                          <AttachmentGallery attachments={msg.attachments} onPreview={setPreviewImage} />
                          <time dateTime={msg.created_at}>{formatDateTime(msg.created_at)}</time>
                        </div>
                      </div>
                    ))
                  )}
                  <div ref={bottomRef} />
                </div>

                {canReply ? (
                  <form className="chat-composer-wrap" onSubmit={handleSend}>
                    <AttachmentDraftStrip entries={attachments} onRemove={handleRemoveAttachment} disabled={sending} />
                    <div className="chat-composer">
                      <input
                        ref={fileInputRef}
                        type="file"
                        multiple
                        accept={ACCEPT_ATTACHMENTS}
                        hidden
                        onChange={handlePickAttachments}
                        disabled={sending || attachments.length >= MAX_ATTACHMENTS}
                      />
                      <button
                        type="button"
                        className="button button-outline chat-attach-btn"
                        disabled={sending || attachments.length >= MAX_ATTACHMENTS}
                        onClick={() => fileInputRef.current?.click()}
                        title={t('Joindre des images ou fichiers (max 3, 3 Mo chacun)')}
                        aria-label={t('Joindre des images ou fichiers')}
                      >
                        <Paperclip size={17} aria-hidden="true" />
                      </button>
                      <textarea
                        value={draft}
                        onChange={(event) => setDraft(event.target.value)}
                        onKeyDown={onComposerKeyDown}
                        placeholder={t('Écrivez votre message…')}
                        rows={2}
                        maxLength={2000}
                        disabled={sending}
                        aria-label={t('Message')}
                      />
                      <button type="submit" className="button button-primary" disabled={sending || (!draft.trim() && attachments.length === 0)}>
                        <Send size={16} aria-hidden="true" />{' '}{t('Envoyer')}
                      </button>
                    </div>
                  </form>
                ) : (
                  <p className="chat-locked">{t('Vous ne pouvez plus envoyer de message dans cette discussion.')}</p>
                )}
              </>
            ) : (
              <div className="empty-state">
                <MessageSquare size={28} aria-hidden="true" />
                <p>{t('Sélectionnez une discussion ou démarrez-en une nouvelle.')}</p>
              </div>
            )}
          </section>
        </div>

        {pickerOpen && (
          <Modal
            title={t('Nouvelle discussion')}
            description={t('Choisissez un contact autorisé pour démarrer ou reprendre une discussion.')}
            onClose={() => setPickerOpen(false)}
          >
            <div className="modal-form">
              <label className="chat-search-box">
                <Search size={16} aria-hidden="true" />
                <input
                  type="search"
                  value={search}
                  onChange={(event) => setSearch(event.target.value)}
                  placeholder={t('Rechercher par nom…')}
                  autoFocus
                />
              </label>

              {loadingContacts ? (
                <p className="chart-empty">{t('Chargement…')}</p>
              ) : contacts.length === 0 ? (
                <p className="chart-empty">{t('Aucun contact trouvé.')}</p>
              ) : (
                <ul className="club-rows chat-contacts-list">
                  {contacts.map((contact) => (
                    <li key={`${contact.type}:${contact.id}`}>
                      <button
                        type="button"
                        className="chat-contact-btn"
                        disabled={openingContact}
                        onClick={() => startConversation(contact)}
                      >
                        <ContactAvatar contact={contact} />
                        <span>
                          <strong>{contact.name}</strong>
                          <small>{contact.subtitle}</small>
                        </span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </Modal>
        )}
        <ImageLightbox attachment={previewImage} onClose={() => setPreviewImage(null)} />
      </main>
    </div>
  )
}
