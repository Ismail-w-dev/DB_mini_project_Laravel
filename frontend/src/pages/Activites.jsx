import { Plus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
<<<<<<< HEAD
=======
import AppHeader from '../components/AppHeader.jsx'
>>>>>>> 4d04360 (club workflow)
import { TextField } from '../components/Field.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDate, formatMoney, formatTimeRange } from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import '../activites.css'

const STATUTS = {
  en_attente: 'En attente',
  validee: 'Validée',
  refusee: 'Refusée',
  realisee: 'Réalisée',
  archivee: 'Archivée',
  annulee: 'Annulée',
}

const STUDENT_STATUTS = ['validee', 'realisee', 'archivee']

function localToday() {
  const now = new Date()
  return [now.getFullYear(), now.getMonth() + 1, now.getDate()].map((n) => String(n).padStart(2, '0')).join('-')
}

function formatPlace(activity) {
  const room = activity.salle
    ? `${activity.salle}${activity.salle_demandee ? ' (demandée)' : ''}`
    : null
  const parts = [activity.lieu, room].filter(Boolean)
  return parts.length > 0 ? parts.join(' · ') : 'Lieu à préciser'
}

function Proposition({ clubs, activite, pending, submit }) {
  const disponibles = clubs.filter((club) => !club.blocage)
  return (
    <form className="act-form" onSubmit={submit}>
      <label>
        Club
        <select name="id_club" required defaultValue={activite?.id_club}>
          {disponibles
            .filter((c) => !activite || c.id === activite.id_club)
            .map((c) => (
              <option key={c.id} value={c.id}>{c.nom}</option>
            ))}
        </select>
      </label>
      <TextField name="nom" label="Nom de l’activité" defaultValue={activite?.nom} required maxLength={50} />
      <label>
        Description
        <textarea name="description" rows={3} defaultValue={activite?.description} required maxLength={2000} />
      </label>
      <TextField
        name="date_activite"
        label="Date"
        type="date"
        min={localToday()}
        defaultValue={activite?.date_activite ?? ''}
        required
      />
      <div className="act-times">
        <TextField name="heure_debut" label="Début" type="time" defaultValue={activite?.heure_debut?.slice(0, 5)} required />
        <TextField name="heure_fin" label="Fin" type="time" defaultValue={activite?.heure_fin?.slice(0, 5)} required />
      </div>
      <TextField
        name="lieu"
        label="Lieu hors campus"
        optional
        hint="Laissez vide pour une activité sur campus (aucune salle n’est réservée ici)."
        defaultValue={activite?.lieu ?? ''}
        maxLength={50}
      />
      <TextField name="budget" label="Budget (DH)" type="number" min="0" step="0.01" defaultValue={activite?.budget} required />
      <button type="submit" className="button button-primary" disabled={pending}>
        {activite ? 'Enregistrer les modifications' : 'Soumettre au responsable'}
      </button>
    </form>
  )
}

export default function Activites() {
  usePageTitle('Activités')
  const { user } = useAuth()
  const responsable = user.role === 'responsable_vie_estudiantine'
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [filtre, setFiltre] = useState(responsable ? 'en_attente' : '')
  const [modal, setModal] = useState(null)
  const [pending, setPending] = useState(false)
  const [formError, setFormError] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    let ignore = false
    api.get('/activites')
      .then((result) => {
        if (!ignore) setData(result)
      })
      .catch((e) => {
        if (!ignore) setError(e.message)
      })
    return () => {
      ignore = true
    }
  }, [revision])

  function reload() {
    setError('')
    setData(null)
    setRevision((n) => n + 1)
  }

  function ouvrir(mode, activite = null) {
    setFormError('')
    setModal({ mode, activite })
  }

  async function submit(event) {
    event.preventDefault()
    if (pending) return
    const values = Object.fromEntries(new FormData(event.currentTarget))
    if (modal.mode !== 'decision' && typeof values.lieu === 'string' && values.lieu.trim() === '') {
      values.lieu = null
    }
    const id = modal.activite?.id_activite
    setPending(true)
    setFormError('')
    try {
      let result
      if (modal.mode === 'decision') {
        result = await api.post(`/activites/${id}/decision`, values)
      } else if (modal.mode === 'modifier') {
        result = await api.put(`/activites/${id}`, values)
      } else {
        result = await api.post('/activites', values)
      }
      notify(result.message)
      setModal(null)
      if (modal.mode !== 'decision') setFiltre('en_attente')
<<<<<<< HEAD
      if (result.activite) {
        const updated = result.activite
        setData((prev) => {
          if (!prev) return prev
          let nextList
          if (modal.mode === 'creer') {
            nextList = [updated, ...prev.activites]
          } else {
            nextList = prev.activites.map((item) => (
              item.id_activite === updated.id_activite ? { ...item, ...updated } : item
            ))
          }
          nextList.sort((a, b) => (
            String(b.date_activite ?? '').localeCompare(String(a.date_activite ?? ''))
            || b.id_activite - a.id_activite
          ))
          return { ...prev, activites: nextList }
        })
      } else {
        reload()
      }
=======
      reload()
>>>>>>> 4d04360 (club workflow)
    } catch (e) {
      if (e.status === 409) {
        setModal(null)
        notify(e.message, 'error')
        reload()
      } else {
        setFormError(e.message)
      }
    } finally {
      setPending(false)
    }
  }

  const clubs = data?.clubs ?? []
  const statusOptions = data?.is_student
    ? STUDENT_STATUTS.map((key) => [key, STATUTS[key]])
    : Object.entries(STATUTS)
  const liste = data?.activites.filter((a) => !filtre || a.statut === filtre) ?? []

  return (
<<<<<<< HEAD
=======
    <>
      <AppHeader />
>>>>>>> 4d04360 (club workflow)
      <main className="activites">
        <div className="act-heading">
          <h1>Activités</h1>
          {clubs.some((c) => !c.blocage) && (
            <button type="button" className="button button-primary" onClick={() => ouvrir('creer')}>
              <Plus size={18} aria-hidden="true" /> Proposer une activité
            </button>
          )}
        </div>
        {clubs.filter((c) => c.blocage).map((c) => <Alert key={c.id}>{c.nom} — {c.blocage}</Alert>)}
        <Alert>{error}</Alert>
        {error && <button type="button" className="button button-outline" onClick={reload}>Réessayer</button>}
        {!data && !error && <p role="status">Chargement…</p>}
        {data && (
          <>
            <div className="act-heading">
              <select aria-label="Filtrer par statut" value={filtre} onChange={(e) => setFiltre(e.target.value)}>
                <option value="">Tous les statuts</option>
                {statusOptions.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
              </select>
              <button type="button" className="button button-quiet" onClick={reload}>Actualiser</button>
            </div>
            {liste.length === 0 && <p>Aucune activité pour cette sélection.</p>}
            {liste.map((a) => (
              <article key={a.id_activite}>
                <div className="act-heading">
                  <strong>{a.club}</strong>
                  <span className={`act-status ${a.statut}`}>{STATUTS[a.statut] ?? a.statut}</span>
                </div>
                <h2>{a.nom}</h2>
                <p>
                  {[
                    a.date_activite ? formatDate(a.date_activite) : 'Date à préciser',
                    formatTimeRange(a.heure_debut, a.heure_fin),
                    formatPlace(a),
                  ].filter(Boolean).join(' · ')}
                </p>
                {a.description && <p>{a.description}</p>}
                {a.budget != null && <p>Budget demandé · {formatMoney(a.budget)}</p>}
                {a.commentaire && (
                  <p>
                    <strong>{a.statut === 'refusee' ? 'Motif du refus' : 'Commentaire'}</strong> — {a.commentaire}
                  </p>
                )}
                {a.modifiable && (
                  <button type="button" className="button button-outline" onClick={() => ouvrir('modifier', a)}>Modifier</button>
                )}
                {responsable && a.statut === 'en_attente' && (
                  <button type="button" className="button button-primary" onClick={() => ouvrir('decision', a)}>Examiner</button>
                )}
              </article>
            ))}
          </>
        )}
        {modal && (
          <Modal
            title={{ creer: 'Proposer une activité', modifier: 'Modifier la proposition', decision: 'Examiner la proposition' }[modal.mode]}
            onClose={() => setModal(null)}
            dismissible={!pending}
          >
            <Alert>{formError}</Alert>
            {modal.mode === 'decision' ? (
              <form className="act-form" onSubmit={submit}>
                <strong>{modal.activite.nom} · {modal.activite.club}</strong>
                <label>
                  Décision
                  <select name="statut" required defaultValue="">
                    <option value="" disabled>Choisir une décision</option>
                    <option value="validee">Valider</option>
                    <option value="refusee">Refuser</option>
                  </select>
                </label>
                <label>
                  Commentaire (obligatoire en cas de refus)
                  <textarea name="commentaire" rows={3} maxLength={1000} />
                </label>
                <button type="submit" className="button button-primary" disabled={pending}>Confirmer la décision</button>
              </form>
            ) : (
              <Proposition
                key={modal.activite?.id_activite ?? 'new'}
                clubs={clubs}
                activite={modal.activite}
                submit={submit}
                pending={pending}
              />
            )}
          </Modal>
        )}
      </main>
<<<<<<< HEAD
=======
    </>
>>>>>>> 4d04360 (club workflow)
  )
}
