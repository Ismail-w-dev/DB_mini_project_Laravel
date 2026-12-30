import { ArrowLeft, CalendarPlus, FileSpreadsheet, FileText, Pencil, Plus, Search, Trash2, UserMinus, UserPlus } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import Alert from '../components/Alert.jsx'
import ConfirmDialog from '../components/ConfirmDialog.jsx'
import ClubForm from '../components/ClubForm.jsx'
import BureauChangePanel from '../components/clubs/BureauChangePanel.jsx'
import ClubNews, { AnnouncementDialog } from '../components/clubs/ClubNews.jsx'
import { Consultants, SuccessionBanniere, Volontaires } from '../components/clubs/Succession.jsx'
import MemberImportDialog from '../components/clubs/MemberImportDialog.jsx'
import Echeance from '../components/clubs/Echeance.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { dansJours, formatDate } from '../lib/format.js'
import { estPresident } from '../lib/postes.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t, tn } from '../lib/i18n.js'

const OFFICES = ['Président', 'Vice-président', 'Secrétaire général', 'Trésorier']

export default function Club() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [dialog, setDialog] = useState(null)
  const [params, setParams] = useSearchParams()
  usePageTitle(data?.club.nom ?? t('Club'))

  const load = useCallback(
    () => api.get(`/clubs/${id}`).then((result) => { setData(result); setError(null) }).catch((failure) => setError(failure.message)),
    [id],
  )
  useEffect(() => { load() }, [load])

  /** Runs a change, reloads the club and reports the outcome. */
  const act = async (run, { reload = true } = {}) => {
    try {
      const result = await run()
      notify(result?.message, 'success')
      if (reload) await load()
      return true
    } catch (failure) {
      notify(failure.message, 'error')
      return false
    }
  }

  if (error) {
    return (
      <div className="dash-page"><main className="account container"><Alert>{error}</Alert><Link to="/clubs">{t('Retour aux clubs')}</Link></main></div>
    )
  }
  if (!data) return <div className="dash-page"><main className="account container"><p className="chart-empty">{t('Chargement du club…')}</p></main></div>

  const { club, parrain, membres, mandats, abilities, sanctions, annee_courante: annee } = data
  const active = mandats.find((m) => m.actif)
  const history = mandats.filter((m) => !m.actif)
  const cloture = active ? null : history.find((m) => m.annee === annee) ?? null
  const inBureau = new Set(active?.membres.map((m) => m.id))

  const inside = data.est_membre
  const attendu = Boolean(active && active.membres.length === 0 && data.responsable)
  const proposing = params.get('bureau') === '1' && abilities.propose_bureau_change && Boolean(active)
  const setProposing = (ouvert) => setParams(ouvert ? { bureau: '1' } : {}, { replace: true })

  const removeMember = (member) => act(() => api.delete(`/clubs/${club.id}/membres/${member.id}`))
  const deleteClub = () => act(async () => {
    const result = await api.delete(`/clubs/${club.id}`)
    navigate('/clubs')
    return result
  }, { reload: false })

  return (
    <>
      <div className="dash-page">
        <main className="account container">
          <Link to="/clubs" className="back-link"><ArrowLeft size={16} aria-hidden="true" />{' '}{t('Clubs')}</Link>
          <div className="dash-top">
            <div>
              <h1>{club.nom}</h1>
              <p className="dash-scope">
                <span className="scope-pill">{t(club.categorie)}</span>
                <span>{t('Créé le')}{' '}{club.date_creation ? formatDate(club.date_creation) : '—'} · {club.email_club}</span>
              </p>
            </div>
            <div className="row-actions">
              {abilities.propose_bureau_change && (
                <Link to="/activites?proposer=1" className={`button ${attendu ? 'button-outline' : 'button-primary'}`}><Plus size={18} aria-hidden="true" /> {t('Proposer une activité')}</Link>
              )}
              {abilities.manage_members && (
                <Link to={`/documents/clubs/${club.id}`} target="_blank" className="button button-outline"><FileText size={16} aria-hidden="true" /> {t('Rapport annuel')}</Link>
              )}
              {abilities.edit && <button type="button" className="button button-outline" onClick={() => setDialog({ type: 'edit' })}><Pencil size={16} aria-hidden="true" />{' '}{t('Modifier')}</button>}
              {abilities.delete && <button type="button" className="button button-danger-outline" onClick={() => setDialog({ type: 'delete' })}><Trash2 size={16} aria-hidden="true" />{' '}{t('Supprimer')}</button>}
            </div>
          </div>

          {sanctions.map((s) => (
            <div className="dash-section" key={`${s.type}-${s.reason}`}>
              <Alert>{t(s.type === 'suspension' ? 'Club suspendu par l’administration : {motif}' : 'Club restreint par l’administration : {motif}', { motif: s.reason })}</Alert>
            </div>
          ))}

          <SuccessionBanniere
            data={data}
            mandatOuvert={Boolean(active)}
            attendu={attendu}
            enAttente={data.bureau_requests.some((r) => r.statut === 'en_attente')}
            onEnvoyer={() => setProposing(true)}
            onRetirer={() => setDialog({ type: 'role', personne: data.responsable, role: data.responsable.libelle })}
            onRestaurer={() => act(() => api.post(`/clubs/${club.id}/restauration`))}
            onCandidater={(message) => act(() => api.post(`/clubs/${club.id}/volontaires`, { message }))}
            onRetirerCandidature={() => act(() => api.delete(`/clubs/${club.id}/volontaires`))}
          />
          {data.volontaires.length > 0 && (
            <Volontaires volontaires={data.volontaires} peutDesigner={data.cherche_equipe} onDesigner={(volontaire) => setDialog({ type: 'designer', volontaire })} />
          )}

          <div className="club-grid dash-section">
            <section className="panel" aria-label={t('Marraine ou parrain')}>
              <header className="panel-header"><h2>{t('Marraine / parrain')}</h2></header>
              {parrain ? (
                <p className="club-person"><strong>{parrain.prenom} {parrain.nom}</strong><span>{parrain.departement ?? parrain.email ?? ''}</span></p>
              ) : <p className="chart-empty">{t('Aucun parrain affecté.')}</p>}
              {abilities.assign_sponsor && (
                <button type="button" className="button button-outline button-sm club-panel-action" onClick={() => setDialog({ type: 'sponsor' })}>
                  {t('Changer de marraine / parrain')}
                </button>
              )}
            </section>

            <section className="panel" aria-label={t('Bureau')}>
              <header className="panel-header panel-header-row">
                <h2>{t('Bureau')}{' '}{active ? active.annee : annee}</h2>
                {abilities.manage_bureau && active && (
                  <button type="button" className="link-button" onClick={() => setDialog({ type: 'close', mandat: active })}>{t('Clôturer le mandat')}</button>
                )}
              </header>
              {active ? (
                <>
                  {active.membres.length === 0 && <p className="chart-empty">{t('Le nouveau bureau n’est pas encore installé.')}</p>}
                  <ul className="club-rows">
                    {active.membres.map((m) => (
                      <li key={m.id}>
                        <span><strong>{m.prenom} {m.nom}</strong><small>{t(m.fonction)}{m.niveau ? ` · ${m.niveau}` : ''}</small></span>
                        {abilities.manage_bureau && (
                          <span className="row-actions">
                            <button type="button" className="button button-quiet button-sm" onClick={() => setDialog({ type: 'office', mandat: active, member: m })} aria-label={t('Modifier la fonction de {prenom} {nom}', { prenom: m.prenom, nom: m.nom })}><Pencil size={15} aria-hidden="true" /></button>
                            <button type="button" className="button button-quiet button-sm" onClick={() => setDialog({ type: 'unseat', member: m })} aria-label={t('Retirer {prenom} {nom} du bureau', { prenom: m.prenom, nom: m.nom })}><UserMinus size={15} aria-hidden="true" /></button>
                          </span>
                        )}
                      </li>
                    ))}
                  </ul>
                  {abilities.manage_bureau && (
                    <button type="button" className="button button-outline button-sm club-panel-action" onClick={() => setDialog({ type: 'office', mandat: active })}>
                      <UserPlus size={16} aria-hidden="true" />{' '}{t('Ajouter au bureau')}
                    </button>
                  )}
                </>
              ) : (
                <>
                  <p className="chart-empty">{t('Aucun mandat ouvert pour {annee}.', { annee })}</p>
                  {abilities.manage_bureau && !data.archive_le && (
                    <button type="button" className="button button-primary button-sm club-panel-action" onClick={() => setDialog({ type: 'open' })}>
                      <CalendarPlus size={16} aria-hidden="true" />{' '}{t('Ouvrir le mandat {annee}', { annee })}
                    </button>
                  )}
                </>
              )}
              <Consultants
                consultants={data.consultants}
                peutRetirer={abilities.manage_bureau}
                onRetirer={(consultant) => setDialog({ type: 'role', personne: { id: consultant.id, nom: `${consultant.prenom} ${consultant.nom}` }, role: 'Consultant' })}
              />
            </section>
          </div>

          <BureauChangePanel
            club={club}
            activeMandat={active}
            requests={data.bureau_requests}
            abilities={abilities}
            attendu={attendu}
            proposing={proposing}
            setProposing={setProposing}
            onChanged={load}
          />

          <ClubNews
            inside={inside}
            annonces={data.annonces}
            activites={data.activites}
            canPublish={abilities.manage_members}
            onPublish={() => setDialog({ type: 'news' })}
            onRemove={(news) => setDialog({ type: 'unnews', news })}
          />

          <section className="panel dash-section" aria-label={t('Membres')}>
            <header className="panel-header panel-header-row">
              <h2>{t('Membres')}{' '}<span className="panel-count">{data.membres_total}</span></h2>
              {abilities.add_members && (
                <div className="row-actions">
                  <button type="button" className="button button-outline button-sm" onClick={() => setDialog({ type: 'member' })}>
                    <UserPlus size={16} aria-hidden="true" />{' '}{t('Ajouter un membre')}
                  </button>
                  <button type="button" className="button button-primary button-sm" onClick={() => setDialog({ type: 'import' })}>
                    <FileSpreadsheet size={16} aria-hidden="true" />{' '}{t('Importer les inscriptions')}
                  </button>
                </div>
              )}
            </header>
            {data.membres_en_attente > 0 && (
              <p className="club-waiting">{tn(data.membres_en_attente, '{count} étudiant inscrit deviendra membre en activant son compte.', '{count} étudiants inscrits deviendront membres en activant leur compte.')}</p>
            )}
            {!inside ? <p className="chart-empty">{t('Pour devenir membre, inscrivez-vous au stand du club à l’école.')}</p> : membres.length === 0 ? <p className="chart-empty">{t('Aucun membre.')}</p> : (
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <thead><tr><th>{t('Nom')}</th><th>{t('Niveau')}</th><th>{t('Adhésion')}</th>{abilities.manage_members && <th className="num">{t('Actions')}</th>}</tr></thead>
                  <tbody>
                    {membres.map((m) => (
                      <tr key={m.id}>
                        <td>
                          <p className="admin-cell-title">{m.prenom} {m.nom}</p>
                          {abilities.manage_members && <p className="admin-cell-sub">{m.apogee} · {m.email}</p>}
                        </td>
                        <td>{m.niveau ? t(m.niveau) : '—'}</td>
                        <td>{m.date_adhesion ? formatDate(m.date_adhesion) : '—'}</td>
                        {abilities.manage_members && (
                          <td className="num">
                            {inBureau.has(m.id)
                              ? <span className="badge badge-neutral">{t('Au bureau')}</span>
                              : <button type="button" className="button button-quiet button-sm" onClick={() => setDialog({ type: 'remove', member: m })}><UserMinus size={15} aria-hidden="true" />{' '}{t('Retirer')}</button>}
                          </td>
                        )}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>

          {history.length > 0 && (
            <section className="panel dash-section" aria-label={t('Historique des mandats')}>
              <header className="panel-header"><h2>{t('Mandats précédents')}</h2><p>{t('L’historique des bureaux n’est jamais modifié.')}</p></header>
              <ul className="club-history">
                {history.map((m) => (
                  <li key={m.id}>
                    <h3>{m.annee}</h3>
                    {m.membres.length === 0 ? <p className="chart-empty">{t('Bureau non renseigné.')}</p> : (
                      <p>{m.membres.map((p) => `${p.prenom} ${p.nom} (${t(p.fonction)})`).join(' · ')}</p>
                    )}
                  </li>
                ))}
              </ul>
            </section>
          )}
        </main>
      </div>

      {dialog?.type === 'edit' && (
        <ClubForm club={club} onClose={() => setDialog(null)} onSaved={async (result) => { setDialog(null); notify(result.message); await load() }} />
      )}
      {dialog?.type === 'sponsor' && (
        <SponsorDialog club={club} current={parrain?.id} sponsors={data.sponsors} onClose={() => setDialog(null)}
          onDone={async () => { setDialog(null); await load() }} />
      )}
      {dialog?.type === 'import' && (
        <MemberImportDialog club={club} onClose={() => setDialog(null)} onDone={async () => { setDialog(null); await load() }} />
      )}
      {dialog?.type === 'news' && (
        <AnnouncementDialog club={club} onClose={() => setDialog(null)} onDone={async (message) => { setDialog(null); notify(message, 'success'); await load() }} />
      )}
      {dialog?.type === 'member' && <AddMemberDialog club={club} onClose={() => setDialog(null)} onAdded={load} />}
      {dialog?.type === 'office' && (
        <OfficeDialog club={club} mandat={dialog.mandat} member={dialog.member} members={membres} taken={dialog.mandat.membres}
          onClose={() => setDialog(null)} onDone={async () => { setDialog(null); await load() }} />
      )}
      {dialog?.type === 'remove' && (
        <ConfirmDialog title={t('Retirer du club')} confirm={t('Retirer')} onClose={() => setDialog(null)}
          onConfirm={async () => { await removeMember(dialog.member); setDialog(null) }}>
          {t('{prenom} {nom} ne sera plus membre de {nom2}.', { prenom: dialog.member.prenom, nom: dialog.member.nom, nom2: club.nom })}
        </ConfirmDialog>
      )}
      {dialog?.type === 'open' && (
        <OuvrirMandat annee={annee} precedent={cloture} onClose={() => setDialog(null)}
          onConfirm={async (choix) => { await act(() => api.post(`/clubs/${club.id}/mandats`, choix)); setDialog(null) }} />
      )}
      {dialog?.type === 'role' && (
        <ConfirmDialog title={t('Retirer le rôle')} confirm={t('Retirer le rôle')} danger onClose={() => setDialog(null)}
          onConfirm={async () => { await act(() => api.delete(`/clubs/${club.id}/roles/${dialog.personne.id}`)); setDialog(null) }}>
          {dialog.role === 'Consultant'
            ? t('{nom} ne sera plus consultant de {club}.', { nom: dialog.personne.nom, club: club.nom })
            : t('{nom} perdra immédiatement tous ses droits sur {club}. S’il y a un vice-président, il prendra le relais.', { nom: dialog.personne.nom, club: club.nom })}
        </ConfirmDialog>
      )}
      {dialog?.type === 'designer' && (
        <ConfirmDialog title={t('Confier le club')} confirm={t('Confier le club')} onClose={() => setDialog(null)}
          onConfirm={async () => { await act(() => api.post(`/clubs/${club.id}/responsable`, { id_utilisateur: dialog.volontaire.id })); setDialog(null) }}>
          {t('{nom} aura les droits du président jusqu’à la validation du nouveau bureau, et recevra un e-mail et un message pour envoyer le trombinoscope.', { nom: `${dialog.volontaire.prenom} ${dialog.volontaire.nom}` })}
        </ConfirmDialog>
      )}
      {dialog?.type === 'unseat' && (
        <ConfirmDialog title={t('Retirer du bureau')} confirm={t('Retirer')} danger onClose={() => setDialog(null)}
          onConfirm={async () => { await act(() => api.delete(`/clubs/${club.id}/mandats/${active.id}/membres/${dialog.member.id}`)); setDialog(null) }}>
          {t('{nom} perdra immédiatement ses droits de {fonction}, et restera membre du club.', { nom: `${dialog.member.prenom} ${dialog.member.nom}`, fonction: t(dialog.member.fonction).toLowerCase() })}
        </ConfirmDialog>
      )}
      {dialog?.type === 'unnews' && (
        <ConfirmDialog title={t('Supprimer l’annonce')} confirm={t('Supprimer')} danger onClose={() => setDialog(null)}
          onConfirm={async () => { await act(() => api.delete(`/clubs/${club.id}/annonces/${dialog.news.id}`)); setDialog(null) }}>
          {t('« {titre} » ne sera plus visible par les membres.', { titre: dialog.news.titre })}
        </ConfirmDialog>
      )}
      {dialog?.type === 'close' && (
        <ConfirmDialog title={t('Clôturer le mandat {annee}', { annee: dialog.mandat.annee })} confirm={t('Clôturer')} onClose={() => setDialog(null)}
          onConfirm={async () => { await act(() => api.post(`/clubs/${club.id}/mandats/${dialog.mandat.id}/cloture`)); setDialog(null) }}>
          {t('Le bureau passe dans l’historique. Le président garde ses droits comme président sortant jusqu’à la validation du nouveau bureau.')}
        </ConfirmDialog>
      )}
      {dialog?.type === 'delete' && (
        <ConfirmDialog title={t('Supprimer le club')} confirm={t('Supprimer')} danger onClose={() => setDialog(null)}
          onConfirm={async () => { await deleteClub(); setDialog(null) }}>
          {t('{nom}, ses membres et ses bureaux seront supprimés. Impossible si le club a des activités ou des réservations.', { nom: club.nom })}
        </ConfirmDialog>
      )}
    </>
  )
}

function OuvrirMandat({ annee, precedent, onClose, onConfirm }) {
  const membres = precedent?.membres ?? []
  const [reprendre, setReprendre] = useState(false)
  const [echeance, setEcheance] = useState(() => dansJours(14))
  return (
    <ConfirmDialog
      title={t('Ouvrir le mandat {annee}', { annee })}
      confirm={reprendre ? t('Reprendre ce bureau') : t('Ouvrir et prévenir le responsable')}
      onClose={onClose}
      onConfirm={() => onConfirm(reprendre ? { reprendre: true } : { echeance })}
      options={(
        <div className="mandat-choix">
          {membres.length > 0 && (
            <fieldset>
              <legend className="sr-only">{t('Type d’ouverture')}</legend>
              <label className="checkbox mandat-reprise">
                <input type="radio" name="ouverture" checked={!reprendre} onChange={() => setReprendre(false)} />
                <span><strong>{t('Nouveau bureau')}</strong><small>{t('Le responsable du club envoie le trombinoscope de la nouvelle équipe.')}</small></span>
              </label>
              <label className="checkbox mandat-reprise">
                <input type="radio" name="ouverture" checked={reprendre} onChange={() => setReprendre(true)} />
                <span>
                  <strong>{t('Reprendre le bureau clôturé par erreur')}</strong>
                  <small>{membres.map((m) => `${m.prenom} ${m.nom} (${t(m.fonction)})`).join(', ')}</small>
                </span>
              </label>
            </fieldset>
          )}
          {!reprendre && <Echeance value={echeance} onChange={setEcheance} />}
        </div>
      )}
    >
      {t('Le responsable du club reçoit un e-mail et un message lui demandant le nouveau bureau.')}
    </ConfirmDialog>
  )
}

function SponsorDialog({ club, current, sponsors, onClose, onDone }) {
  const [value, setValue] = useState(current ?? '')
  const [error, setError] = useState(null)
  const submit = async (event) => {
    event.preventDefault()
    try {
      await api.put(`/clubs/${club.id}/parrain`, { id_parrain: value })
      await onDone()
    } catch (failure) { setError(failure.message) }
  }
  return (
    <Modal title={t('Marraine / parrain')} description={t('Qui parraine {nom} ?', { nom: club.nom })} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="sponsor">{t('Marraine / parrain')}</label>
          <select id="sponsor" value={value} onChange={(e) => setValue(e.target.value)}>
            <option value="" disabled>{t('Choisir…')}</option>
            {sponsors.map((s) => <option key={s.id} value={s.id}>{s.prenom} {s.nom}{s.departement ? ` — ${s.departement}` : ''}</option>)}
          </select>
        </div>
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={!value || value === current}>{t('Affecter')}</button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}

function AddMemberDialog({ club, onClose, onAdded }) {
  const { notify } = useToast()
  const [q, setQ] = useState('')
  const [results, setResults] = useState([])
  const [error, setError] = useState(null)

  useEffect(() => {
    if (q.trim().length < 3) return undefined
    let ignore = false
    const timer = setTimeout(() => {
      api.get(`/clubs/${club.id}/candidats?q=${encodeURIComponent(q.trim())}`)
        .then((res) => !ignore && setResults(res.data))
        .catch((failure) => !ignore && setError(failure.message))
    }, 250)
    return () => { ignore = true; clearTimeout(timer) }
  }, [q, club.id])

  const shown = q.trim().length >= 3 ? results : []

  const add = async (student) => {
    try {
      const res = await api.post(`/clubs/${club.id}/membres`, { id_utilisateur: student.id })
      notify(res.message)
      setResults((list) => list.filter((s) => s.id !== student.id))
      await onAdded()
    } catch (failure) { setError(failure.message) }
  }

  return (
    <Modal title={t('Ajouter un membre')} description={t('Cherchez un étudiant par nom, e-mail ou numéro Apogée (3 caractères au moins).')} onClose={onClose}>
      <div className="modal-form">
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="member-search">{t('Rechercher un étudiant')}</label>
          <div className="club-search"><Search size={16} aria-hidden="true" /><input id="member-search" value={q} onChange={(e) => { setQ(e.target.value); setError(null) }} autoFocus /></div>
        </div>
        <ul className="club-rows">
          {shown.map((s) => (
            <li key={s.id}>
              <span><strong>{s.prenom} {s.nom}</strong><small>{s.apogee} · {s.niveau ?? t('niveau non renseigné')}</small></span>
              <button type="button" className="button button-outline button-sm" onClick={() => add(s)}><UserPlus size={15} aria-hidden="true" />{' '}{t('Ajouter')}</button>
            </li>
          ))}
        </ul>
        {q.trim().length >= 3 && shown.length === 0 && <p className="chart-empty">{t('Aucun étudiant trouvé.')}</p>}
        <button type="button" className="button button-quiet" onClick={onClose}>{t('Fermer')}</button>
      </div>
    </Modal>
  )
}

function OfficeDialog({ club, mandat, member, members, taken, onClose, onDone }) {
  const [userId, setUserId] = useState(member?.id ?? '')
  const [fonction, setFonction] = useState(member?.fonction ?? '')
  const [error, setError] = useState(null)
  const takenBy = Object.fromEntries(taken.map((t) => [t.fonction, t.id]))
  const selectedMember = members.find((m) => m.id === userId)
  const presiding = estPresident(fonction)
  const wrongYear = presiding && selectedMember?.eligible_president === false

  const submit = async (event) => {
    event.preventDefault()
    try {
      await api.put(`/clubs/${club.id}/mandats/${mandat.id}/membres`, { id_utilisateur: userId, fonction })
      await onDone()
    } catch (failure) { setError(failure.message) }
  }

  return (
    <Modal title={member ? t('Modifier la fonction') : t('Ajouter au bureau')} description={t('Mandat {annee}. Seuls les membres éligibles du club peuvent siéger au bureau.', { annee: mandat.annee })} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="office-member">{t('Membre')}</label>
          <select id="office-member" value={userId} onChange={(e) => setUserId(e.target.value)} disabled={Boolean(member)}>
            <option value="" disabled>{t('Choisir…')}</option>
            {members.map((m) => {
              const disabled = !member && m.eligible_bureau === false
              const details = [m.niveau, disabled ? m.ineligible_reason : null].filter(Boolean).join(' — ')
              return (
                <option key={m.id} value={m.id} disabled={disabled}>
                  {m.prenom} {m.nom}{details ? ` (${details})` : ''}
                </option>
              )
            })}
          </select>
          <p className="field-hint">{t('Les étudiants de dernière année (3e année ou Master 2), les comptes suspendus et les membres d’un autre bureau actif ne sont pas éligibles.')}</p>
        </div>
        <div className="field">
          <label htmlFor="office-fonction">{t('Fonction')}</label>
          <input id="office-fonction" list="offices" value={fonction} onChange={(e) => setFonction(e.target.value)} maxLength={50} placeholder={t('Ex. Chargé de communication')} />
          <datalist id="offices">{OFFICES.filter((o) => !takenBy[o] || takenBy[o] === userId).map((o) => <option key={o} value={o} label={t(o)} />)}</datalist>
          {wrongYear
            ? <p className="field-error">{t('Le président d’un club doit être en 2e année du cycle d’ingénieur.')}</p>
            : <p className="field-hint">{t('Président, vice-président, secrétaire général et trésorier ne peuvent avoir qu’un titulaire. Le président doit être en 2e année du cycle d’ingénieur.')}</p>}
        </div>
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={!userId || !fonction.trim() || wrongYear || (!member && selectedMember?.eligible_bureau === false)}>{t('Enregistrer')}</button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}
