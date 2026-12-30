import { Check, DoorOpen, Plus, TriangleAlert, X } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import Alert from '../components/Alert.jsx'
import { TextField } from '../components/Field.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDate, formatTimeRange, localToday } from '../lib/format.js'
import { t, tn } from '../lib/i18n.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const STATUTS = { en_attente: 'En attente', acceptee: 'Acceptée', refusee: 'Refusée', annulee: 'Annulée' }
const PAR_PAGE = 20
const TONS = { en_attente: 'warn', acceptee: 'success', refusee: 'error', annulee: 'neutral' }

const chevauche = (occupation, debut, fin) =>
  occupation.heure_debut.slice(0, 5) < fin && occupation.heure_fin.slice(0, 5) > debut

export default function Salles() {
  usePageTitle(t('Salles'))
  const { notify } = useToast()
  const [date, setDate] = useState(localToday)
  const [espaces, setEspaces] = useState(null)
  const [data, setData] = useState(null)
  const [filtre, setFiltre] = useState('')
  const [error, setError] = useState(null)
  const [dialogue, setDialogue] = useState(null)
  const [pending, setPending] = useState(false)
  const [visibles, setVisibles] = useState(PAR_PAGE)

  const chargerEspaces = useCallback(() => api.get(`/espaces?date=${date}`), [date])
  const chargerReservations = useCallback(() => api.get('/reservations'), [])

  useEffect(() => {
    let ignore = false
    chargerEspaces()
      .then((result) => !ignore && setEspaces(result.espaces))
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [chargerEspaces])

  useEffect(() => {
    let ignore = false
    chargerReservations()
      .then((result) => !ignore && setData(result))
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [chargerReservations])

  const actualiser = async () => {
    const [salles, reservations] = await Promise.all([chargerEspaces(), chargerReservations()])
    setEspaces(salles.espaces)
    setData(reservations)
  }

  const terminer = async (message) => {
    notify(message)
    setDialogue(null)
    await actualiser().catch((failure) => setError(failure.message))
  }

  const accepter = async (reservation) => {
    setPending(true)
    try {
      const { message } = await api.post(`/reservations/${reservation.id}/decision`, { statut: 'acceptee' })
      await terminer(message)
    } catch (failure) {
      notify(failure.message, 'error')
      await actualiser().catch(() => {})
    } finally {
      setPending(false)
    }
  }

  const activites = data?.activites ?? []
  const blocages = [...new Map(activites.filter((a) => a.blocage).map((a) => [a.organisateur, a.blocage]))]
  const reservables = activites.filter((a) => !a.blocage)
  const reservations = (data?.reservations ?? []).filter((r) => !filtre || r.statut === filtre)

  return (
    <div className="dash-page">
      <main className="account container">
        <div className="dash-top">
          <div>
            <h1>{t('Salles')}</h1>
            <p className="dash-scope">{t('Disponibilité des espaces et demandes de réservation.')}</p>
          </div>
          {reservables.length > 0 && (
            <button type="button" className="button button-primary" onClick={() => setDialogue({ type: 'demande' })}>
              <Plus size={18} aria-hidden="true" /> {t('Demander une salle')}
            </button>
          )}
        </div>

        <div className="dash-section">
          <Alert>{error}</Alert>
          {blocages.map(([nom, motif]) => <Alert key={nom}>{nom} — {motif}</Alert>)}
        </div>

        <section className="panel dash-section" aria-label={t('Disponibilité')}>
          <header className="panel-header panel-header-row">
            <h2>{t('Disponibilité')}</h2>
            <input type="date" className="admin-select" value={date} onChange={(event) => event.target.value && setDate(event.target.value)} aria-label={t('Jour')} />
          </header>
          {!espaces ? <p className="chart-empty">{t('Chargement…')}</p> : (
            <ul className="room-grid">
              {espaces.map((espace) => (
                <li key={espace.num_espace} className={espace.disponible ? 'room' : 'room is-closed'}>
                  <div className="details-row-head">
                    <strong>{espace.num_espace}</strong>
                    <span className={`badge badge-${!espace.disponible ? 'error' : espace.occupations.length ? 'neutral' : 'success'}`}>
                      {!espace.disponible ? t('Indisponible') : espace.occupations.length ? tn(espace.occupations.length, '{count} créneau', '{count} créneaux') : t('Libre')}
                    </span>
                  </div>
                  <small>{t(espace.type_espace)} · {tn(espace.capacite, '{count} place', '{count} places')}</small>
                  {espace.occupations.map((o) => (
                    <p key={o.id} className={`room-slot is-${o.statut}`}>
                      <span>{formatTimeRange(o.heure_debut, o.heure_fin)}</span> {o.activite ?? t(STATUTS[o.statut])}
                    </p>
                  ))}
                </li>
              ))}
            </ul>
          )}
        </section>

        {data && (data.peut_decider || data.reservations.length > 0) && (
          <section className="panel dash-section" aria-label={t('Demandes de réservation')}>
            <header className="panel-header panel-header-row">
              <h2>{t('Demandes de réservation')}</h2>
              <select className="admin-select" value={filtre} onChange={(event) => setFiltre(event.target.value)} aria-label={t('Filtrer par statut')}>
                <option value="">{t('Tous les statuts')}</option>
                {Object.entries(STATUTS).map(([id, label]) => <option key={id} value={id}>{t(label)}</option>)}
              </select>
            </header>
            {reservations.length === 0 ? <p className="chart-empty">{t('Aucune demande pour cette sélection.')}</p> : (
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <thead><tr><th>{t('Activité')}</th><th>{t('Créneau')}</th><th>{t('Salle')}</th><th>{t('Statut')}</th><th className="num">{t('Actions')}</th></tr></thead>
                  <tbody>
                    {reservations.slice(0, visibles).map((r) => (
                      <tr key={r.id}>
                        <td><p className="admin-cell-title">{r.activite ?? '—'}</p><p className="admin-cell-sub">{r.organisateur}{r.motivation ? ` · ${r.motivation}` : ''}</p></td>
                        <td><p>{formatDate(r.date)}</p><p className="admin-cell-sub">{formatTimeRange(r.heure_debut, r.heure_fin)}</p></td>
                        <td>{r.espaces.map((e) => <p key={e.num_espace}>{e.num_espace} <span className="admin-cell-sub">({e.capacite})</span></p>)}</td>
                        <td>
                          <span className={`badge badge-${TONS[r.statut] ?? 'neutral'}`}>{t(STATUTS[r.statut] ?? r.statut)}</span>
                          {r.conflit && <p className="room-conflict"><TriangleAlert size={14} aria-hidden="true" /> {t('Créneau déjà pris')}</p>}
                          {r.traitee_par && <p className="admin-cell-sub">{r.traitee_par}</p>}
                        </td>
                        <td className="num">
                          <div className="row-actions">
                            {r.peut_decider && (
                              <>
                                <button type="button" className="button button-primary button-sm" disabled={pending || r.conflit} onClick={() => accepter(r)}><Check size={15} aria-hidden="true" /> {t('Accepter')}</button>
                                <button type="button" className="button button-outline button-sm" onClick={() => setDialogue({ type: 'refus', reservation: r })}><X size={15} aria-hidden="true" /> {t('Refuser')}</button>
                              </>
                            )}
                            {r.peut_annuler && <button type="button" className="button button-danger-outline button-sm" onClick={() => setDialogue({ type: 'annulation', reservation: r })}>{t('Annuler')}</button>}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {reservations.length > visibles && (
              <button type="button" className="button button-outline button-sm act-more" onClick={() => setVisibles((n) => n + PAR_PAGE)}>
                {tn(reservations.length - visibles, 'Afficher plus ({count} restante)', 'Afficher plus ({count} restantes)')}
              </button>
            )}
          </section>
        )}
      </main>

      {dialogue?.type === 'demande' && <Demande activites={reservables} onClose={() => setDialogue(null)} onDone={terminer} />}
      {['refus', 'annulation'].includes(dialogue?.type) && (
        <Motif refus={dialogue.type === 'refus'} obligatoire={data.peut_decider} reservation={dialogue.reservation} onClose={() => setDialogue(null)} onDone={terminer} />
      )}
    </div>
  )
}

function Demande({ activites, onClose, onDone }) {
  const [id, setId] = useState(activites[0].id)
  const activite = activites.find((a) => a.id === id)
  const [creneau, setCreneau] = useState({ debut: activite.heure_debut, fin: activite.heure_fin })
  const [choisis, setChoisis] = useState([])
  const [jour, setJour] = useState(null)
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  useEffect(() => {
    let ignore = false
    api.get(`/espaces?date=${activite.date}`)
      .then((result) => !ignore && setJour(result))
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [activite.date])

  const espaces = jour?.date === activite.date ? jour.espaces : null
  const pris = (espace) => espace.occupations.some((o) => o.statut === 'acceptee' && chevauche(o, creneau.debut, creneau.fin))
  const demande = (espace) => espace.occupations.some((o) => o.statut === 'en_attente' && chevauche(o, creneau.debut, creneau.fin))
  const retenus = choisis.filter((num) => espaces?.some((e) => e.num_espace === num && e.disponible && !pris(e)))

  const choisirActivite = (event) => {
    const suivante = activites.find((a) => a.id === Number(event.target.value))
    setId(suivante.id)
    setCreneau({ debut: suivante.heure_debut, fin: suivante.heure_fin })
    setChoisis([])
  }
  const basculer = (num) => setChoisis((liste) => (liste.includes(num) ? liste.filter((n) => n !== num) : [...liste, num]))

  const submit = async (event) => {
    event.preventDefault()
    const { motivation } = Object.fromEntries(new FormData(event.currentTarget))
    setPending(true)
    setError(null)
    try {
      const { message } = await api.post('/reservations', {
        id_activite: id, espaces: retenus, heure_debut: creneau.debut, heure_fin: creneau.fin, motivation,
      })
      await onDone(message)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal title={t('Demander une salle')} description={t('Le {date}. L’administration ou la vie estudiantine confirme la demande.', { date: formatDate(activite.date) })} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="res-activite">{t('Activité')}</label>
          <select id="res-activite" value={id} onChange={choisirActivite}>
            {activites.map((a) => <option key={a.id} value={a.id}>{a.nom} — {a.organisateur}, {formatDate(a.date)}</option>)}
          </select>
        </div>
        <div className="form-grid">
          <TextField label={t('Début')} type="time" value={creneau.debut} onChange={(e) => setCreneau((c) => ({ ...c, debut: e.target.value }))} required />
          <TextField label={t('Fin')} type="time" value={creneau.fin} onChange={(e) => setCreneau((c) => ({ ...c, fin: e.target.value }))} required />
        </div>
        <fieldset className="cap-fieldset">
          <legend>{t('Espaces')}</legend>
          {!espaces && <p className="chart-empty">{t('Chargement…')}</p>}
          {espaces?.map((espace) => {
            const ferme = !espace.disponible || pris(espace)
            return (
              <label key={espace.num_espace} className={ferme ? 'checkbox room-option is-closed' : 'checkbox room-option'}>
                <input type="checkbox" disabled={ferme} checked={!ferme && choisis.includes(espace.num_espace)} onChange={() => basculer(espace.num_espace)} />
                <span><strong>{espace.num_espace}</strong> · {tn(espace.capacite, '{count} place', '{count} places')}</span>
                <small>{!espace.disponible ? t('Indisponible') : pris(espace) ? t('Déjà réservé') : demande(espace) ? t('Autre demande en attente') : ''}</small>
              </label>
            )
          })}
        </fieldset>
        <div className="field">
          <label htmlFor="res-motivation">{t('Motivation')}</label>
          <textarea id="res-motivation" name="motivation" rows={2} maxLength={500} required placeholder={t('Ex. Atelier pratique, besoin de postes informatiques')} />
        </div>
        <button type="submit" className="button button-primary button-wide" disabled={pending || retenus.length === 0}>
          <DoorOpen size={17} aria-hidden="true" /> {t('Envoyer la demande')}
        </button>
      </form>
    </Modal>
  )
}

function Motif({ refus, obligatoire, reservation, onClose, onDone }) {
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    const { commentaire } = Object.fromEntries(new FormData(event.currentTarget))
    setPending(true)
    try {
      const { message } = refus
        ? await api.post(`/reservations/${reservation.id}/decision`, { statut: 'refusee', commentaire })
        : await api.post(`/reservations/${reservation.id}/annulation`, { commentaire: commentaire || null })
      await onDone(message)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal
      title={refus ? t('Refuser la demande') : t('Annuler la réservation')}
      description={`${reservation.activite ?? ''} · ${reservation.espaces.map((e) => e.num_espace).join(', ')} · ${formatDate(reservation.date)}`}
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <div className="field">
          <label htmlFor="res-motif">{t('Motif')}{!obligatoire && <span className="optional"> {t('(facultatif)')}</span>}</label>
          <textarea id="res-motif" name="commentaire" rows={3} maxLength={1000} required={obligatoire} autoFocus />
        </div>
        <button type="submit" className="button button-danger button-wide" disabled={pending}>{t('Confirmer')}</button>
      </form>
    </Modal>
  )
}
