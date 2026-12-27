import { Search } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { api } from '../../lib/api.js'
import { findFiliere } from '../../lib/filieres.js'
import { t } from '../../lib/i18n.js'
import { NIVEAUX_GROUPS } from '../../lib/validation.js'
import Alert from '../Alert.jsx'
import { SelectField } from '../Field.jsx'
import Modal from '../Modal.jsx'
import { useToast } from '../useToast.js'
import ImportPanel from './ImportPanel.jsx'
import Register from './Register.jsx'

const STATUSES = [
  { id: 'all', label: 'Tous' },
  { id: 'registered', label: 'Compte actif' },
  { id: 'pending', label: 'Pas encore activé' },
]

function rosterPath({ query, status, filiere }) {
  const params = new URLSearchParams()
  if (query.trim()) params.set('q', query.trim())
  if (status !== 'all') params.set('status', status)
  if (filiere) params.set('filiere', filiere)
  return `/admin/roster?${params}`
}

export default function RosterPanel({ filiere, onClearFiliere, onChanged }) {
  const selected = filiere ? findFiliere(filiere) : null
  const { notify } = useToast()
  const [rows, setRows] = useState([])
  const [summary, setSummary] = useState(null)
  const [query, setQuery] = useState('')
  const [status, setStatus] = useState('all')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const [entryModal, setEntryModal] = useState(false)
  const [importOpen, setImportOpen] = useState(false)

  const load = useCallback(async () => {
    const res = await api.get(rosterPath({ query, status, filiere }))
    setRows(res.data)
    setSummary(res.summary)
    setError(null)
  }, [query, status, filiere])

  useEffect(() => {
    let ignore = false
    const timer = setTimeout(() => {
      api.get(rosterPath({ query, status, filiere }))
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
  }, [query, status, filiere])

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
    <section aria-labelledby="gc-roster">
      <div className="gc-head">
        <h2 id="gc-roster">{selected ? selected.name : t('Liste de la scolarité')}</h2>
        <div className="gc-filters">
          <button type="button" className="button button-outline button-sm" onClick={() => setEntryModal(true)}>{t('Ajouter un étudiant')}</button>
          <button type="button" className="button button-primary button-sm" aria-expanded={importOpen} onClick={() => setImportOpen(!importOpen)}>
            {importOpen ? t('Fermer l’import') : t('Importer une liste')}
          </button>
        </div>
      </div>

      {importOpen && (
        <ImportPanel
          summary={summary}
          onImported={async (message) => {
            notify(message, 'success')
            await Promise.all([load(), onChanged()])
          }}
        />
      )}

      {!importOpen && <Alert>{error}</Alert>}

      <div className="gc-filters gc-filters-row">
        <div className="dash-search">
          <Search size={16} aria-hidden="true" />
          <input
            type="search"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder={t('Nom, e-mail ou Apogée')}
            aria-label={t('Rechercher dans la liste officielle')}
          />
        </div>
        <div className="gc-switch" role="group" aria-label={t('Filtrer par statut d’inscription')}>
          {STATUSES.map(({ id, label }) => (
            <button key={id} type="button" aria-pressed={status === id} onClick={() => setStatus(id)}>{t(label)}</button>
          ))}
        </div>
        {selected && <button type="button" className="link-button" onClick={onClearFiliere}>{t('Voir toutes les filières')}</button>}
      </div>

      {loading ? <p className="gc-empty">{t('Chargement…')}</p> : (
        <>
          <Register
            rows={rows}
            empty={summary?.total === 0
              ? t('La liste est vide. Importez le fichier de la scolarité pour commencer.')
              : t('Aucune entrée trouvée dans la liste officielle.')}
            sortName={(row) => row.nom ?? row.email}
            renderName={(row) => <><strong>{row.nom}</strong> {row.prenom}</>}
            renderFacts={(row) => row.niveau}
            renderNote={(row) => (row.registered ? null : <span className="gc-flag">{t('Pas encore activé')}</span>)}
            renderDetails={(row) => (
              <>
                <dl>
                  <div><dt>{t('Adresse e-mail')}</dt><dd>{row.email}</dd></div>
                  <div><dt>{t('Apogée')}</dt><dd>{row.apogee}</dd></div>
                  <div><dt>{t('Année universitaire')}</dt><dd>{row.annee_universitaire}</dd></div>
                  <div><dt>{t('Compte')}</dt><dd>{row.registered ? t('Actif') : t('Pas encore activé')}</dd></div>
                </dl>
                <div className="reg-actions">
                  <button type="button" className="button button-danger-outline button-sm" onClick={() => handleDelete(row)}>{t('Retirer de la liste')}</button>
                </div>
              </>
            )}
          />
          {rows.length === 300 && <p className="gc-empty">{t('Seuls les 300 premiers étudiants sont affichés. Utilisez la recherche ou choisissez une filière.')}</p>}
        </>
      )}

      {entryModal && (
        <RosterEntryModal
          onClose={() => setEntryModal(false)}
          onSaved={async (res) => {
            setEntryModal(false)
            const removed = res.retires?.length > 0
              ? ` ${t('Retirés de leur bureau : {liste}.', { liste: res.retires.map((seat) => `${seat.nom} (${t(seat.fonction)}, ${seat.lieu})`).join(', ') })}`
              : ''
            notify(`${res.message}${removed}`, 'success')
            await Promise.all([load(), onChanged()])
          }}
        />
      )}
    </section>
  )
}

function RosterEntryModal({ onClose, onSaved }) {
  const [email, setEmail] = useState('')
  const [prenom, setPrenom] = useState('')
  const [nom, setNom] = useState('')
  const [apogee, setApogee] = useState('')
  const [niveau, setNiveau] = useState('')
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const submit = async (event) => {
    event.preventDefault()
    setPending(true)
    setError(null)
    try {
      const res = await api.post('/admin/roster', { email: email.trim(), prenom: prenom.trim(), nom: nom.trim(), apogee: apogee.trim(), niveau })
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
      description={t('L’étudiant pourra ensuite activer son compte avec cette adresse. Sans nom ni prénom, ils sont déduits de l’adresse.')}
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
        <div className="form-grid">
          <div className="field">
            <label htmlFor="roster-prenom">{t('Prénom')} <span className="optional">{t('(facultatif)')}</span></label>
            <input id="roster-prenom" type="text" value={prenom} onChange={(e) => setPrenom(e.target.value)} maxLength={50} />
          </div>
          <div className="field">
            <label htmlFor="roster-nom">{t('Nom')} <span className="optional">{t('(facultatif)')}</span></label>
            <input id="roster-nom" type="text" value={nom} onChange={(e) => setNom(e.target.value)} maxLength={50} />
          </div>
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
