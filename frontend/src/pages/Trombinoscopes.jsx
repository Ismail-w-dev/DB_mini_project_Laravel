import { Pencil, Plus, Search, UserMinus, UserPlus, Users } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router'
import Alert from '../components/Alert.jsx'
import Avatar from '../components/Avatar.jsx'
import ConfirmDialog from '../components/ConfirmDialog.jsx'
import { TextField } from '../components/Field.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { estPresident } from '../lib/postes.js'
import { canPreside } from '../lib/validation.js'
import { t } from '../lib/i18n.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const POSTES = ['Président', 'Vice-président', 'Secrétaire général', 'Trésorier', 'Chargé de communication']

const initiales = (nom) => nom.split(/\s+/).map((mot) => mot[0]).join('').slice(0, 2).toUpperCase()

function Personne({ personne, children }) {
  return (
    <li className="trombi-card">
      <Avatar personne={personne} className="trombi-photo" />
      <strong>{personne.prenom} {personne.nom}</strong>
      {personne.fonction && <span className="trombi-role">{t(personne.fonction)}</span>}
      {personne.niveau && <small>{t(personne.niveau)}</small>}
      {children}
    </li>
  )
}

function Logo({ club }) {
  const image = club.logo && /^(\/|data:image\/)/.test(club.logo)
  return image
    ? <img className="trombi-logo" src={club.logo} alt="" />
    : <span className="trombi-logo" aria-hidden="true">{initiales(club.nom.replace(/^Club /, ''))}</span>
}

export default function Trombinoscopes() {
  usePageTitle(t('Trombinoscopes'))
  const { notify } = useToast()
  const [annee, setAnnee] = useState('')
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [dialogue, setDialogue] = useState(null)

  const charger = useCallback(() => api.get(`/trombinoscopes${annee ? `?annee=${annee}` : ''}`), [annee])

  useEffect(() => {
    let ignore = false
    charger()
      .then((result) => !ignore && setData(result))
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [charger])

  const terminer = async (message) => {
    notify(message)
    setDialogue(null)
    setData(await charger())
  }

  const retirer = async (membre) => {
    try {
      const { message } = await api.delete(`/ade/${data.ade.id}/membres/${membre.id}`)
      await terminer(message)
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  const gere = data?.peut_gerer && data.annee === data.annee_courante

  return (
    <div className="dash-page">
      <main className="account container">
        <div className="dash-top">
          <div>
            <h1>{t('Trombinoscopes')}</h1>
            <p className="dash-scope">{t('L’ADE et les bureaux des clubs, par année universitaire.')}</p>
          </div>
          {data && (
            <select className="admin-select" value={annee || data.annee} onChange={(event) => setAnnee(event.target.value)} aria-label={t('Année universitaire')}>
              {data.annees.map((label) => <option key={label}>{label}</option>)}
            </select>
          )}
        </div>

        <Alert>{error}</Alert>
        {!data && !error && <p className="chart-empty">{t('Chargement…')}</p>}

        {data && (
          <>
            <section className="panel dash-section" aria-label={t('ADE')}>
              <header className="panel-header panel-header-row">
                <div>
                  <h2>{t('ADE')} {data.annee}</h2>
                  {data.ade?.email && <p>{data.ade.email}</p>}
                </div>
                {gere && data.ade && (
                  <div className="row-actions">
                    <button type="button" className="button button-quiet button-sm" onClick={() => setDialogue({ type: 'email' })}><Pencil size={15} aria-hidden="true" /> {t('E-mail')}</button>
                    <button type="button" className="button button-primary button-sm" onClick={() => setDialogue({ type: 'membre' })}><UserPlus size={15} aria-hidden="true" /> {t('Ajouter à l’ADE')}</button>
                  </div>
                )}
              </header>
              {!data.ade && (
                <div className="empty-state">
                  <Users size={28} aria-hidden="true" />
                  <p>{t('Aucune ADE enregistrée pour {annee}.', { annee: data.annee })}</p>
                  {gere && <button type="button" className="button button-primary" onClick={() => setDialogue({ type: 'email' })}><Plus size={17} aria-hidden="true" /> {t('Créer l’ADE {annee}', { annee: data.annee })}</button>}
                </div>
              )}
              {data.ade?.membres.length === 0 && <p className="chart-empty">{t('L’ADE n’a pas encore de membre.')}</p>}
              <ul className="trombi">
                {data.ade?.membres.map((m) => (
                  <Personne key={m.id} personne={m}>
                    {gere && (
                      <span className="trombi-actions">
                        <button type="button" className="button button-quiet button-sm" onClick={() => setDialogue({ type: 'membre', membre: m })} aria-label={t('Modifier le poste de {nom}', { nom: `${m.prenom} ${m.nom}` })}><Pencil size={15} aria-hidden="true" /></button>
                        <button type="button" className="button button-quiet button-sm" onClick={() => setDialogue({ type: 'retrait', membre: m })} aria-label={t('Retirer {nom} de l’ADE', { nom: `${m.prenom} ${m.nom}` })}><UserMinus size={15} aria-hidden="true" /></button>
                      </span>
                    )}
                  </Personne>
                ))}
              </ul>
            </section>

            {data.clubs.map((club) => <Club key={club.id} club={club} annee={data.annee} courante={data.annee === data.annee_courante} />)}
          </>
        )}
      </main>

      {dialogue?.type === 'email' && <EmailDialogue ade={data.ade} annee={data.annee} onClose={() => setDialogue(null)} onDone={terminer} />}
      {dialogue?.type === 'retrait' && (
        <ConfirmDialog title={t('Retirer de l’ADE')} confirm={t('Retirer')} danger onClose={() => setDialogue(null)} onConfirm={() => retirer(dialogue.membre)}>
          {t('{nom} perdra immédiatement ses droits de membre de l’ADE.', { nom: `${dialogue.membre.prenom} ${dialogue.membre.nom}` })}
        </ConfirmDialog>
      )}
      {dialogue?.type === 'membre' && <MembreDialogue ade={data.ade} membre={dialogue.membre} onClose={() => setDialogue(null)} onDone={terminer} />}
    </div>
  )
}

function Club({ club, annee, courante }) {
  const [membres, setMembres] = useState(null)
  const { notify } = useToast()
  const auBureau = new Set(club.bureau.map((m) => m.id))

  const basculer = async () => {
    if (membres) {
      setMembres(null)
      return
    }
    try {
      setMembres((await api.get(`/trombinoscopes/clubs/${club.id}`)).membres)
    } catch (failure) {
      notify(failure.message, 'error')
    }
  }

  return (
    <section className="panel dash-section" aria-label={club.nom}>
      <header className="panel-header panel-header-row">
        <div className="trombi-club">
          <Logo club={club} />
          <div>
            <h2>{club.membres_visibles ? <Link to={`/clubs/${club.id}`}>{club.nom}</Link> : club.nom}</h2>
            <p>
              {t(club.categorie)}
              {courante && club.bureau.length === 0 && <> · <span className="badge badge-warn">{t('Bureau en cours de renouvellement')}</span></>}
            </p>
          </div>
        </div>
        {club.membres_visibles && courante && (
          <button type="button" className="button button-outline button-sm" aria-expanded={Boolean(membres)} onClick={basculer}>
            <Users size={15} aria-hidden="true" /> {membres ? t('Masquer les membres') : t('Voir les membres')}
          </button>
        )}
      </header>
      {club.bureau.length === 0 && <p className="chart-empty">{t('Aucun bureau renseigné pour {annee}.', { annee })}</p>}
      <ul className="trombi">
        {club.bureau.map((m) => <Personne key={m.id} personne={m} />)}
        {membres?.filter((m) => !auBureau.has(m.id)).map((m) => <Personne key={m.id} personne={{ ...m, fonction: 'Membre' }} />)}
      </ul>
    </section>
  )
}

function EmailDialogue({ ade, annee, onClose, onDone }) {
  const [error, setError] = useState(null)
  const submit = async (event) => {
    event.preventDefault()
    const values = Object.fromEntries(new FormData(event.currentTarget))
    try {
      const { message } = ade ? await api.put(`/ade/${ade.id}`, values) : await api.post('/ade', values)
      await onDone(message)
    } catch (failure) {
      setError(failure.message)
    }
  }
  return (
    <Modal title={ade ? t('E-mail de l’ADE') : t('Créer l’ADE {annee}', { annee })} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        <TextField name="email_ade" type="email" label={t('E-mail de l’ADE')} defaultValue={ade?.email ?? ''} maxLength={150} required autoFocus />
        <button type="submit" className="button button-primary button-wide">{t('Enregistrer')}</button>
      </form>
    </Modal>
  )
}

function MembreDialogue({ ade, membre, onClose, onDone }) {
  const [q, setQ] = useState('')
  const [resultats, setResultats] = useState([])
  const [searching, setSearching] = useState(false)
  const [searchedQuery, setSearchedQuery] = useState('')
  const [choisi, setChoisi] = useState(membre ?? null)
  const [error, setError] = useState(null)
  const [poste, setPoste] = useState(membre?.fonction ?? '')
  const wrongYear = estPresident(poste) && choisi && !canPreside(choisi.niveau)
  const trimmed = q.trim()

  useEffect(() => {
    if (trimmed.length < 1 || !ade?.id) return undefined
    let ignore = false
    const timer = setTimeout(() => {
      setSearching(true)
      api.get(`/ade/${ade.id}/candidats?q=${encodeURIComponent(trimmed)}`)
        .then((result) => {
          if (ignore) return
          setResultats(Array.isArray(result?.data) ? result.data : [])
          setSearchedQuery(trimmed)
          setError(null)
        })
        .catch((failure) => {
          if (!ignore) setError(failure.message)
        })
        .finally(() => {
          if (!ignore) setSearching(false)
        })
    }, 180)
    return () => {
      ignore = true
      clearTimeout(timer)
    }
  }, [trimmed, ade?.id])

  const affiches = trimmed.length >= 1 ? resultats : []
  const notFound = trimmed.length >= 1 && !searching && searchedQuery === trimmed && affiches.length === 0

  const submit = async (event) => {
    event.preventDefault()
    if (!choisi) {
      if (affiches.length === 1 && affiches[0].eligible !== false) {
        setChoisi(affiches[0])
        setError(null)
        return
      }
      if (notFound) {
        setError(t('Étudiant introuvable.'))
        return
      }
      setError(t('Sélectionnez un étudiant dans la liste.'))
      return
    }
    try {
      const { message } = await api.put(`/ade/${ade.id}/membres`, { id_utilisateur: choisi.id, poste })
      await onDone(message)
    } catch (failure) {
      setError(failure.message)
    }
  }

  return (
    <Modal title={membre ? t('Modifier le poste') : t('Ajouter à l’ADE')} description={choisi ? undefined : t('Cherchez un étudiant par nom, prénom, e-mail ou numéro Apogée.')} onClose={onClose}>
      <form className="modal-form" onSubmit={submit}>
        <Alert>{error}</Alert>
        {!choisi && (
          <>
            <div className="club-search">
              <Search size={16} aria-hidden="true" />
              <input
                value={q}
                onChange={(event) => {
                  setQ(event.target.value)
                  setError(null)
                }}
                placeholder={t('Nom, prénom, e-mail ou Apogée…')}
                aria-label={t('Rechercher un étudiant')}
                autoFocus
              />
            </div>
            {searching && trimmed.length >= 1 && <p className="chart-empty">{t('Recherche…')}</p>}
            {notFound && <p className="chart-empty">{t('Étudiant introuvable.')}</p>}
            <ul className="club-rows">
              {affiches.map((e) => (
                <li key={e.id}>
                  <span>
                    <strong>{e.prenom} {e.nom}</strong>
                    <small>{[e.apogee, e.niveau].filter(Boolean).join(' · ')}</small>
                    {e.eligible === false && <small className="badge badge-warn">{e.niveau ? t('Dernière année — non éligible') : t('Niveau non renseigné')}</small>}
                  </span>
                  <button
                    type="button"
                    className="button button-outline button-sm"
                    disabled={e.eligible === false}
                    onClick={() => {
                      setChoisi(e)
                      setError(null)
                    }}
                  >
                    {t('Choisir')}
                  </button>
                </li>
              ))}
            </ul>
          </>
        )}
        {choisi && (
          <>
            <p><strong>{choisi.prenom} {choisi.nom}</strong>{choisi.niveau && `, ${choisi.niveau}`}</p>
            <TextField name="poste" label={t('Poste')} list="ade-postes" value={poste} onChange={(event) => setPoste(event.target.value)} error={wrongYear ? t('Le président de l’ADE doit être en 2e année du cycle d’ingénieur.') : null} maxLength={50} required autoFocus />
            <datalist id="ade-postes">{POSTES.map((poste) => <option key={poste} value={poste} label={t(poste)} />)}</datalist>
            <button type="submit" className="button button-primary button-wide" disabled={!poste.trim() || wrongYear}>{t('Enregistrer')}</button>
          </>
        )}
      </form>
    </Modal>
  )
}
