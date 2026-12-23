import {
  Ban,
  Building2,
  CheckCircle2,
  ClipboardList,
  KeyRound,
  Mail,
  Megaphone,
  RotateCcw,
  Search,
  Send,
  ShieldAlert,
  ShieldCheck,
  Users,
} from 'lucide-react'
<<<<<<< HEAD
import { useCallback, useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import Alert from '../components/Alert.jsx'
=======
import { useCallback, useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import Alert from '../components/Alert.jsx'
import AppHeader from '../components/AppHeader.jsx'
>>>>>>> 4d04360 (club workflow)
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const TABS = [
  { id: 'users', label: 'Utilisateurs & sanctions', icon: Users },
  { id: 'clubs', label: 'Clubs & gouvernance', icon: Building2 },
  { id: 'messages', label: 'Messagerie & diffusion', icon: Mail },
  { id: 'audit', label: 'Annonce & journal d’audit', icon: ClipboardList },
]

const ROLE_LABELS = {
  etudiant: 'Étudiant',
  marrain_parrain: 'Marraine / Parrain',
  responsable_vie_estudiantine: 'Responsable Vie Estudiantine',
  administration: 'Administration',
}

const DURATIONS = [
  { id: '24h', label: '24 heures' },
  { id: '72h', label: '72 heures (3 jours)' },
  { id: '7d', label: '7 jours' },
  { id: '30d', label: '30 jours' },
  { id: 'permanent', label: 'Permanente' },
]

const ACTION_LABELS = {
  'user.suspended': 'Suspension d’utilisateur',
  'user.restricted': 'Restriction d’utilisateur',
  'user.sanction_revoked': 'Levée de mesure (utilisateur)',
  'user.email_verified_by_admin': 'Vérification manuelle d’e-mail',
  'user.password_reset_triggered': 'Lien de réinitialisation envoyé',
  'club.suspended': 'Suspension de club',
  'club.restricted': 'Restriction de club',
  'club.sanction_revoked': 'Levée de mesure (club)',
  'communication.sent': 'Envoi e-mail + message interne',
  'announcement.published': 'Publication d’annonce officielle',
  'announcement.cleared': 'Retrait d’annonce officielle',
}

const formatDateTime = (iso) =>
  iso ? new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso)) : '—'

export default function Admin() {
  usePageTitle('Administration')
  const [searchParams, setSearchParams] = useSearchParams()
  const { notify } = useToast()

  const activeTab = TABS.some((t) => t.id === searchParams.get('tab')) ? searchParams.get('tab') : 'users'
  const setTab = (tab) => setSearchParams({ tab }, { replace: true })

  const [overview, setOverview] = useState(null)
  const [users, setUsers] = useState([])
  // Unfiltered list of every account, for the message composer's recipient picker.
  const [directory, setDirectory] = useState([])
  const [clubs, setClubs] = useState([])
  const [messages, setMessages] = useState([])
  const [logs, setLogs] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
<<<<<<< HEAD
  const loadedRef = useRef(new Set())
=======
>>>>>>> 4d04360 (club workflow)

  // Filters
  const [userQuery, setUserQuery] = useState('')
  const [roleFilter, setRoleFilter] = useState('')
  const [statusFilter, setStatusFilter] = useState('all')

  // Sanction modal state: { kind: 'user' | 'club', target }
  const [sanctionModal, setSanctionModal] = useState(null)

  // Composer pre-selection when clicking "Contacter" on a user or club
  const [composeDraft, setComposeDraft] = useState({
    audience_type: 'all',
    audience_target: '',
    sender_name: 'Administration — ENSET Mohammedia',
    category: 'officiel',
    subject: '',
    body: '',
  })

  const refreshOverview = useCallback(async () => {
    const data = await api.get('/admin/overview')
    setOverview(data)
    setComposeDraft((prev) => ({
      ...prev,
      sender_name: prev.sender_name || data.sender_presets?.[0] || 'Administration — ENSET Mohammedia',
    }))
  }, [])

  const refreshUsers = useCallback(async () => {
    const params = new URLSearchParams()
    if (userQuery.trim()) params.set('q', userQuery.trim())
    if (roleFilter) params.set('role', roleFilter)
    if (statusFilter !== 'all') params.set('status', statusFilter)
    const { data } = await api.get(`/admin/users${params.toString() ? `?${params}` : ''}`)
    setUsers(data)
  }, [userQuery, roleFilter, statusFilter])

  const refreshClubs = useCallback(async () => {
    const { data } = await api.get('/admin/clubs')
    setClubs(data)
<<<<<<< HEAD
    loadedRef.current.add('clubs')
=======
>>>>>>> 4d04360 (club workflow)
  }, [])

  const refreshMessages = useCallback(async () => {
    const { data } = await api.get('/admin/messages')
    setMessages(data)
<<<<<<< HEAD
    loadedRef.current.add('messages')
=======
>>>>>>> 4d04360 (club workflow)
  }, [])

  const refreshLogs = useCallback(async () => {
    const { data } = await api.get('/admin/audit-logs')
    setLogs(data)
<<<<<<< HEAD
    loadedRef.current.add('logs')
  }, [])

  const refreshDirectory = useCallback(async () => {
    const { data } = await api.get('/admin/users/directory')
    setDirectory(data)
    loadedRef.current.add('directory')
  }, [])

  const refreshIfLoaded = useCallback(
    (key, fn) => (loadedRef.current.has(key) ? fn() : Promise.resolve()),
    [],
  )

  // Load KPI overview once on mount instead of bursting all 6 admin endpoints simultaneously.
  useEffect(() => {
    let ignore = false

    api.get('/admin/overview')
      .then((ov) => {
=======
  }, [])

  // Everything except the filtered user table, loaded once.
  useEffect(() => {
    let ignore = false

    Promise.all([
      api.get('/admin/overview'),
      api.get('/admin/clubs'),
      api.get('/admin/messages'),
      api.get('/admin/audit-logs'),
      api.get('/admin/users/directory'),
    ])
      .then(([ov, cl, ms, lg, dir]) => {
>>>>>>> 4d04360 (club workflow)
        if (ignore) return
        setOverview(ov)
        setComposeDraft((prev) => ({
          ...prev,
          sender_name: prev.sender_name || ov.sender_presets?.[0] || 'Administration — ENSET Mohammedia',
        }))
<<<<<<< HEAD
=======
        setClubs(cl.data)
        setMessages(ms.data)
        setLogs(lg.data)
        setDirectory(dir.data)
>>>>>>> 4d04360 (club workflow)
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
  }, [])

<<<<<<< HEAD
  // Lazy-load secondary tab lists once when first visited to avoid bursting Supabase connections.
  useEffect(() => {
    let ignore = false
    const tasks = []

    if ((activeTab === 'clubs' || activeTab === 'messages') && !loadedRef.current.has('clubs')) {
      tasks.push(refreshClubs())
    }
    if (activeTab === 'messages') {
      if (!loadedRef.current.has('messages')) tasks.push(refreshMessages())
      if (!loadedRef.current.has('directory')) tasks.push(refreshDirectory())
    }
    if (activeTab === 'audit' && !loadedRef.current.has('logs')) {
      tasks.push(refreshLogs())
    }

    if (tasks.length === 0) return undefined

    Promise.all(tasks).catch((failure) => {
      if (!ignore) setError(failure.message)
    })

    return () => {
      ignore = true
    }
  }, [activeTab, refreshClubs, refreshDirectory, refreshLogs, refreshMessages])

  // The user table follows the filters; typing is debounced so a search sends one request, not one per key.
  useEffect(() => {
    if (activeTab !== 'users' && !loadedRef.current.has('users')) return undefined

=======
  // The user table follows the filters; typing is debounced so a search sends one request, not one per key.
  useEffect(() => {
>>>>>>> 4d04360 (club workflow)
    let ignore = false
    const timer = setTimeout(() => {
      const params = new URLSearchParams()
      if (userQuery.trim()) params.set('q', userQuery.trim())
      if (roleFilter) params.set('role', roleFilter)
      if (statusFilter !== 'all') params.set('status', statusFilter)

      api.get(`/admin/users${params.toString() ? `?${params}` : ''}`)
        .then(({ data }) => {
<<<<<<< HEAD
          if (!ignore) {
            setUsers(data)
            loadedRef.current.add('users')
          }
=======
          if (!ignore) setUsers(data)
>>>>>>> 4d04360 (club workflow)
        })
        .catch((failure) => {
          if (!ignore) setError(failure.message)
        })
    }, userQuery ? 300 : 0)

    return () => {
      ignore = true
      clearTimeout(timer)
    }
<<<<<<< HEAD
  }, [activeTab, userQuery, roleFilter, statusFilter])
=======
  }, [userQuery, roleFilter, statusFilter])
>>>>>>> 4d04360 (club workflow)

  const openComposerFor = (audienceType, targetId = '') => {
    setComposeDraft((prev) => ({
      ...prev,
      audience_type: audienceType,
      audience_target: String(targetId),
    }))
    setTab('messages')
  }

  const handleVerifyEmail = async (u) => {
    try {
      const { message } = await api.post(`/admin/users/${u.id}/verify-email`)
      notify(message, 'success')
<<<<<<< HEAD
      await Promise.all([refreshOverview(), refreshUsers(), refreshIfLoaded('logs', refreshLogs)])
=======
      await Promise.all([refreshOverview(), refreshUsers(), refreshLogs()])
>>>>>>> 4d04360 (club workflow)
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const handleForceReset = async (u) => {
    try {
      const { message } = await api.post(`/admin/users/${u.id}/force-password-reset`)
      notify(message, 'info')
<<<<<<< HEAD
      await refreshIfLoaded('logs', refreshLogs)
=======
      await refreshLogs()
>>>>>>> 4d04360 (club workflow)
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const handleRevokeUserSanction = async (sanctionId) => {
    try {
      const { message } = await api.delete(`/admin/user-sanctions/${sanctionId}`)
      notify(message, 'success')
<<<<<<< HEAD
      await Promise.all([
        refreshOverview(),
        refreshUsers(),
        refreshIfLoaded('messages', refreshMessages),
        refreshIfLoaded('logs', refreshLogs),
      ])
=======
      await Promise.all([refreshOverview(), refreshUsers(), refreshMessages(), refreshLogs()])
>>>>>>> 4d04360 (club workflow)
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const handleRevokeClubSanction = async (sanctionId) => {
    try {
      const { message } = await api.delete(`/admin/club-sanctions/${sanctionId}`)
      notify(message, 'success')
<<<<<<< HEAD
      await Promise.all([
        refreshOverview(),
        refreshClubs(),
        refreshIfLoaded('messages', refreshMessages),
        refreshIfLoaded('logs', refreshLogs),
      ])
=======
      await Promise.all([refreshOverview(), refreshClubs(), refreshMessages(), refreshLogs()])
>>>>>>> 4d04360 (club workflow)
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const kpis = overview?.kpis

  return (
    <>
<<<<<<< HEAD
=======
      <AppHeader />
>>>>>>> 4d04360 (club workflow)
      <div className="dash-page">
        <main className="account container">
          <div className="dash-top">
            <div>
              <h1>Centre d’administration</h1>
              <p className="dash-scope">
                <span className="scope-pill">Direction &amp; Administration ENSET</span>
                <span>Contrôle des comptes, gouvernance des clubs, messagerie officielle et journal d’audit.</span>
              </p>
            </div>
          </div>

          {error && <div className="dash-section"><Alert>{error}</Alert></div>}

          {kpis && (
            <section className="admin-kpis" aria-label="Indicateurs d’administration">
              <div className="admin-kpi">
                <span>Comptes inscrits</span>
                <strong>{kpis.users_total}</strong>
                <small>{kpis.users_unverified} en attente de confirmation</small>
              </div>
              <div className={`admin-kpi${kpis.users_suspended > 0 ? ' is-alert' : ''}`}>
                <span>Comptes suspendus</span>
                <strong>{kpis.users_suspended}</strong>
                <small>Accès bloqué</small>
              </div>
              <div className={`admin-kpi${kpis.users_restricted > 0 ? ' is-warn' : ''}`}>
                <span>Comptes restreints</span>
                <strong>{kpis.users_restricted}</strong>
                <small>Restrictions ciblées</small>
              </div>
              <div className={`admin-kpi${kpis.clubs_sanctioned > 0 ? ' is-warn' : ''}`}>
                <span>Clubs sanctionnés</span>
                <strong>{kpis.clubs_sanctioned}</strong>
                <small>Suspendus ou restreints</small>
              </div>
              <div className="admin-kpi">
                <span>Communications envoyées</span>
                <strong>{kpis.messages_sent}</strong>
                <small>E-mail + messagerie interne</small>
              </div>
            </section>
          )}

          <nav className="admin-tabs" role="tablist" aria-label="Sections d’administration">
            {TABS.map(({ id, label, icon: Icon }) => (
              <button
                key={id}
                type="button"
                role="tab"
                aria-selected={activeTab === id}
                className={activeTab === id ? 'admin-tab is-active' : 'admin-tab'}
                onClick={() => setTab(id)}
              >
                <Icon size={16} aria-hidden="true" />
                <span>{label}</span>
              </button>
            ))}
          </nav>

          {loading && !overview ? (
            <div className="panel dash-section"><p className="chart-empty">Chargement du centre d’administration…</p></div>
          ) : (
            <div className="dash-section">
              {activeTab === 'users' && (
                <section className="panel" aria-label="Gestion des utilisateurs">
                  <div className="admin-filter-bar">
                    <div className="dash-search">
                      <Search size={16} aria-hidden="true" />
                      <input
                        type="search"
                        value={userQuery}
                        onChange={(e) => setUserQuery(e.target.value)}
                        placeholder="Rechercher par nom, e-mail ou Apogée…"
                        aria-label="Rechercher un utilisateur"
                      />
                    </div>
                    <select
                      className="admin-select"
                      value={roleFilter}
                      onChange={(e) => setRoleFilter(e.target.value)}
                      aria-label="Filtrer par rôle"
                    >
                      <option value="">Tous les rôles</option>
                      {Object.entries(ROLE_LABELS).map(([key, label]) => (
                        <option key={key} value={key}>{label}</option>
                      ))}
                    </select>
                    <select
                      className="admin-select"
                      value={statusFilter}
                      onChange={(e) => setStatusFilter(e.target.value)}
                      aria-label="Filtrer par statut"
                    >
                      <option value="all">Tous les statuts</option>
                      <option value="active">Actifs</option>
                      <option value="suspended">Suspendus</option>
                      <option value="restricted">Restreints</option>
                      <option value="unverified">E-mail non confirmé</option>
                    </select>
                    <button type="button" className="button button-primary button-sm" onClick={() => openComposerFor('all')}>
                      <Send size={15} aria-hidden="true" /> Diffuser à tous
                    </button>
                  </div>

                  <div className="admin-table-wrap">
                    <table className="admin-table">
                      <thead>
                        <tr>
                          <th>Utilisateur</th>
                          <th>Rôle</th>
                          <th>Statut &amp; mesures actives</th>
                          <th className="num">Actions</th>
                        </tr>
                      </thead>
                      <tbody>
                        {users.length === 0 ? (
                          <tr><td colSpan="4" className="chart-empty">Aucun utilisateur ne correspond à ces critères.</td></tr>
                        ) : users.map((u) => (
                          <tr key={u.id}>
                            <td>
                              <p className="admin-cell-title">{u.prenom} {u.nom}</p>
                              <p className="admin-cell-sub">
                                {u.email}
                                {u.apogee ? ` · Apogée ${u.apogee}` : ''}
                                {u.niveau ? ` · ${u.niveau}` : ''}
                              </p>
                            </td>
                            <td>
                              <span className="badge badge-neutral">{ROLE_LABELS[u.role] ?? u.role}</span>
                              {!u.email_verified && <span className="badge badge-warn">Non confirmé</span>}
                            </td>
                            <td>
                              {u.sanctions.length === 0 ? (
                                <span className="badge badge-success">Actif</span>
                              ) : (
                                <div className="sanction-chips">
                                  {u.sanctions.map((s) => (
                                    <div key={s.id} className="sanction-pill">
                                      <span className={`badge ${s.type === 'suspension' ? 'badge-error' : 'badge-warn'}`}>
                                        {s.type === 'suspension' ? 'Suspendu' : 'Restreint'}
                                        {s.permanent ? ' (permanent)' : ` jusqu’au ${formatDateTime(s.expires_at)}`}
                                      </span>
                                      <small>{s.reason}</small>
                                      {s.capabilities.length > 0 && (
                                        <small className="sanction-caps">
                                          Restrictions : {s.capabilities.join(', ')}
                                        </small>
                                      )}
                                      <button
                                        type="button"
                                        className="link-button"
                                        onClick={() => handleRevokeUserSanction(s.id)}
                                      >
                                        <RotateCcw size={13} aria-hidden="true" /> Lever la mesure
                                      </button>
                                    </div>
                                  ))}
                                </div>
                              )}
                            </td>
                            <td className="num">
                              <div className="row-actions">
                                <button
                                  type="button"
                                  className="button button-quiet button-sm"
                                  onClick={() => openComposerFor('user', u.id)}
                                  title="Envoyer un e-mail et un message interne"
                                >
                                  <Mail size={15} aria-hidden="true" /> Contacter
                                </button>
                                {!u.email_verified && (
                                  <button
                                    type="button"
                                    className="button button-outline button-sm"
                                    onClick={() => handleVerifyEmail(u)}
                                  >
                                    <CheckCircle2 size={15} aria-hidden="true" /> Vérifier
                                  </button>
                                )}
                                {!u.is_demo && (
                                  <button
                                    type="button"
                                    className="button button-quiet button-sm"
                                    onClick={() => handleForceReset(u)}
                                    title="Envoyer un lien de réinitialisation (15 min)"
                                  >
                                    <KeyRound size={15} aria-hidden="true" /> MDP
                                  </button>
                                )}
                                {u.role !== 'administration' && (
                                  <button
                                    type="button"
                                    className="button button-danger-outline button-sm"
                                    onClick={() => setSanctionModal({ kind: 'user', target: u })}
                                  >
                                    <Ban size={15} aria-hidden="true" /> Sanctionner
                                  </button>
                                )}
                              </div>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </section>
              )}

              {activeTab === 'clubs' && (
                <section className="panel" aria-label="Gouvernance des clubs">
                  <header className="panel-header">
                    <h2>Clubs et mesures de gouvernance</h2>
                    <p>Suspendez temporairement ou définitivement un club, ou restreignez des actions précises (propositions d’activités, réservations, recrutement…).</p>
                  </header>
                  <div className="admin-table-wrap">
                    <table className="admin-table">
                      <thead>
                        <tr>
                          <th>Club</th>
                          <th>Parrain &amp; activité</th>
                          <th>Statut &amp; mesures</th>
                          <th className="num">Actions</th>
                        </tr>
                      </thead>
                      <tbody>
                        {clubs.length === 0 ? (
                          <tr><td colSpan="4" className="chart-empty">Aucun club enregistré.</td></tr>
                        ) : clubs.map((club) => (
                          <tr key={club.id}>
                            <td>
                              <p className="admin-cell-title">{club.nom}</p>
                              <p className="admin-cell-sub">{club.categorie ?? 'Club'} {club.email_club ? `· ${club.email_club}` : ''}</p>
                            </td>
                            <td>
                              <p className="admin-cell-title">{club.parrain ?? 'Sans parrain'}</p>
                              <p className="admin-cell-sub">{club.membres} membres · {club.activites} activités</p>
                            </td>
                            <td>
                              {club.sanctions.length === 0 ? (
                                <span className="badge badge-success">Actif</span>
                              ) : (
                                <div className="sanction-chips">
                                  {club.sanctions.map((s) => (
                                    <div key={s.id} className="sanction-pill">
                                      <span className={`badge ${s.type === 'suspension' ? 'badge-error' : 'badge-warn'}`}>
                                        {s.type === 'suspension' ? 'Club suspendu' : 'Club restreint'}
                                        {s.permanent ? ' (permanent)' : ` jusqu’au ${formatDateTime(s.expires_at)}`}
                                      </span>
                                      <small>{s.reason}</small>
                                      {s.capabilities.length > 0 && (
                                        <small className="sanction-caps">Restrictions : {s.capabilities.join(', ')}</small>
                                      )}
                                      <button
                                        type="button"
                                        className="link-button"
                                        onClick={() => handleRevokeClubSanction(s.id)}
                                      >
                                        <RotateCcw size={13} aria-hidden="true" /> Lever la mesure
                                      </button>
                                    </div>
                                  ))}
                                </div>
                              )}
                            </td>
                            <td className="num">
                              <div className="row-actions">
                                <button
                                  type="button"
                                  className="button button-quiet button-sm"
                                  onClick={() => openComposerFor('club', club.id)}
                                >
                                  <Mail size={15} aria-hidden="true" /> Contacter
                                </button>
                                <button
                                  type="button"
                                  className="button button-danger-outline button-sm"
                                  onClick={() => setSanctionModal({ kind: 'club', target: club })}
                                >
                                  <ShieldAlert size={15} aria-hidden="true" /> Sanctionner
                                </button>
                              </div>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </section>
              )}

              {activeTab === 'messages' && (
                <div className="admin-two-col">
                  <MessageComposer
                    draft={composeDraft}
                    setDraft={setComposeDraft}
                    presets={overview?.sender_presets ?? []}
                    users={directory}
                    clubs={clubs}
                    onSent={async (msg) => {
                      notify(msg, 'success')
<<<<<<< HEAD
                      await Promise.all([refreshOverview(), refreshMessages(), refreshIfLoaded('logs', refreshLogs)])
=======
                      await Promise.all([refreshOverview(), refreshMessages(), refreshLogs()])
>>>>>>> 4d04360 (club workflow)
                    }}
                  />

                  <section className="panel" aria-label="Historique des communications">
                    <header className="panel-header">
                      <h2>Historique des envois</h2>
                      <p>Suivi des messages déposés dans l’application et transmis par e-mail.</p>
                    </header>
                    {messages.length === 0 ? (
                      <p className="chart-empty">Aucune communication envoyée pour le moment.</p>
                    ) : (
                      <ul className="item-list">
                        {messages.map((m) => (
                          <li key={m.id} className="item">
                            <div className="item-body">
                              <div className="details-row-head">
                                <p className="item-title">{m.subject}</p>
                                <span className="badge badge-neutral">{m.read_count} / {m.recipients_count} lus</span>
                              </div>
                              <p className="item-meta">
                                <span><strong>Expéditeur :</strong> {m.sender_name}</span>
                                <span><strong>Cible :</strong> {m.audience_label}</span>
                                <span>{formatDateTime(m.created_at)}</span>
                              </p>
                              <p className="item-comment">{m.body.slice(0, 160)}{m.body.length > 160 ? '…' : ''}</p>
                            </div>
                          </li>
                        ))}
                      </ul>
                    )}
                  </section>
                </div>
              )}

              {activeTab === 'audit' && (
                <div className="admin-two-col">
                  <AnnouncementPanel
                    current={overview?.announcement}
                    onUpdated={async (msg) => {
                      notify(msg, 'success')
                      await Promise.all([refreshOverview(), refreshLogs()])
                    }}
                  />

                  <section className="panel" aria-label="Journal d’audit administratif">
                    <header className="panel-header">
                      <h2>Journal d’audit</h2>
                      <p>Historique immuable des décisions et actions de l’administration.</p>
                    </header>
                    {logs.length === 0 ? (
                      <p className="chart-empty">Aucune entrée enregistrée pour le moment.</p>
                    ) : (
                      <ul className="item-list">
                        {logs.map((log) => (
                          <li key={log.id} className="item">
                            <div className="item-body">
                              <div className="details-row-head">
                                <p className="item-title">{ACTION_LABELS[log.action] ?? log.action}</p>
                                {log.target_label && <span className="badge badge-neutral">{log.target_label}</span>}
                              </div>
                              <p className="item-meta">
                                <span>Par {log.actor}</span>
                                <span>{formatDateTime(log.created_at)}</span>
                                {log.ip_address && <span>IP {log.ip_address}</span>}
                              </p>
                              {log.metadata?.reason && <p className="item-comment">Motif : {log.metadata.reason}</p>}
                            </div>
                          </li>
                        ))}
                      </ul>
                    )}
                  </section>
                </div>
              )}
            </div>
          )}
        </main>
      </div>

      {sanctionModal && (
        <SanctionModal
          kind={sanctionModal.kind}
          target={sanctionModal.target}
          capabilities={sanctionModal.kind === 'user' ? (overview?.user_capabilities ?? []) : (overview?.club_capabilities ?? [])}
          onClose={() => setSanctionModal(null)}
          onSaved={async (msg) => {
            setSanctionModal(null)
            notify(msg, 'success')
<<<<<<< HEAD
            await Promise.all([
              refreshOverview(),
              refreshIfLoaded('users', refreshUsers),
              refreshIfLoaded('clubs', refreshClubs),
              refreshIfLoaded('messages', refreshMessages),
              refreshIfLoaded('logs', refreshLogs),
            ])
=======
            await Promise.all([refreshOverview(), refreshUsers(), refreshClubs(), refreshMessages(), refreshLogs()])
>>>>>>> 4d04360 (club workflow)
          }}
        />
      )}
    </>
  )
}

function SanctionModal({ kind, target, capabilities, onClose, onSaved }) {
  const [type, setType] = useState('suspension')
  const [selectedCaps, setSelectedCaps] = useState([])
  const [duration, setDuration] = useState('7d')
  const [reason, setReason] = useState('')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const toggleCap = (key) => {
    setSelectedCaps((prev) => (prev.includes(key) ? prev.filter((k) => k !== key) : [...prev, key]))
  }

  const submit = async (event) => {
    event.preventDefault()
    if (reason.trim().length < 5) {
      setError('Indiquez un motif administratif clair (au moins 5 caractères).')
      return
    }
    if (type === 'restriction' && selectedCaps.length === 0) {
      setError('Sélectionnez au moins une action à restreindre.')
      return
    }
    setPending(true)
    setError(null)
    try {
      const endpoint = kind === 'user'
        ? `/admin/users/${target.id}/sanctions`
        : `/admin/clubs/${target.id}/sanctions`
      const { message } = await api.post(endpoint, {
        type,
        capabilities: type === 'restriction' ? selectedCaps : undefined,
        duration,
        reason: reason.trim(),
      })
      await onSaved(message)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  const label = kind === 'user' ? `${target.prenom} ${target.nom}` : target.nom

  return (
    <Modal
      open
      title={kind === 'user' ? `Mesure sur le compte — ${label}` : `Mesure sur le club — ${label}`}
      description="L’utilisateur (ou le bureau du club) sera automatiquement notifié par e-mail et dans la messagerie interne."
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>

        <div className="field">
          <label htmlFor="sanction-type">Type de mesure</label>
          <select id="sanction-type" value={type} onChange={(e) => setType(e.target.value)}>
            <option value="suspension">Suspension complète (accès bloqué)</option>
            <option value="restriction">Restriction ciblée (interdire certaines actions)</option>
          </select>
        </div>

        {type === 'restriction' && (
          <fieldset className="cap-fieldset">
            <legend>Actions interdites</legend>
            {capabilities.map((cap) => (
              <label key={cap.key} className="checkbox">
                <input
                  type="checkbox"
                  checked={selectedCaps.includes(cap.key)}
                  onChange={() => toggleCap(cap.key)}
                />
                <span>{cap.label}</span>
              </label>
            ))}
          </fieldset>
        )}

        <div className="field">
          <label htmlFor="sanction-duration">Durée</label>
          <select id="sanction-duration" value={duration} onChange={(e) => setDuration(e.target.value)}>
            {DURATIONS.map((d) => <option key={d.id} value={d.id}>{d.label}</option>)}
          </select>
        </div>

        <div className="field">
          <label htmlFor="sanction-reason">Motif officiel</label>
          <textarea
            id="sanction-reason"
            rows="3"
            maxLength={1000}
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder="Ex. Non-respect du règlement intérieur des clubs lors de l’événement…"
          />
        </div>

        <div className="modal-actions">
          <button type="submit" className="button button-danger button-wide" disabled={pending}>
            {pending ? 'Application en cours…' : 'Confirmer la mesure'}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose}>Annuler</button>
        </div>
      </form>
    </Modal>
  )
}

function MessageComposer({ draft, setDraft, presets, users, clubs, onSent }) {
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const update = (key, value) => setDraft((prev) => ({ ...prev, [key]: value }))

  const submit = async (event) => {
    event.preventDefault()
    setPending(true)
    setError(null)
    try {
      const payload = {
        ...draft,
        audience_target: draft.audience_type === 'all' ? null : draft.audience_target,
      }
      const { message } = await api.post('/admin/messages', payload)
      setDraft((prev) => ({ ...prev, subject: '', body: '' }))
      await onSent(message)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <section className="panel" aria-label="Envoyer une communication officielle">
      <header className="panel-header">
        <h2>Nouvelle communication officielle</h2>
        <p>Envoi synchronisé : chaque envoi crée automatiquement un message dans l’application et transmet une copie par e-mail.</p>
      </header>

      <div className="info-banner" style={{ marginTop: '1rem' }}>
        <ShieldCheck size={17} aria-hidden="true" />
        <span>Double canal garanti : <strong>E-mail officiel ⇔ Messagerie de l’application</strong>.</span>
      </div>

      <form onSubmit={submit} noValidate>
        <Alert>{error}</Alert>

        <div className="form-grid">
          <div className="field">
            <label htmlFor="msg-audience">Destinataires</label>
            <select
              id="msg-audience"
              value={draft.audience_type}
              onChange={(e) => setDraft((prev) => ({ ...prev, audience_type: e.target.value, audience_target: '' }))}
            >
              <option value="all">Tous les utilisateurs</option>
              <option value="role">Par rôle</option>
              <option value="club">Membres d’un club</option>
              <option value="user">Un utilisateur spécifique</option>
            </select>
          </div>

          <div className="field">
            <label htmlFor="msg-category">Catégorie</label>
            <select id="msg-category" value={draft.category} onChange={(e) => update('category', e.target.value)}>
              <option value="officiel">Officiel</option>
              <option value="information">Information</option>
              <option value="important">Important</option>
              <option value="avertissement">Avertissement</option>
            </select>
          </div>
        </div>

        {draft.audience_type === 'role' && (
          <div className="field">
            <label htmlFor="msg-role-target">Rôle cible</label>
            <select id="msg-role-target" value={draft.audience_target} onChange={(e) => update('audience_target', e.target.value)}>
              <option value="">Choisir un rôle…</option>
              {Object.entries(ROLE_LABELS).map(([key, label]) => (
                <option key={key} value={key}>{label}</option>
              ))}
            </select>
          </div>
        )}

        {draft.audience_type === 'club' && (
          <div className="field">
            <label htmlFor="msg-club-target">Club cible</label>
            <select id="msg-club-target" value={draft.audience_target} onChange={(e) => update('audience_target', e.target.value)}>
              <option value="">Choisir un club…</option>
              {clubs.map((c) => (
                <option key={c.id} value={String(c.id)}>{c.nom} ({c.membres} membres)</option>
              ))}
            </select>
          </div>
        )}

        {draft.audience_type === 'user' && (
          <div className="field">
            <label htmlFor="msg-user-target">Utilisateur cible</label>
            <select id="msg-user-target" value={draft.audience_target} onChange={(e) => update('audience_target', e.target.value)}>
              <option value="">Choisir un utilisateur…</option>
              {users.map((u) => (
                <option key={u.id} value={u.id}>{u.prenom} {u.nom} ({u.email})</option>
              ))}
            </select>
          </div>
        )}

        <div className="field">
          <label htmlFor="msg-sender">Nom professionnel de l’expéditeur</label>
          <input
            id="msg-sender"
            type="text"
            list="sender-presets"
            maxLength={120}
            value={draft.sender_name}
            onChange={(e) => update('sender_name', e.target.value)}
            placeholder="Ex. Direction de l’ENSET Mohammedia"
          />
          <datalist id="sender-presets">
            {presets.map((preset) => <option key={preset} value={preset} />)}
          </datalist>
        </div>

        <div className="field">
          <label htmlFor="msg-subject">Objet</label>
          <input
            id="msg-subject"
            type="text"
            maxLength={180}
            value={draft.subject}
            onChange={(e) => update('subject', e.target.value)}
            placeholder="Ex. Calendrier de clôture des activités du semestre"
          />
        </div>

        <div className="field">
          <label htmlFor="msg-body">Message</label>
          <textarea
            id="msg-body"
            rows="6"
            maxLength={5000}
            value={draft.body}
            onChange={(e) => update('body', e.target.value)}
            placeholder="Rédigez votre communication officielle…"
          />
        </div>

        <button type="submit" className="button button-primary button-wide" disabled={pending}>
          <Send size={17} aria-hidden="true" />
          {pending ? 'Envoi synchronisé…' : 'Envoyer par e-mail et dans l’application'}
        </button>
      </form>
    </section>
  )
}

function AnnouncementPanel({ current, onUpdated }) {
  const [title, setTitle] = useState(current?.title ?? '')
  const [body, setBody] = useState(current?.body ?? '')
  const [level, setLevel] = useState(current?.level ?? 'info')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    setPending(true)
    setError(null)
    try {
<<<<<<< HEAD
      const { message, data } = await api.post('/admin/announcement', { title, body, level })
      window.dispatchEvent(new CustomEvent('announcement:changed', { detail: data ?? null }))
=======
      const { message } = await api.post('/admin/announcement', { title, body, level })
>>>>>>> 4d04360 (club workflow)
      await onUpdated(message)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  const clear = async () => {
    setPending(true)
    try {
      const { message } = await api.delete('/admin/announcement')
      setTitle('')
      setBody('')
<<<<<<< HEAD
      window.dispatchEvent(new CustomEvent('announcement:changed', { detail: null }))
=======
>>>>>>> 4d04360 (club workflow)
      await onUpdated(message)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <section className="panel" aria-label="Bannière d’annonce officielle">
      <header className="panel-header">
        <h2>Annonce officielle épinglée</h2>
        <p>Affiche un bandeau en haut de la plateforme pour tous les utilisateurs connectés.</p>
      </header>

      {current && (
        <div className={`info-banner`} style={{ marginTop: '1rem' }}>
          <Megaphone size={17} aria-hidden="true" />
          <div>
            <strong>Annonce active : {current.title}</strong>
            <p className="details-sub">{current.body}</p>
          </div>
        </div>
      )}

      <form onSubmit={submit} noValidate>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="ann-title">Titre</label>
          <input id="ann-title" type="text" maxLength={160} value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Ex. Période d’examens" />
        </div>
        <div className="field">
          <label htmlFor="ann-level">Niveau d’alerte</label>
          <select id="ann-level" value={level} onChange={(e) => setLevel(e.target.value)}>
            <option value="info">Information</option>
            <option value="warning">Avertissement</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>
        <div className="field">
          <label htmlFor="ann-body">Contenu</label>
          <textarea id="ann-body" rows="3" maxLength={600} value={body} onChange={(e) => setBody(e.target.value)} placeholder="Les nouvelles réservations de salles sont suspendues du 15 au 25 janvier." />
        </div>
        <div className="form-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending}>
            <Megaphone size={16} aria-hidden="true" />
            {pending ? 'Publication…' : 'Publier l’annonce'}
          </button>
          {current && (
            <button type="button" className="button button-outline" onClick={clear} disabled={pending}>
              Retirer l’annonce active
            </button>
          )}
        </div>
      </form>
    </section>
  )
}
