import {
  Ban,
  Building2,
  CheckCircle2,
  ClipboardCheck,
  ClipboardList,
  Download,
  FileSpreadsheet,
  FileText,
  GraduationCap,
  KeyRound,
  Mail,
  Megaphone,
  Paperclip,
  Plus,
  RotateCcw,
  Search,
  Send,
  ShieldAlert,
  ShieldCheck,
  Trash2,
  Upload,
  Users,
} from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import Alert from '../components/Alert.jsx'
import ClubForm from '../components/ClubForm.jsx'
import { SelectField } from '../components/Field.jsx'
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
import { formatDate, formatDateTime, formatFileSize, formatMoney } from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t, tn } from '../lib/i18n.js'
import { NIVEAUX_GROUPS } from '../lib/validation.js'

const TABS = [
  { id: 'users', label: 'Utilisateurs & sanctions', icon: Users },
  { id: 'roster', label: 'Liste Scolarité', icon: FileSpreadsheet },
  { id: 'clubs', label: 'Clubs & gouvernance', icon: Building2 },
  { id: 'reports', label: 'Comptes rendus', icon: ClipboardCheck },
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
  'user.niveau_updated': 'Niveau étudiant modifié',
  'roster.imported': 'Import de la liste de la scolarité',
  'roster.entry_saved': 'Entrée scolarité ajoutée ou modifiée',
  'roster.entry_deleted': 'Entrée scolarité supprimée',
  'club.suspended': 'Suspension de club',
  'club.restricted': 'Restriction de club',
  'club.sanction_revoked': 'Levée de mesure (club)',
  'communication.sent': 'Envoi e-mail + message interne',
  'announcement.published': 'Publication d’annonce officielle',
  'announcement.cleared': 'Retrait d’annonce officielle',
  'club.created': 'Création de club',
  'club.updated': 'Modification de club',
  'club.deleted': 'Suppression de club',
  'club.sponsor_assigned': 'Affectation de marraine / parrain',
  'club.mandate_opened': 'Ouverture de mandat',
  'club.mandate_closed': 'Clôture de mandat',
  'club.bureau_member_set': 'Modification du bureau',
  'club.bureau_member_removed': 'Retrait du bureau',
  'club.member_added': 'Ajout de membre',
  'club.member_removed': 'Retrait de membre',
  'activite.realisee': 'Activité réalisée',
  'activite.archivee': 'Activité archivée',
  'activite.annulee': 'Activité annulée',
  'activite.pointage': 'Pointage des présences',
  'activite.compte_rendu_envoye': 'Compte rendu d’activité envoyé',
  'reservation.demandee': 'Demande de salle',
  'reservation.acceptee': 'Réservation acceptée',
  'reservation.refusee': 'Réservation refusée',
  'reservation.annulee': 'Réservation annulée',
  'ade.creee': 'Création de l’ADE',
  'ade.modifiee': 'Modification de l’ADE',
  'ade.membre_defini': 'Composition de l’ADE',
  'ade.membre_retire': 'Retrait de l’ADE',
}

export default function Admin() {
  usePageTitle(t('Administration'))
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  const { notify } = useToast()

  const activeTab = TABS.some((t) => t.id === searchParams.get('tab')) ? searchParams.get('tab') : 'users'
  const setTab = (tab) => setSearchParams({ tab }, { replace: true })

  const [overview, setOverview] = useState(null)
  const [users, setUsers] = useState([])
  // Unfiltered list of every account, for the message composer's recipient picker.
  const [directory, setDirectory] = useState([])
  const [clubs, setClubs] = useState([])
  const [sponsors, setSponsors] = useState([])
  const [creatingClub, setCreatingClub] = useState(false)
  const [niveauModal, setNiveauModal] = useState(null)
  const [previewImage, setPreviewImage] = useState(null)
  const [reports, setReports] = useState([])
  const [selectedReport, setSelectedReport] = useState(null)
  const [messages, setMessages] = useState([])
  const [logs, setLogs] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const loadedRef = useRef(new Set())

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
    sender_name: t('Administration — ENSET Mohammedia'),
    category: 'officiel',
    subject: '',
    body: '',
  })

  const refreshOverview = useCallback(async () => {
    const data = await api.get('/admin/overview')
    setOverview(data)
    setComposeDraft((prev) => ({
      ...prev,
      sender_name: prev.sender_name || data.sender_presets?.[0] || t('Administration — ENSET Mohammedia'),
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
    const res = await api.get('/admin/clubs')
    setClubs(res.data)
    setSponsors(res.sponsors ?? [])
    loadedRef.current.add('clubs')
  }, [])

  const refreshReports = useCallback(async () => {
    const { data } = await api.get('/admin/activity-reports')
    setReports(data)
    loadedRef.current.add('reports')
  }, [])

  const refreshMessages = useCallback(async () => {
    const { data } = await api.get('/admin/messages')
    setMessages(data)
    loadedRef.current.add('messages')
  }, [])

  const refreshLogs = useCallback(async () => {
    const { data } = await api.get('/admin/audit-logs')
    setLogs(data)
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
        if (ignore) return
        setOverview(ov)
        setComposeDraft((prev) => ({
          ...prev,
          sender_name: prev.sender_name || ov.sender_presets?.[0] || t('Administration — ENSET Mohammedia'),
        }))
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

  // Lazy-load secondary tab lists once when first visited to avoid bursting Supabase connections.
  useEffect(() => {
    let ignore = false
    const tasks = []

    if ((activeTab === 'clubs' || activeTab === 'messages') && !loadedRef.current.has('clubs')) {
      tasks.push(refreshClubs())
    }
    if (activeTab === 'reports' && !loadedRef.current.has('reports')) {
      tasks.push(refreshReports())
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
  }, [activeTab, refreshClubs, refreshDirectory, refreshLogs, refreshMessages, refreshReports])

  // The user table follows the filters; typing is debounced so a search sends one request, not one per key.
  useEffect(() => {
    if (activeTab !== 'users' && !loadedRef.current.has('users')) return undefined

    let ignore = false
    const timer = setTimeout(() => {
      const params = new URLSearchParams()
      if (userQuery.trim()) params.set('q', userQuery.trim())
      if (roleFilter) params.set('role', roleFilter)
      if (statusFilter !== 'all') params.set('status', statusFilter)

      api.get(`/admin/users${params.toString() ? `?${params}` : ''}`)
        .then(({ data }) => {
          if (!ignore) {
            setUsers(data)
            loadedRef.current.add('users')
          }
        })
        .catch((failure) => {
          if (!ignore) setError(failure.message)
        })
    }, userQuery ? 300 : 0)

    return () => {
      ignore = true
      clearTimeout(timer)
    }
  }, [activeTab, userQuery, roleFilter, statusFilter])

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
      await Promise.all([refreshOverview(), refreshUsers(), refreshIfLoaded('logs', refreshLogs)])
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const handleForceReset = async (u) => {
    try {
      const { message } = await api.post(`/admin/users/${u.id}/force-password-reset`)
      notify(message, 'info')
      await refreshIfLoaded('logs', refreshLogs)
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const handleRevokeUserSanction = async (sanctionId) => {
    try {
      const { message } = await api.delete(`/admin/user-sanctions/${sanctionId}`)
      notify(message, 'success')
      await Promise.all([
        refreshOverview(),
        refreshUsers(),
        refreshIfLoaded('messages', refreshMessages),
        refreshIfLoaded('logs', refreshLogs),
      ])
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const handleRevokeClubSanction = async (sanctionId) => {
    try {
      const { message } = await api.delete(`/admin/club-sanctions/${sanctionId}`)
      notify(message, 'success')
      await Promise.all([
        refreshOverview(),
        refreshClubs(),
        refreshIfLoaded('messages', refreshMessages),
        refreshIfLoaded('logs', refreshLogs),
      ])
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const kpis = overview?.kpis

  return (
    <>
      <div className="dash-page">
        <main className="account container">
          <div className="dash-top">
            <div>
              <h1>{t('Centre d’administration')}</h1>
              <p className="dash-scope">
                <span className="scope-pill">{t('Direction & Administration ENSET')}</span>
                <span>{t('Contrôle des comptes, gouvernance des clubs, messagerie officielle et journal d’audit.')}</span>
              </p>
            </div>
          </div>

          {error && <div className="dash-section"><Alert>{error}</Alert></div>}

          {kpis && (
            <section className="admin-kpis" aria-label={t('Indicateurs d’administration')}>
              <div className="admin-kpi">
                <span>{t('Comptes inscrits')}</span>
                <strong>{kpis.users_total}</strong>
                <small>{t('{users_unverified} en attente de confirmation', { users_unverified: kpis.users_unverified })}</small>
              </div>
              <div className={`admin-kpi${kpis.users_suspended > 0 ? ' is-alert' : ''}`}>
                <span>{t('Comptes suspendus')}</span>
                <strong>{kpis.users_suspended}</strong>
                <small>{t('Accès bloqué')}</small>
              </div>
              <div className={`admin-kpi${kpis.users_restricted > 0 ? ' is-warn' : ''}`}>
                <span>{t('Comptes restreints')}</span>
                <strong>{kpis.users_restricted}</strong>
                <small>{t('Restrictions ciblées')}</small>
              </div>
              <div className={`admin-kpi${kpis.clubs_sanctioned > 0 ? ' is-warn' : ''}`}>
                <span>{t('Clubs sanctionnés')}</span>
                <strong>{kpis.clubs_sanctioned}</strong>
                <small>{t('Suspendus ou restreints')}</small>
              </div>
              <div className="admin-kpi">
                <span>{t('Communications envoyées')}</span>
                <strong>{kpis.messages_sent}</strong>
                <small>{t('E-mail + messagerie interne')}</small>
              </div>
            </section>
          )}

          <nav className="admin-tabs" role="tablist" aria-label={t('Sections d’administration')}>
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
                <span>{t(label)}</span>
              </button>
            ))}
          </nav>

          {loading && !overview ? (
            <div className="panel dash-section"><p className="chart-empty">{t('Chargement du centre d’administration…')}</p></div>
          ) : (
            <div className="dash-section">
              {activeTab === 'users' && (
                <section className="panel" aria-label={t('Gestion des utilisateurs')}>
                  <div className="admin-filter-bar">
                    <div className="dash-search">
                      <Search size={16} aria-hidden="true" />
                      <input
                        type="search"
                        value={userQuery}
                        onChange={(e) => setUserQuery(e.target.value)}
                        placeholder={t('Rechercher par nom, e-mail ou Apogée…')}
                        aria-label={t('Rechercher un utilisateur')}
                      />
                    </div>
                    <select
                      className="admin-select"
                      value={roleFilter}
                      onChange={(e) => setRoleFilter(e.target.value)}
                      aria-label={t('Filtrer par rôle')}
                    >
                      <option value="">{t('Tous les rôles')}</option>
                      {Object.entries(ROLE_LABELS).map(([key, label]) => (
                        <option key={key} value={key}>{t(label)}</option>
                      ))}
                    </select>
                    <select
                      className="admin-select"
                      value={statusFilter}
                      onChange={(e) => setStatusFilter(e.target.value)}
                      aria-label={t('Filtrer par statut')}
                    >
                      <option value="all">{t('Tous les statuts')}</option>
                      <option value="active">{t('Actifs')}</option>
                      <option value="suspended">{t('Suspendus')}</option>
                      <option value="restricted">{t('Restreints')}</option>
                      <option value="unverified">{t('E-mail non confirmé')}</option>
                    </select>
                    <button type="button" className="button button-primary button-sm" onClick={() => openComposerFor('all')}>
                      <Send size={15} aria-hidden="true" />{' '}{t('Diffuser à tous')}
                    </button>
                  </div>

                  <div className="admin-table-wrap">
                    <table className="admin-table">
                      <thead>
                        <tr>
                          <th>{t('Utilisateur')}</th>
                          <th>{t('Rôle')}</th>
                          <th>{t('Statut & mesures actives')}</th>
                          <th className="num">{t('Actions')}</th>
                        </tr>
                      </thead>
                      <tbody>
                        {users.length === 0 ? (
                          <tr><td colSpan="4" className="chart-empty">{t('Aucun utilisateur ne correspond à ces critères.')}</td></tr>
                        ) : users.map((u) => (
                          <tr key={u.id}>
                            <td>
                              <p className="admin-cell-title">{u.prenom} {u.nom}</p>
                              <p className="admin-cell-sub">
                                {u.email}
                                {u.apogee ? ` · ${t('Apogée')} ${u.apogee}` : ''}
                                {u.niveau ? ` · ${t(u.niveau)}` : ''}
                              </p>
                            </td>
                            <td>
                              <span className="badge badge-neutral">{t(ROLE_LABELS[u.role] ?? u.role)}</span>
                              {!u.email_verified && <span className="badge badge-warn">{t('Non confirmé')}</span>}
                            </td>
                            <td>
                              {u.sanctions.length === 0 ? (
                                <span className="badge badge-success">{t('Actif')}</span>
                              ) : (
                                <div className="sanction-chips">
                                  {u.sanctions.map((s) => (
                                    <div key={s.id} className="sanction-pill">
                                      <span className={`badge ${s.type === 'suspension' ? 'badge-error' : 'badge-warn'}`}>
                                        {t(s.type === 'suspension' ? 'Suspendu' : 'Restreint')}{' '}
                                        {s.permanent ? t('(permanent)') : t('jusqu’au {date}', { date: formatDateTime(s.expires_at) })}
                                      </span>
                                      <small>{s.reason}</small>
                                      {s.capabilities.length > 0 && (
                                        <small className="sanction-caps">
                                          {t('Restrictions : {v2}', { v2: s.capabilities.join(', ') })}
                                        </small>
                                      )}
                                      <button
                                        type="button"
                                        className="link-button"
                                        onClick={() => handleRevokeUserSanction(s.id)}
                                      >
                                        <RotateCcw size={13} aria-hidden="true" />{' '}{t('Lever la mesure')}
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
                                  title={t('Envoyer un e-mail et un message interne')}
                                >
                                  <Mail size={15} aria-hidden="true" />{' '}{t('Contacter')}
                                </button>
                                {u.role === 'etudiant' && (
                                  <button
                                    type="button"
                                    className="button button-quiet button-sm"
                                    onClick={() => setNiveauModal(u)}
                                    title={t('Modifier le niveau étudiant')}
                                  >
                                    <GraduationCap size={15} aria-hidden="true" />{' '}{t('Niveau')}
                                  </button>
                                )}
                                {!u.email_verified && (
                                  <button
                                    type="button"
                                    className="button button-outline button-sm"
                                    onClick={() => handleVerifyEmail(u)}
                                  >
                                    <CheckCircle2 size={15} aria-hidden="true" />{' '}{t('Vérifier')}
                                  </button>
                                )}
                                {!u.is_demo && (
                                  <button
                                    type="button"
                                    className="button button-quiet button-sm"
                                    onClick={() => handleForceReset(u)}
                                    title={t('Envoyer un lien de réinitialisation (15 min)')}
                                  >
                                    <KeyRound size={15} aria-hidden="true" />{' '}{t('MDP')}
                                  </button>
                                )}
                                {u.role !== 'administration' && (
                                  <button
                                    type="button"
                                    className="button button-danger-outline button-sm"
                                    onClick={() => setSanctionModal({ kind: 'user', target: u })}
                                  >
                                    <Ban size={15} aria-hidden="true" />{' '}{t('Sanctionner')}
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
                <section className="panel" aria-label={t('Gouvernance des clubs')}>
                  <header className="panel-header panel-header-row">
                    <div>
                      <h2>{t('Clubs et mesures de gouvernance')}</h2>
                      <p>{t('Seule l’administration crée les clubs, affecte les marraines/parrains et attribue les rôles du bureau. Suspendez ou restreignez un club si nécessaire.')}</p>
                    </div>
                    <button type="button" className="button button-primary button-sm" onClick={() => setCreatingClub(true)}>
                      <Plus size={16} aria-hidden="true" />{' '}{t('Créer un club')}
                    </button>
                  </header>
                  <div className="admin-table-wrap">
                    <table className="admin-table">
                      <thead>
                        <tr>
                          <th>{t('Club')}</th>
                          <th>{t('Parrain & activité')}</th>
                          <th>{t('Statut & mesures')}</th>
                          <th className="num">{t('Actions')}</th>
                        </tr>
                      </thead>
                      <tbody>
                        {clubs.length === 0 ? (
                          <tr><td colSpan="4" className="chart-empty">{t('Aucun club enregistré.')}</td></tr>
                        ) : clubs.map((club) => (
                          <tr key={club.id}>
                            <td>
                              <p className="admin-cell-title">{club.nom}</p>
                              <p className="admin-cell-sub">{t(club.categorie ?? 'Club')} {club.email_club ? `· ${club.email_club}` : ''}</p>
                            </td>
                            <td>
                              <p className="admin-cell-title">{club.parrain ?? t('Sans parrain')}</p>
                              <p className="admin-cell-sub">{tn(club.membres, '{count} membre', '{count} membres')} · {tn(club.activites, '{count} activité', '{count} activités')}</p>
                            </td>
                            <td>
                              {club.sanctions.length === 0 ? (
                                <span className="badge badge-success">{t('Actif')}</span>
                              ) : (
                                <div className="sanction-chips">
                                  {club.sanctions.map((s) => (
                                    <div key={s.id} className="sanction-pill">
                                      <span className={`badge ${s.type === 'suspension' ? 'badge-error' : 'badge-warn'}`}>
                                        {t(s.type === 'suspension' ? 'Club suspendu' : 'Club restreint')}{' '}
                                        {s.permanent ? t('(permanent)') : t('jusqu’au {date}', { date: formatDateTime(s.expires_at) })}
                                      </span>
                                      <small>{s.reason}</small>
                                      {s.capabilities.length > 0 && (
                                        <small className="sanction-caps">{t('Restrictions : {v2}', { v2: s.capabilities.join(', ') })}</small>
                                      )}
                                      <button
                                        type="button"
                                        className="link-button"
                                        onClick={() => handleRevokeClubSanction(s.id)}
                                      >
                                        <RotateCcw size={13} aria-hidden="true" />{' '}{t('Lever la mesure')}
                                      </button>
                                    </div>
                                  ))}
                                </div>
                              )}
                            </td>
                            <td className="num">
                              <div className="row-actions">
                                <Link to={`/clubs/${club.id}`} className="button button-outline button-sm">
                                  {t('Gérer')}
                                </Link>
                                <button
                                  type="button"
                                  className="button button-quiet button-sm"
                                  onClick={() => openComposerFor('club', club.id)}
                                >
                                  <Mail size={15} aria-hidden="true" />{' '}{t('Contacter')}
                                </button>
                                <button
                                  type="button"
                                  className="button button-danger-outline button-sm"
                                  onClick={() => setSanctionModal({ kind: 'club', target: club })}
                                >
                                  <ShieldAlert size={15} aria-hidden="true" />{' '}{t('Sanctionner')}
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
                      await Promise.all([refreshOverview(), refreshMessages(), refreshIfLoaded('logs', refreshLogs)])
                    }}
                  />

                  <section className="panel" aria-label={t('Historique des communications')}>
                    <header className="panel-header">
                      <h2>{t('Historique des envois')}</h2>
                      <p>{t('Suivi des messages déposés dans l’application et transmis par e-mail.')}</p>
                    </header>
                    {messages.length === 0 ? (
                      <p className="chart-empty">{t('Aucune communication envoyée pour le moment.')}</p>
                    ) : (
                      <ul className="item-list">
                        {messages.map((m) => (
                          <li key={m.id} className="item">
                            <div className="item-body">
                              <div className="details-row-head">
                                <p className="item-title">{m.subject}</p>
                                <span className="badge badge-neutral">{t('{read_count} / {recipients_count} lus', { read_count: m.read_count, recipients_count: m.recipients_count })}</span>
                              </div>
                              <p className="item-meta">
                                <span><strong>{t('Expéditeur :')}</strong> {m.sender_name}</span>
                                <span><strong>{t('Cible :')}</strong> {m.audience_label}</span>
                                <span>{formatDateTime(m.created_at)}</span>
                              </p>
                              <p className="item-comment">{m.body.slice(0, 160)}{m.body.length > 160 ? '…' : ''}</p>
                              <AttachmentGallery attachments={m.attachments} onPreview={setPreviewImage} />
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

                  <section className="panel" aria-label={t('Journal d’audit administratif')}>
                    <header className="panel-header">
                      <h2>{t('Journal d’audit')}</h2>
                      <p>{t('Historique immuable des décisions et actions de l’administration.')}</p>
                    </header>
                    {logs.length === 0 ? (
                      <p className="chart-empty">{t('Aucune entrée enregistrée pour le moment.')}</p>
                    ) : (
                      <ul className="item-list">
                        {logs.map((log) => (
                          <li key={log.id} className="item">
                            <div className="item-body">
                              <div className="details-row-head">
                                <p className="item-title">{t(ACTION_LABELS[log.action] ?? log.action)}</p>
                                {log.target_label && <span className="badge badge-neutral">{log.target_label}</span>}
                              </div>
                              <p className="item-meta">
                                <span>{t('Par {actor}', { actor: log.actor })}</span>
                                <span>{formatDateTime(log.created_at)}</span>
                                {log.ip_address && <span>{t('IP {ip_address}', { ip_address: log.ip_address })}</span>}
                              </p>
                              {log.metadata?.reason && <p className="item-comment">{t('Motif : {reason}', { reason: log.metadata.reason })}</p>}
                            </div>
                          </li>
                        ))}
                      </ul>
                    )}
                  </section>
                </div>
              )}

              {activeTab === 'roster' && (
                <RosterPanel
                  onChanged={async () => {
                    await Promise.all([
                      refreshOverview(),
                      refreshIfLoaded('users', refreshUsers),
                      refreshIfLoaded('logs', refreshLogs),
                    ])
                  }}
                />
              )}

              {activeTab === 'reports' && (
                <section className="panel" aria-label={t('Comptes rendus d’activités')}>
                  <div className="panel-header-row">
                    <div>
                      <h2>{t('Comptes rendus reçus ({count})', { count: reports.length })}</h2>
                      <p className="panel-sub">{t('Bilans et listes des étudiants présents transmis par les présidents de clubs après chaque activité.')}</p>
                    </div>
                    <button type="button" className="button button-outline button-sm" onClick={refreshReports}>
                      {t('Actualiser')}
                    </button>
                  </div>
                  {reports.length === 0 ? (
                    <p className="chart-empty">{t('Aucun compte rendu transmis pour le moment.')}</p>
                  ) : (
                    <ul className="item-list">
                      {reports.map((rep) => (
                        <li key={rep.id} className="item-row">
                          <div>
                            <strong>{rep.activite_nom}</strong>
                            <p className="item-meta">
                              {rep.organisateur}
                              {rep.date_activite ? ` · ${formatDate(rep.date_activite)}` : ''}
                              {rep.submitted_by ? ` · ${t('Par')} ${rep.submitted_by}` : ''}
                            </p>
                            <p className="item-comment">
                              <bdi>{rep.pdf_name}</bdi> ({formatFileSize(rep.pdf_size)}) · <bdi>{rep.excel_name}</bdi> ({formatFileSize(rep.excel_size)})
                            </p>
                            {rep.notes && (
                              <p className="item-comment">{rep.notes.slice(0, 140)}{rep.notes.length > 140 ? '…' : ''}</p>
                            )}
                          </div>
                          <button type="button" className="button button-outline button-sm" onClick={() => setSelectedReport(rep)}>
                            {t('Consulter')}
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}
                </section>
              )}
            </div>
          )}
        </main>
      </div>

      {selectedReport && (
        <Modal
          title={selectedReport.activite_nom}
          description={`${selectedReport.organisateur}${selectedReport.date_activite ? ` · ${formatDate(selectedReport.date_activite)}` : ''}`}
          onClose={() => setSelectedReport(null)}
        >
          <div className="modal-form cr-view">
            <div className="cr-meta">
              <span className="badge badge-success">
                <CheckCircle2 size={14} aria-hidden="true" />{' '}{t('Envoyé à l’administration')}
              </span>
              {selectedReport.submitted_at && <small>{formatDateTime(selectedReport.submitted_at)}</small>}
              {selectedReport.submitted_by && <small>{t('Par')} : {selectedReport.submitted_by}</small>}
              {selectedReport.actual_cost != null && <small>{t('Coût réel')} : {formatMoney(selectedReport.actual_cost)}</small>}
            </div>
            <section className="cr-block">
              <h3>{t('Fichiers transmis')}</h3>
              <ul className="cr-file-list">
                <li className="cr-file-card">
                  <div className="cr-file-meta">
                    <FileText size={20} aria-hidden="true" />
                    <div>
                      <strong>{t('Compte rendu (PDF)')}</strong>
                      <small><bdi>{selectedReport.pdf_name}</bdi> · {formatFileSize(selectedReport.pdf_size)}</small>
                    </div>
                  </div>
                  <a href={selectedReport.pdf_url} download className="button button-outline button-sm">
                    <Download size={15} aria-hidden="true" />{' '}{t('Télécharger le PDF')}
                  </a>
                </li>
                <li className="cr-file-card">
                  <div className="cr-file-meta">
                    <FileSpreadsheet size={20} aria-hidden="true" />
                    <div>
                      <strong>{t('Liste des présents (Excel)')}</strong>
                      <small><bdi>{selectedReport.excel_name}</bdi> · {formatFileSize(selectedReport.excel_size)}</small>
                    </div>
                  </div>
                  <a href={selectedReport.excel_url} download className="button button-outline button-sm">
                    <Download size={15} aria-hidden="true" />{' '}{t('Télécharger Excel')}
                  </a>
                </li>
              </ul>
            </section>
            {selectedReport.notes && (
              <section className="cr-block">
                <h3>{t('Remarque complémentaire')}</h3>
                <p dir="auto" className="cr-text">{selectedReport.notes}</p>
              </section>
            )}
          </div>
        </Modal>
      )}

      {sanctionModal && (
        <SanctionModal
          kind={sanctionModal.kind}
          target={sanctionModal.target}
          capabilities={sanctionModal.kind === 'user' ? (overview?.user_capabilities ?? []) : (overview?.club_capabilities ?? [])}
          onClose={() => setSanctionModal(null)}
          onSaved={async (msg) => {
            setSanctionModal(null)
            notify(msg, 'success')
            await Promise.all([
              refreshOverview(),
              refreshIfLoaded('users', refreshUsers),
              refreshIfLoaded('clubs', refreshClubs),
              refreshIfLoaded('messages', refreshMessages),
              refreshIfLoaded('logs', refreshLogs),
            ])
          }}
        />
      )}
      {creatingClub && (
        <ClubForm
          sponsors={sponsors}
          onClose={() => setCreatingClub(false)}
          onSaved={async (res) => {
            setCreatingClub(false)
            notify(res.message, 'success')
            await Promise.all([refreshClubs(), refreshIfLoaded('logs', refreshLogs)])
            if (res.id) navigate(`/clubs/${res.id}`)
          }}
        />
      )}

      {niveauModal && (
        <NiveauModal
          user={niveauModal}
          onClose={() => setNiveauModal(null)}
          onSaved={async (msg) => {
            setNiveauModal(null)
            notify(msg, 'success')
            await Promise.all([refreshUsers(), refreshIfLoaded('logs', refreshLogs)])
          }}
        />
      )}

      <ImageLightbox attachment={previewImage} onClose={() => setPreviewImage(null)} />
    </>
  )
}

function NiveauModal({ user, onClose, onSaved }) {
  const [niveau, setNiveau] = useState(user.niveau ?? '')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    if (!niveau) {
      setError(t('Choisissez un niveau.'))
      return
    }
    setPending(true)
    setError(null)
    try {
      const { message } = await api.put(`/admin/users/${user.id}/niveau`, { niveau })
      await onSaved(message)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <Modal
      title={t('Modifier le niveau — {nom}', { nom: `${user.prenom} ${user.nom}` })}
      description={t('Seule l’administration peut modifier le niveau d’un étudiant.')}
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>
        <SelectField
          label={t('Niveau')}
          placeholder={t('Choisir')}
          groups={NIVEAUX_GROUPS}
          value={niveau}
          onChange={(e) => setNiveau(e.target.value)}
        />
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending || !niveau}>
            {pending ? t('Enregistrement…') : t('Enregistrer')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}

function RosterPanel({ onChanged }) {
  const { notify } = useToast()
  const [rows, setRows] = useState([])
  const [summary, setSummary] = useState(null)
  const [query, setQuery] = useState('')
  const [status, setStatus] = useState('all')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const [file, setFile] = useState(null)
  const [replaceUnregistered, setReplaceUnregistered] = useState(false)
  const [importing, setImporting] = useState(false)
  const [importResult, setImportResult] = useState(null)
  const [warnings, setWarnings] = useState([])
  const fileRef = useRef(null)

  const [entryModal, setEntryModal] = useState(false)

  const load = useCallback(async () => {
    const params = new URLSearchParams()
    if (query.trim()) params.set('q', query.trim())
    if (status !== 'all') params.set('status', status)
    const res = await api.get(`/admin/roster${params.toString() ? `?${params}` : ''}`)
    setRows(res.data)
    setSummary(res.summary)
    setError(null)
  }, [query, status])

  useEffect(() => {
    let ignore = false
    const timer = setTimeout(() => {
      const params = new URLSearchParams()
      if (query.trim()) params.set('q', query.trim())
      if (status !== 'all') params.set('status', status)
      api.get(`/admin/roster${params.toString() ? `?${params}` : ''}`)
        .then((res) => {
          if (!ignore) {
            setRows(res.data)
            setSummary(res.summary)
            setError(null)
          }
        })
        .catch((failure) => {
          if (!ignore) setError(failure.message)
        })
        .finally(() => {
          if (!ignore) setLoading(false)
        })
    }, query ? 250 : 0)

    return () => {
      ignore = true
      clearTimeout(timer)
    }
  }, [query, status])

  const handleImport = async (event) => {
    event.preventDefault()
    if (!file || importing) return
    setImporting(true)
    setError(null)
    setImportResult(null)
    setWarnings([])
    try {
      const formData = new FormData()
      formData.append('file', file)
      formData.append('replace_unregistered', replaceUnregistered ? '1' : '0')
      const res = await api.post('/admin/roster/import', formData)
      setImportResult(res.message)
      setWarnings(res.warnings ?? [])
      setFile(null)
      if (fileRef.current) fileRef.current.value = ''
      notify(res.message, 'success')
      await Promise.all([load(), onChanged()])
    } catch (failure) {
      setError(failure.message)
    } finally {
      setImporting(false)
    }
  }

  const handleDelete = async (row) => {
    try {
      const res = await api.delete(`/admin/roster/${row.id}`)
      notify(res.message, 'info')
      await Promise.all([load(), onChanged()])
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  return (
    <div className="stack">
      <section className="panel" aria-label={t('Importer la liste officielle de la scolarité')}>
        <header className="panel-header panel-header-row">
          <div>
            <h2>{t('Liste officielle de la scolarité')}</h2>
            <p>{t('Importez la liste annuelle des étudiants inscrits (CSV ou .xlsx : colonnes email, apogee, niveau). À l’inscription, les étudiants ne saisissent ni leur Apogée ni leur niveau : ils sont attribués automatiquement.')}</p>
          </div>
          <div className="row-actions">
            <a href="/api/admin/roster/template" download className="button button-outline button-sm">
              <Download size={15} aria-hidden="true" />{' '}{t('Modèle CSV')}
            </a>
            <button type="button" className="button button-primary button-sm" onClick={() => setEntryModal(true)}>
              <Plus size={15} aria-hidden="true" />{' '}{t('Ajouter un étudiant')}
            </button>
          </div>
        </header>

        {summary && (
          <div className="modal-pill-row">
            <span className="badge badge-neutral">{t('{count} inscrits sur la liste', { count: summary.total })}</span>
            <span className="badge badge-success">{t('{count} comptes créés', { count: summary.registered })}</span>
            <span className="badge badge-warn">{t('{count} en attente d’inscription', { count: summary.pending })}</span>
          </div>
        )}

        <form className="modal-form" onSubmit={handleImport} noValidate>
          <Alert>{error}</Alert>
          {importResult && <Alert tone="success">{importResult}</Alert>}
          {warnings.length > 0 && (
            <Alert>
              {t('Attention : les étudiants suivants ont été passés en dernière année alors qu’ils siègent dans un bureau actif — retirez-les du bureau :')}{' '}
              {warnings.map((w) => `${w.name} (${w.niveau} · ${w.bureaux.join(', ')})`).join(' ; ')}
            </Alert>
          )}
          <div className="cr-file-drop">
            <div className="cr-file-head">
              <span className="cr-file-title">
                <FileSpreadsheet size={16} aria-hidden="true" />
                {t('Fichier de la scolarité (CSV ou .xlsx, 2 Mo max)')}
              </span>
            </div>
            <input
              ref={fileRef}
              type="file"
              accept=".csv,.xlsx"
              onChange={(event) => setFile(event.target.files?.[0] ?? null)}
              disabled={importing}
              aria-label={t('Fichier CSV ou Excel de la scolarité')}
            />
          </div>
          <label className="checkbox">
            <input
              type="checkbox"
              checked={replaceUnregistered}
              onChange={(event) => setReplaceUnregistered(event.target.checked)}
              disabled={importing}
            />
            <span>{t('Retirer les entrées non inscrites absentes du nouveau fichier')}</span>
          </label>
          <div className="form-actions">
            <button type="submit" className="button button-primary" disabled={!file || importing}>
              <Upload size={16} aria-hidden="true" />{' '}
              {importing ? t('Import en cours…') : t('Importer la liste')}
            </button>
          </div>
        </form>
      </section>

      <section className="panel" aria-label={t('Étudiants de la liste officielle')}>
        <div className="admin-filter-bar">
          <div className="dash-search">
            <Search size={16} aria-hidden="true" />
            <input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder={t('Rechercher par e-mail ou Apogée…')}
              aria-label={t('Rechercher dans la liste officielle')}
            />
          </div>
          <select
            className="admin-select"
            value={status}
            onChange={(e) => setStatus(e.target.value)}
            aria-label={t('Filtrer par statut d’inscription')}
          >
            <option value="all">{t('Tous les statuts')}</option>
            <option value="registered">{t('Compte créé')}</option>
            <option value="pending">{t('En attente')}</option>
          </select>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr>
                <th>{t('Étudiant')}</th>
                <th>{t('Apogée')}</th>
                <th>{t('Niveau')}</th>
                <th>{t('Statut')}</th>
                <th className="num">{t('Actions')}</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan="5" className="chart-empty">{t('Chargement…')}</td></tr>
              ) : rows.length === 0 ? (
                <tr><td colSpan="5" className="chart-empty">{t('Aucune entrée trouvée dans la liste officielle.')}</td></tr>
              ) : rows.map((row) => (
                <tr key={row.id}>
                  <td>
                    <p className="admin-cell-title">{row.prenom && row.nom ? `${row.prenom} ${row.nom}` : row.email}</p>
                    <p className="admin-cell-sub">{row.email}</p>
                  </td>
                  <td>{row.apogee}</td>
                  <td><span className="badge badge-neutral">{row.niveau}</span></td>
                  <td>
                    <span className={`badge ${row.registered ? 'badge-success' : 'badge-warn'}`}>
                      {row.registered ? t('Compte créé') : t('En attente')}
                    </span>
                  </td>
                  <td className="num">
                    <button
                      type="button"
                      className="button button-quiet button-sm"
                      onClick={() => handleDelete(row)}
                      aria-label={t('Supprimer {email}', { email: row.email })}
                    >
                      <Trash2 size={15} aria-hidden="true" />{' '}{t('Supprimer')}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      {entryModal && (
        <RosterEntryModal
          onClose={() => setEntryModal(false)}
          onSaved={async (res) => {
            setEntryModal(false)
            notify(res.message, 'success')
            setWarnings(res.warnings ?? [])
            await Promise.all([load(), onChanged()])
          }}
        />
      )}
    </div>
  )
}

function RosterEntryModal({ onClose, onSaved }) {
  const [email, setEmail] = useState('')
  const [apogee, setApogee] = useState('')
  const [niveau, setNiveau] = useState('')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    setPending(true)
    setError(null)
    try {
      const res = await api.post('/admin/roster', { email: email.trim(), apogee: apogee.trim(), niveau })
      await onSaved(res)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <Modal
      title={t('Ajouter ou mettre à jour un étudiant')}
      description={t('L’étudiant pourra ensuite s’inscrire avec cette adresse e-mail ; son Apogée et son niveau seront remplis automatiquement.')}
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="roster-email">{t('Adresse e-mail étudiante')}</label>
          <input
            id="roster-email"
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="prenom.nom-etu@etu.univh2c.ma"
            maxLength={150}
            required
          />
        </div>
        <div className="field">
          <label htmlFor="roster-apogee">{t('Numéro Apogée')}</label>
          <input
            id="roster-apogee"
            type="text"
            inputMode="numeric"
            value={apogee}
            onChange={(e) => setApogee(e.target.value)}
            maxLength={10}
            required
          />
        </div>
        <SelectField
          label={t('Niveau')}
          placeholder={t('Choisir')}
          groups={NIVEAUX_GROUPS}
          value={niveau}
          onChange={(e) => setNiveau(e.target.value)}
        />
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending || !email.trim() || !apogee.trim() || !niveau}>
            {pending ? t('Enregistrement…') : t('Enregistrer')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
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
      setError(t('Indiquez un motif administratif clair (au moins 5 caractères).'))
      return
    }
    if (type === 'restriction' && selectedCaps.length === 0) {
      setError(t('Sélectionnez au moins une action à restreindre.'))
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
      title={t(kind === 'user' ? 'Mesure sur le compte — {nom}' : 'Mesure sur le club — {nom}', { nom: label })}
      description={t('L’utilisateur (ou le bureau du club) sera automatiquement notifié par e-mail et dans la messagerie interne.')}
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>

        <div className="field">
          <label htmlFor="sanction-type">{t('Type de mesure')}</label>
          <select id="sanction-type" value={type} onChange={(e) => setType(e.target.value)}>
            <option value="suspension">{t('Suspension complète (accès bloqué)')}</option>
            <option value="restriction">{t('Restriction ciblée (interdire certaines actions)')}</option>
          </select>
        </div>

        {type === 'restriction' && (
          <fieldset className="cap-fieldset">
            <legend>{t('Actions interdites')}</legend>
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
          <label htmlFor="sanction-duration">{t('Durée')}</label>
          <select id="sanction-duration" value={duration} onChange={(e) => setDuration(e.target.value)}>
            {DURATIONS.map((d) => <option key={d.id} value={d.id}>{t(d.label)}</option>)}
          </select>
        </div>

        <div className="field">
          <label htmlFor="sanction-reason">{t('Motif officiel')}</label>
          <textarea
            id="sanction-reason"
            rows="3"
            maxLength={1000}
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder={t('Ex. Non-respect du règlement intérieur des clubs lors de l’événement…')}
          />
        </div>

        <div className="modal-actions">
          <button type="submit" className="button button-danger button-wide" disabled={pending}>
            {t(pending ? 'Application en cours…' : 'Confirmer la mesure')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}

function MessageComposer({ draft, setDraft, presets, users, clubs, onSent }) {
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)
  const [attachments, setAttachments] = useState([])
  const fileInputRef = useRef(null)
  const attachmentsRef = useRef([])

  useEffect(() => {
    attachmentsRef.current = attachments
  }, [attachments])

  useEffect(() => () => {
    revokeAttachmentEntries(attachmentsRef.current)
  }, [])

  const update = (key, value) => setDraft((prev) => ({ ...prev, [key]: value }))

  const handlePickAttachments = (event) => {
    const { entries, error: fileError } = mergeAttachmentEntries(attachments, event.target.files)
    event.target.value = ''
    if (fileError) {
      setError(fileError)
      return
    }
    setError(null)
    setAttachments(entries)
  }

  const handleRemoveAttachment = (entryId) => {
    setAttachments((prev) => {
      const removed = prev.filter((item) => item.id === entryId)
      revokeAttachmentEntries(removed)
      return prev.filter((item) => item.id !== entryId)
    })
  }

  const submit = async (event) => {
    event.preventDefault()
    setPending(true)
    setError(null)
    try {
      let payload
      if (attachments.length > 0) {
        payload = new FormData()
        payload.append('audience_type', draft.audience_type)
        if (draft.audience_type !== 'all' && draft.audience_target) {
          payload.append('audience_target', draft.audience_target)
        }
        payload.append('sender_name', draft.sender_name)
        payload.append('category', draft.category)
        payload.append('subject', draft.subject)
        payload.append('body', draft.body)
        for (const entry of attachments) {
          payload.append('attachments[]', entry.file)
        }
      } else {
        payload = {
          ...draft,
          audience_target: draft.audience_type === 'all' ? null : draft.audience_target,
        }
      }
      const { message } = await api.post('/admin/messages', payload)
      setDraft((prev) => ({ ...prev, subject: '', body: '' }))
      revokeAttachmentEntries(attachments)
      setAttachments([])
      await onSent(message)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <section className="panel" aria-label={t('Envoyer une communication officielle')}>
      <header className="panel-header">
        <h2>{t('Nouvelle communication officielle')}</h2>
        <p>{t('Envoi synchronisé : chaque envoi crée automatiquement un message dans l’application et transmet une copie par e-mail.')}</p>
      </header>

      <div className="info-banner" style={{ marginTop: '1rem' }}>
        <ShieldCheck size={17} aria-hidden="true" />
        <span>{t('Double canal garanti :')} <strong>{t('E-mail officiel ⇔ Messagerie de l’application')}</strong>.</span>
      </div>

      <form onSubmit={submit} noValidate>
        <Alert>{error}</Alert>

        <div className="form-grid">
          <div className="field">
            <label htmlFor="msg-audience">{t('Destinataires')}</label>
            <select
              id="msg-audience"
              value={draft.audience_type}
              onChange={(e) => setDraft((prev) => ({ ...prev, audience_type: e.target.value, audience_target: '' }))}
            >
              <option value="all">{t('Tous les utilisateurs')}</option>
              <option value="role">{t('Par rôle')}</option>
              <option value="club">{t('Membres d’un club')}</option>
              <option value="user">{t('Un utilisateur spécifique')}</option>
            </select>
          </div>

          <div className="field">
            <label htmlFor="msg-category">{t('Catégorie')}</label>
            <select id="msg-category" value={draft.category} onChange={(e) => update('category', e.target.value)}>
              <option value="officiel">{t('Officiel')}</option>
              <option value="information">{t('Information')}</option>
              <option value="important">{t('Important')}</option>
              <option value="avertissement">{t('Avertissement')}</option>
            </select>
          </div>
        </div>

        {draft.audience_type === 'role' && (
          <div className="field">
            <label htmlFor="msg-role-target">{t('Rôle cible')}</label>
            <select id="msg-role-target" value={draft.audience_target} onChange={(e) => update('audience_target', e.target.value)}>
              <option value="">{t('Choisir un rôle…')}</option>
              {Object.entries(ROLE_LABELS).map(([key, label]) => (
                <option key={key} value={key}>{t(label)}</option>
              ))}
            </select>
          </div>
        )}

        {draft.audience_type === 'club' && (
          <div className="field">
            <label htmlFor="msg-club-target">{t('Club cible')}</label>
            <select id="msg-club-target" value={draft.audience_target} onChange={(e) => update('audience_target', e.target.value)}>
              <option value="">{t('Choisir un club…')}</option>
              {clubs.map((c) => (
                <option key={c.id} value={String(c.id)}>{c.nom} ({tn(c.membres, '{count} membre', '{count} membres')})</option>
              ))}
            </select>
          </div>
        )}

        {draft.audience_type === 'user' && (
          <div className="field">
            <label htmlFor="msg-user-target">{t('Utilisateur cible')}</label>
            <select id="msg-user-target" value={draft.audience_target} onChange={(e) => update('audience_target', e.target.value)}>
              <option value="">{t('Choisir un utilisateur…')}</option>
              {users.map((u) => (
                <option key={u.id} value={u.id}>{u.prenom} {u.nom} ({u.email})</option>
              ))}
            </select>
          </div>
        )}

        <div className="field">
          <label htmlFor="msg-sender">{t('Nom professionnel de l’expéditeur')}</label>
          <input
            id="msg-sender"
            type="text"
            list="sender-presets"
            maxLength={120}
            value={draft.sender_name}
            onChange={(e) => update('sender_name', e.target.value)}
            placeholder={t('Ex. Direction de l’ENSET Mohammedia')}
          />
          <datalist id="sender-presets">
            {presets.map((preset) => <option key={preset} value={preset} />)}
          </datalist>
        </div>

        <div className="field">
          <label htmlFor="msg-subject">{t('Objet')}</label>
          <input
            id="msg-subject"
            type="text"
            maxLength={180}
            value={draft.subject}
            onChange={(e) => update('subject', e.target.value)}
            placeholder={t('Ex. Calendrier de clôture des activités du semestre')}
          />
        </div>

        <div className="field">
          <label htmlFor="msg-body">{t('Message')}</label>
          <textarea
            id="msg-body"
            rows="6"
            maxLength={5000}
            value={draft.body}
            onChange={(e) => update('body', e.target.value)}
            placeholder={t('Rédigez votre communication officielle…')}
          />
        </div>

        <div className="field">
          <label htmlFor="msg-attachments">{t('Pièces jointes et images')} <span className="optional">{t('(facultatif)')}</span></label>
          <input
            ref={fileInputRef}
            id="msg-attachments"
            type="file"
            multiple
            accept={ACCEPT_ATTACHMENTS}
            hidden
            onChange={handlePickAttachments}
            disabled={pending || attachments.length >= MAX_ATTACHMENTS}
          />
          <div className="att-picker-row">
            <button
              type="button"
              className="button button-outline button-sm"
              disabled={pending || attachments.length >= MAX_ATTACHMENTS}
              onClick={() => fileInputRef.current?.click()}
            >
              <Paperclip size={15} aria-hidden="true" />{' '}{t('Joindre des fichiers')}
            </button>
            <small className="field-hint">{t('Images, PDF, Office, CSV ou TXT — max 3 fichiers, 2 Mo chacun.')}</small>
          </div>
          <AttachmentDraftStrip entries={attachments} onRemove={handleRemoveAttachment} disabled={pending} />
        </div>

        <button type="submit" className="button button-primary button-wide" disabled={pending}>
          <Send size={17} aria-hidden="true" />
          {pending ? t('Envoi synchronisé…') : t('Envoyer par e-mail et dans l’application')}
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
      const { message, data } = await api.post('/admin/announcement', { title, body, level })
      window.dispatchEvent(new CustomEvent('announcement:changed', { detail: data ?? null }))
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
      window.dispatchEvent(new CustomEvent('announcement:changed', { detail: null }))
      await onUpdated(message)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <section className="panel" aria-label={t('Bannière d’annonce officielle')}>
      <header className="panel-header">
        <h2>{t('Annonce officielle épinglée')}</h2>
        <p>{t('Affiche un bandeau en haut de la plateforme pour tous les utilisateurs connectés.')}</p>
      </header>

      {current && (
        <div className={`info-banner`} style={{ marginTop: '1rem' }}>
          <Megaphone size={17} aria-hidden="true" />
          <div>
            <strong>{t('Annonce active : {title}', { title: current.title })}</strong>
            <p className="details-sub">{current.body}</p>
          </div>
        </div>
      )}

      <form onSubmit={submit} noValidate>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="ann-title">{t('Titre')}</label>
          <input id="ann-title" type="text" maxLength={160} value={title} onChange={(e) => setTitle(e.target.value)} placeholder={t('Ex. Période d’examens')} />
        </div>
        <div className="field">
          <label htmlFor="ann-level">{t('Niveau d’alerte')}</label>
          <select id="ann-level" value={level} onChange={(e) => setLevel(e.target.value)}>
            <option value="info">{t('Information')}</option>
            <option value="warning">{t('Avertissement')}</option>
            <option value="urgent">{t('Urgent')}</option>
          </select>
        </div>
        <div className="field">
          <label htmlFor="ann-body">{t('Contenu')}</label>
          <textarea id="ann-body" rows="3" maxLength={600} value={body} onChange={(e) => setBody(e.target.value)} placeholder={t('Les nouvelles réservations de salles sont suspendues du 15 au 25 janvier.')} />
        </div>
        <div className="form-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending}>
            <Megaphone size={16} aria-hidden="true" />
            {pending ? t('Publication…') : t('Publier l’annonce')}
          </button>
          {current && (
            <button type="button" className="button button-outline" onClick={clear} disabled={pending}>
              {t('Retirer l’annonce active')}
            </button>
          )}
        </div>
      </form>
    </section>
  )
}
