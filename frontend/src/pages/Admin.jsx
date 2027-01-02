import {
  CheckCircle2,
  Download,
  FileSpreadsheet,
  FileText,
  Megaphone,
  Paperclip,
  Send,
  ShieldCheck,
} from 'lucide-react'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import AccountRegister from '../components/admin/AccountRegister.jsx'
import ArchivesPanel from '../components/admin/ArchivesPanel.jsx'
import AuditJournal from '../components/admin/AuditJournal.jsx'
import Briefing from '../components/admin/Briefing.jsx'
import ClubRegister from '../components/admin/ClubRegister.jsx'
import ProfileModal from '../components/admin/ProfileModal.jsx'
import ClubRequestsPanel from '../components/admin/ClubRequestsPanel.jsx'
import RosterPanel from '../components/admin/RosterPanel.jsx'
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

const SECTIONS = [
  { label: 'Registres', tabs: [
    { id: 'roster', label: 'Liste de la scolarité' },
    { id: 'users', label: 'Comptes', permissions: ['users', 'user_profiles'] },
    { id: 'clubs', label: 'Clubs' },
    { id: 'club_requests', label: 'Demandes de clubs' },
  ] },
  { label: 'Communiquer', tabs: [
    { id: 'messages', label: 'Messages' },
    { id: 'announcement', label: 'Annonce' },
  ] },
  { label: 'Suivi', tabs: [
    { id: 'reports', label: 'Comptes rendus' },
    { id: 'audit', label: 'Journal d’audit' },
    { id: 'archives', label: 'Archives' },
  ] },
]
const TAB_IDS = SECTIONS.flatMap((section) => section.tabs.map((tab) => tab.id))

const canOpen = (permissions, tab) => (tab.permissions ?? [tab.id]).some((permission) => permissions.includes(permission))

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
  'user.profile_updated': 'Informations de compte modifiées',
  'user.niveau_updated': 'Niveau étudiant modifié',
  'roster.imported': 'Import de la liste de la scolarité',
  'roster.new_year': 'Nouvelle année universitaire',
  'roster.restored': 'Import annulé',
  'user.unarchived': 'Retour d’un compte archivé',
  'club.members_imported': 'Import des inscriptions d’un club',
  'club.announcement_published': 'Annonce de club publiée',
  'club.announcement_removed': 'Annonce de club supprimée',
  'club_request.submitted': 'Demande de création de club',
  'club_request.sponsor_accepted': 'Parrainage de club accepté',
  'club_request.sponsor_refused': 'Parrainage de club refusé',
  'club_request.approved': 'Création de club approuvée',
  'club_request.refused': 'Création de club refusée',
  'club_request.approval_sent': 'Attestation de création envoyée',
  'club.bureau_change_requested': 'Proposition de changement de bureau',
  'club.bureau_change_approved': 'Changement de bureau accepté',
  'club.bureau_change_refused': 'Changement de bureau refusé',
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
  'club.bureau_reminder': 'Rappel de trombinoscope',
  'club.lead_appointed': 'Responsable provisoire désigné',
  'club.role_retired': 'Rôle retiré dans un club',
  'club.restored': 'Club restauré',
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
  const { user: currentUser } = useAuth()
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  const { notify } = useToast()

  const [overview, setOverview] = useState(null)
  const permissions = useMemo(
    () => overview?.admin_permissions ?? currentUser?.admin_permissions ?? TAB_IDS,
    [overview?.admin_permissions, currentUser?.admin_permissions],
  )
  const visibleSections = useMemo(
    () => SECTIONS
      .map((section) => ({
        ...section,
        tabs: section.tabs.filter((tab) => canOpen(permissions, tab)),
      }))
      .filter((section) => section.tabs.length > 0),
    [permissions],
  )
  const allowedTabIds = useMemo(
    () => visibleSections.flatMap((section) => section.tabs.map((tab) => tab.id)),
    [visibleSections],
  )
  const requestedTab = searchParams.get('tab')
  const activeTab = allowedTabIds.includes(requestedTab) ? requestedTab : (allowedTabIds[0] ?? 'messages')
  const filiere = activeTab === 'roster' ? searchParams.get('filiere') : null
  const setTab = (tab) => setSearchParams({ tab }, { replace: true })
  const setFiliere = (code) => setSearchParams(code ? { tab: 'roster', filiere: code } : { tab: 'roster' }, { replace: true })

  const [users, setUsers] = useState([])
  // Unfiltered list of every account, for the message composer's recipient picker.
  const [directory, setDirectory] = useState([])
  const [clubs, setClubs] = useState([])
  const [sponsors, setSponsors] = useState([])
  const [creatingClub, setCreatingClub] = useState(false)
  const [profileModal, setProfileModal] = useState(null)
  const [niveauModal, setNiveauModal] = useState(null)
  const [previewImage, setPreviewImage] = useState(null)
  const [reports, setReports] = useState([])
  const [selectedReport, setSelectedReport] = useState(null)
  const [messages, setMessages] = useState([])
  const [logs, setLogs] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const loadedRef = useRef(new Set())
  const indexRef = useRef(null)

  useEffect(() => {
    const index = indexRef.current
    const current = index?.querySelector('[aria-current]')
    if (current) index.scrollLeft += current.getBoundingClientRect().left - index.getBoundingClientRect().left - 24
  }, [activeTab])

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
    sender_name: currentUser?.admin_role_label || t('Administration — ENSET Mohammedia'),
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

  const refreshPublicClubs = useCallback(async () => {
    const res = await api.get('/clubs')
    setClubs(res.data ?? [])
    loadedRef.current.add('clubs_public')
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

    if (activeTab === 'clubs' && permissions.includes('clubs') && !loadedRef.current.has('clubs')) {
      tasks.push(refreshClubs())
    }
    if (activeTab === 'messages' && permissions.includes('messages')) {
      if (permissions.includes('clubs') && !loadedRef.current.has('clubs')) {
        tasks.push(refreshClubs())
      } else if (!permissions.includes('clubs') && !loadedRef.current.has('clubs_public')) {
        tasks.push(refreshPublicClubs())
      }
      if (!loadedRef.current.has('messages')) tasks.push(refreshMessages())
      if (!loadedRef.current.has('directory')) tasks.push(refreshDirectory())
    }
    if (activeTab === 'reports' && permissions.includes('reports') && !loadedRef.current.has('reports')) {
      tasks.push(refreshReports())
    }
    if (activeTab === 'audit' && permissions.includes('audit') && !loadedRef.current.has('logs')) {
      tasks.push(refreshLogs())
    }

    if (tasks.length === 0) return undefined

    Promise.all(tasks).catch((failure) => {
      if (!ignore) setError(failure.message)
    })

    return () => {
      ignore = true
    }
  }, [activeTab, permissions, refreshClubs, refreshDirectory, refreshLogs, refreshMessages, refreshPublicClubs, refreshReports])

  // The user table follows the filters; typing is debounced so a search sends one request, not one per key.
  useEffect(() => {
    if (!allowedTabIds.includes('users')) return undefined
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
  }, [activeTab, allowedTabIds, userQuery, roleFilter, statusFilter])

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

  return (
    <>
      <main className="gc">
        <Briefing
          overview={overview}
          roleLabel={overview?.admin_role_label ?? currentUser?.admin_role_label}
          permissions={permissions}
          showArches={activeTab === 'roster' && permissions.includes('roster')}
          filiere={filiere}
          onFiliere={setFiliere}
          onOpen={(tab, status) => {
            if (status) setStatusFilter(status)
            setTab(tab)
          }}
        />
        <div className="container gc-body">
          <nav ref={indexRef} className="gc-index" aria-label={t('Sections d’administration')}>
            {visibleSections.map((section) => (
              <div key={section.label}>
                <p>{t(section.label)}</p>
                {section.tabs.map(({ id, label }) => (
                  <button key={id} type="button" aria-current={activeTab === id ? 'page' : undefined} onClick={() => setTab(id)}>
                    {t(label)}
                  </button>
                ))}
              </div>
            ))}
          </nav>

          {loading && !overview ? (
            <p className="gc-empty">{t('Chargement du centre d’administration…')}</p>
          ) : (
            <div className="gc-main">
              <Alert>{error}</Alert>
              {activeTab === 'users' && (
                <AccountRegister
                  users={users}
                  roleLabels={ROLE_LABELS}
                  filters={{
                    query: userQuery,
                    setQuery: setUserQuery,
                    role: roleFilter,
                    setRole: setRoleFilter,
                    status: statusFilter,
                    setStatus: setStatusFilter,
                  }}
                  onContact={(user) => openComposerFor('user', user.id)}
                  canManage={permissions.includes('users')}
                  onEdit={setProfileModal}
                  onNiveau={setNiveauModal}
                  onVerify={handleVerifyEmail}
                  onReset={handleForceReset}
                  onSanction={(target) => setSanctionModal({ kind: 'user', target })}
                  onRevoke={handleRevokeUserSanction}
                />
              )}

              {activeTab === 'clubs' && (
                <ClubRegister
                  clubs={clubs}
                  onCreate={() => setCreatingClub(true)}
                  onContact={(club) => openComposerFor('club', club.id)}
                  onSanction={(target) => setSanctionModal({ kind: 'club', target })}
                  onRevoke={handleRevokeClubSanction}
                />
              )}

              {activeTab === 'club_requests' && (
                <ClubRequestsPanel
                  onChanged={() => Promise.all([
                    refreshOverview(),
                    refreshIfLoaded('clubs', refreshClubs),
                    refreshIfLoaded('messages', refreshMessages),
                    refreshIfLoaded('logs', refreshLogs),
                  ])}
                />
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

              {activeTab === 'announcement' && (
                <AnnouncementPanel
                  current={overview?.announcement}
                  onUpdated={async (msg) => {
                    notify(msg, 'success')
                    await Promise.all([refreshOverview(), refreshIfLoaded('logs', refreshLogs)])
                  }}
                />
              )}

              {activeTab === 'audit' && <AuditJournal logs={logs} labels={ACTION_LABELS} />}

              {activeTab === 'roster' && (
                <RosterPanel
                  filiere={filiere}
                  onClearFiliere={() => setFiliere(null)}
                  onChanged={async () => {
                    await Promise.all([
                      refreshOverview(),
                      refreshIfLoaded('users', refreshUsers),
                      refreshIfLoaded('logs', refreshLogs),
                    ])
                  }}
                />
              )}

              {activeTab === 'archives' && (
                <ArchivesPanel
                  onChanged={() => Promise.all([
                    refreshOverview(),
                    refreshIfLoaded('users', refreshUsers),
                    refreshIfLoaded('clubs', refreshClubs),
                    refreshIfLoaded('logs', refreshLogs),
                  ])}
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
        </div>
      </main>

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

      {profileModal && (
        <ProfileModal
          user={profileModal}
          onClose={() => setProfileModal(null)}
          onSaved={async (msg) => {
            setProfileModal(null)
            notify(msg, 'success')
            await Promise.all([
              refreshUsers(),
              refreshIfLoaded('directory', refreshDirectory),
              refreshIfLoaded('clubs', refreshClubs),
              refreshIfLoaded('logs', refreshLogs),
            ])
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
            <small className="field-hint">{t('Images, PDF, Office, CSV ou TXT — max 3 fichiers, 3 Mo chacun.')}</small>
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
