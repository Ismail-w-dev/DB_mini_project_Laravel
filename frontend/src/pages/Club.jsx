import { ArrowLeft, CalendarPlus, Pencil, Search, Trash2, UserMinus, UserPlus } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import Alert from '../components/Alert.jsx'
import AppHeader from '../components/AppHeader.jsx'
import ClubForm from '../components/ClubForm.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDate } from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import '../club.css'

const OFFICES = ['Président', 'Vice-président', 'Secrétaire général', 'Trésorier']

export default function Club() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [dialog, setDialog] = useState(null)
  usePageTitle(data?.club.nom ?? 'Club')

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
      <>
        <AppHeader />
        <div className="dash-page"><main className="account container"><Alert>{error}</Alert><Link to="/clubs">Retour aux clubs</Link></main></div>
      </>
    )
  }
  if (!data) return <><AppHeader /><div className="dash-page"><main className="account container"><p className="chart-empty">Chargement du club…</p></main></div></>

  const { club, parrain, membres, mandats, abilities, sanctions, annee_courante: annee } = data
  const active = mandats.find((m) => m.actif)
  const history = mandats.filter((m) => !m.actif)
  const inBureau = new Set(active?.membres.map((m) => m.id))

  const removeMember = (member) => act(() => api.delete(`/clubs/${club.id}/membres/${member.id}`))
  const deleteClub = () => act(async () => {
    const result = await api.delete(`/clubs/${club.id}`)
    navigate('/clubs')
    return result
  }, { reload: false })

  return (
    <>
      <AppHeader />
      <div className="dash-page">
        <main className="account container">
          <Link to="/clubs" className="back-link"><ArrowLeft size={16} aria-hidden="true" /> Clubs</Link>
          <div className="dash-top">
            <div>
              <h1>{club.nom}</h1>
              <p className="dash-scope">
                <span className="scope-pill">{club.categorie}</span>
                <span>Créé le {club.date_creation ? formatDate(club.date_creation) : '—'} · {club.email_club}</span>
              </p>
            </div>
            <div className="row-actions">
              {abilities.edit && <button type="button" className="button button-outline" onClick={() => setDialog({ type: 'edit' })}><Pencil size={16} aria-hidden="true" /> Modifier</button>}
              {abilities.delete && <button type="button" className="button button-danger-outline" onClick={() => setDialog({ type: 'delete' })}><Trash2 size={16} aria-hidden="true" /> Supprimer</button>}
            </div>
          </div>

          {sanctions.map((s) => (
            <div className="dash-section" key={`${s.type}-${s.reason}`}>
              <Alert>{s.type === 'suspension' ? 'Club suspendu' : 'Club restreint'} par l’administration : {s.reason}</Alert>
            </div>
          ))}

          <div className="club-grid dash-section">
            <section className="panel" aria-label="Marraine ou parrain">
              <header className="panel-header"><h2>Marraine / parrain</h2></header>
              {parrain ? (
                <p className="club-person"><strong>{parrain.prenom} {parrain.nom}</strong><span>{parrain.departement ?? parrain.email}</span></p>
              ) : <p className="chart-empty">Aucun parrain affecté.</p>}
              {abilities.assign_sponsor && (
                <button type="button" className="button button-outline button-sm club-panel-action" onClick={() => setDialog({ type: 'sponsor' })}>
                  Changer de marraine / parrain
                </button>
              )}
            </section>

            <section className="panel" aria-label="Bureau">
              <header className="panel-header panel-header-row">
                <h2>Bureau {active ? active.annee : annee}</h2>
                {abilities.manage_bureau && active && (
                  <button type="button" className="link-button" onClick={() => setDialog({ type: 'close', mandat: active })}>Clôturer le mandat</button>
                )}
              </header>
              {active ? (
                <>
                  {active.membres.length === 0 && <p className="chart-empty">Bureau vide. Ajoutez des membres du club.</p>}
                  <ul className="club-rows">
                    {active.membres.map((m) => (
                      <li key={m.id}>
                        <span><strong>{m.prenom} {m.nom}</strong><small>{m.fonction}</small></span>
                        {abilities.manage_bureau && (
                          <span className="row-actions">
                            <button type="button" className="button button-quiet button-sm" onClick={() => setDialog({ type: 'office', mandat: active, member: m })} aria-label={`Modifier la fonction de ${m.prenom} ${m.nom}`}><Pencil size={15} aria-hidden="true" /></button>
                            <button type="button" className="button button-quiet button-sm" onClick={() => act(() => api.delete(`/clubs/${club.id}/mandats/${active.id}/membres/${m.id}`))} aria-label={`Retirer ${m.prenom} ${m.nom} du bureau`}><UserMinus size={15} aria-hidden="true" /></button>
                          </span>
                        )}
                      </li>
                    ))}
                  </ul>
                  {abilities.manage_bureau && (
                    <button type="button" className="button button-outline button-sm club-panel-action" onClick={() => setDialog({ type: 'office', mandat: active })}>
                      <UserPlus size={16} aria-hidden="true" /> Ajouter au bureau
                    </button>
                  )}
                </>
              ) : (
                <>
                  <p className="chart-empty">Aucun mandat ouvert pour {annee}.</p>
                  {abilities.manage_bureau && (
                    <button type="button" className="button button-primary button-sm club-panel-action" onClick={() => act(() => api.post(`/clubs/${club.id}/mandats`))}>
                      <CalendarPlus size={16} aria-hidden="true" /> Ouvrir le mandat {annee}
                    </button>
                  )}
                </>
              )}
            </section>
          </div>

          <section className="panel dash-section" aria-label="Membres">
            <header className="panel-header panel-header-row">
              <h2>Membres <span className="panel-count">{membres.length}</span></h2>
              {abilities.add_members && (
                <button type="button" className="button button-primary button-sm" onClick={() => setDialog({ type: 'member' })}>
                  <UserPlus size={16} aria-hidden="true" /> Ajouter un membre
                </button>
              )}
            </header>
            {membres.length === 0 ? <p className="chart-empty">Aucun membre.</p> : (
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <thead><tr><th>Nom</th><th>Niveau</th><th>Adhésion</th>{abilities.manage_members && <th className="num">Actions</th>}</tr></thead>
                  <tbody>
                    {membres.map((m) => (
                      <tr key={m.id}>
                        <td>
                          <p className="admin-cell-title">{m.prenom} {m.nom}</p>
                          {abilities.manage_members && <p className="admin-cell-sub">{m.apogee} · {m.email}</p>}
                        </td>
                        <td>{m.niveau ?? '—'}</td>
                        <td>{m.date_adhesion ? formatDate(m.date_adhesion) : '—'}</td>
                        {abilities.manage_members && (
                          <td className="num">
                            {inBureau.has(m.id)
                              ? <span className="badge badge-neutral">Au bureau</span>
                              : <button type="button" className="button button-quiet button-sm" onClick={() => setDialog({ type: 'remove', member: m })}><UserMinus size={15} aria-hidden="true" /> Retirer</button>}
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
            <section className="panel dash-section" aria-label="Historique des mandats">
              <header className="panel-header"><h2>Mandats précédents</h2><p>L’historique des bureaux n’est jamais modifié.</p></header>
              <ul className="club-history">
                {history.map((m) => (
                  <li key={m.id}>
                    <h3>{m.annee}</h3>
                    {m.membres.length === 0 ? <p className="chart-empty">Bureau non renseigné.</p> : (
                      <p>{m.membres.map((p) => `${p.prenom} ${p.nom} (${p.fonction})`).join(' · ')}</p>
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
      {dialog?.type === 'member' && <AddMemberDialog club={club} onClose={() => setDialog(null)} onAdded={load} />}
      {dialog?.type === 'office' && (
        <OfficeDialog club={club} mandat={dialog.mandat} member={dialog.member} members={membres} taken={dialog.mandat.membres}
          onClose={() => setDialog(null)} onDone={async () => { setDialog(null); await load() }} />
      )}
      {dialog?.type === 'remove' && (
        <Confirm title="Retirer du club" confirm="Retirer" onClose={() => setDialog(null)}
          onConfirm={async () => { await removeMember(dialog.member); setDialog(null) }}>
          {dialog.member.prenom} {dialog.member.nom} ne sera plus membre de {club.nom}.
        </Confirm>
      )}
      {dialog?.type === 'close' && (
        <Confirm title={`Clôturer le mandat ${dialog.mandat.annee}`} confirm="Clôturer" onClose={() => setDialog(null)}
          onConfirm={async () => { await act(() => api.post(`/clubs/${club.id}/mandats/${dialog.mandat.id}/cloture`)); setDialog(null) }}>
          Le bureau ne pourra plus être modifié et ses membres perdront l’accès de gestion du club.
        </Confirm>
      )}
      {dialog?.type === 'delete' && (
        <Confirm title="Supprimer le club" confirm="Supprimer" danger onClose={() => setDialog(null)}
          onConfirm={async () => { await deleteClub(); setDialog(null) }}>
          {club.nom}, ses membres et ses bureaux seront supprimés. Impossible si le club a des activités ou des réservations.
        </Confirm>
      )}
    </>
  )
}

function Confirm({ title, confirm, danger, children, onConfirm, onClose }) {
  const [pending, setPending] = useState(false)
  return (
    <Modal title={title} description={children} onClose={onClose}>
      <div className="modal-actions">
        <button type="button" className={`button ${danger ? 'button-danger' : 'button-primary'} button-wide`} disabled={pending}
          onClick={async () => { setPending(true); await onConfirm(); setPending(false) }}>
          {pending ? 'En cours…' : confirm}
        </button>
        <button type="button" className="button button-quiet" onClick={onClose}>Annuler</button>
      </div>
    </Modal>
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
    <Modal title="Marraine / parrain" description={`Qui parraine ${club.nom} ?`} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="sponsor">Marraine / parrain</label>
          <select id="sponsor" value={value} onChange={(e) => setValue(e.target.value)}>
            <option value="" disabled>Choisir…</option>
            {sponsors.map((s) => <option key={s.id} value={s.id}>{s.prenom} {s.nom}{s.departement ? ` — ${s.departement}` : ''}</option>)}
          </select>
        </div>
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={!value || value === current}>Affecter</button>
          <button type="button" className="button button-quiet" onClick={onClose}>Annuler</button>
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
    <Modal title="Ajouter un membre" description="Cherchez un étudiant par nom, e-mail ou numéro Apogée (3 caractères au moins)." onClose={onClose}>
      <div className="modal-form">
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="member-search">Rechercher un étudiant</label>
          <div className="club-search"><Search size={16} aria-hidden="true" /><input id="member-search" value={q} onChange={(e) => { setQ(e.target.value); setError(null) }} autoFocus /></div>
        </div>
        <ul className="club-rows">
          {shown.map((s) => (
            <li key={s.id}>
              <span><strong>{s.prenom} {s.nom}</strong><small>{s.apogee} · {s.niveau ?? 'niveau non renseigné'}</small></span>
              <button type="button" className="button button-outline button-sm" onClick={() => add(s)}><UserPlus size={15} aria-hidden="true" /> Ajouter</button>
            </li>
          ))}
        </ul>
        {q.trim().length >= 3 && shown.length === 0 && <p className="chart-empty">Aucun étudiant trouvé.</p>}
        <button type="button" className="button button-quiet" onClick={onClose}>Fermer</button>
      </div>
    </Modal>
  )
}

function OfficeDialog({ club, mandat, member, members, taken, onClose, onDone }) {
  const [userId, setUserId] = useState(member?.id ?? '')
  const [fonction, setFonction] = useState(member?.fonction ?? '')
  const [error, setError] = useState(null)
  const takenBy = Object.fromEntries(taken.map((t) => [t.fonction, t.id]))

  const submit = async (event) => {
    event.preventDefault()
    try {
      await api.put(`/clubs/${club.id}/mandats/${mandat.id}/membres`, { id_utilisateur: userId, fonction })
      await onDone()
    } catch (failure) { setError(failure.message) }
  }

  return (
    <Modal title={member ? 'Modifier la fonction' : 'Ajouter au bureau'} description={`Mandat ${mandat.annee}. Seuls les membres du club peuvent siéger au bureau.`} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="office-member">Membre</label>
          <select id="office-member" value={userId} onChange={(e) => setUserId(e.target.value)} disabled={Boolean(member)}>
            <option value="" disabled>Choisir…</option>
            {members.map((m) => <option key={m.id} value={m.id}>{m.prenom} {m.nom}</option>)}
          </select>
        </div>
        <div className="field">
          <label htmlFor="office-fonction">Fonction</label>
          <input id="office-fonction" list="offices" value={fonction} onChange={(e) => setFonction(e.target.value)} maxLength={50} placeholder="Ex. Chargé de communication" />
          <datalist id="offices">{OFFICES.filter((o) => !takenBy[o] || takenBy[o] === userId).map((o) => <option key={o} value={o} />)}</datalist>
          <p className="field-hint">Président, vice-président, secrétaire général et trésorier ne peuvent avoir qu’un titulaire.</p>
        </div>
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={!userId || !fonction.trim()}>Enregistrer</button>
          <button type="button" className="button button-quiet" onClick={onClose}>Annuler</button>
        </div>
      </form>
    </Modal>
  )
}
