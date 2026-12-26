import { FileText, Printer } from 'lucide-react'
import { useEffect, useState } from 'react'
import { api } from '../lib/api.js'
import { t } from '../lib/i18n.js'
import Alert from './Alert.jsx'
import CompteRenduDialog from './CompteRenduDialog.jsx'
import { TextField } from './Field.jsx'
import Modal from './Modal.jsx'
import { useToast } from './useToast.js'

const TITRES = {
  realiser: 'Déclarer l’activité réalisée',
  annuler: 'Annuler l’activité',
  participants: 'Participants',
  documents: 'Documents de l’activité',
  compte_rendu: 'Compte rendu et liste des présents',
}

const DOCUMENTS = [
  { type: 'affiche', label: 'Affiche' },
  { type: 'liste', label: 'Liste des participants' },
  { type: 'rapport', label: 'Rapport d’activité' },
]

export default function ActiviteDialog({ mode, activite, onClose, onDone }) {
  const Contenu = {
    realiser: Realisation,
    annuler: Annulation,
    participants: Participants,
    documents: Documents,
    compte_rendu: CompteRenduDialog,
  }[mode]
  return (
    <Modal title={t(TITRES[mode])} description={`${activite.nom} · ${activite.club}`} onClose={onClose}>
      <Contenu activite={activite} onDone={onDone} />
    </Modal>
  )
}

function useEnvoi(onDone) {
  const { notify } = useToast()
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const envoyer = async (action) => {
    setPending(true)
    setError(null)
    try {
      const result = await action()
      notify(result.message)
      onDone(result)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return { error, setError, pending, envoyer }
}

function Realisation({ activite, onDone }) {
  const { error, pending, envoyer } = useEnvoi(onDone)
  const submit = (event) => {
    event.preventDefault()
    const { cout_reel: cout } = Object.fromEntries(new FormData(event.currentTarget))
    envoyer(() => api.post(`/activites/${activite.id_activite}/realisation`, { cout_reel: cout }))
  }
  return (
    <form className="act-form" onSubmit={submit}>
      <Alert>{error}</Alert>
      <TextField name="cout_reel" label={t('Coût réel (DH)')} type="number" min="0" step="0.01" defaultValue={activite.budget ?? ''} required autoFocus />
      <button type="submit" className="button button-primary" disabled={pending}>{t('Confirmer')}</button>
    </form>
  )
}

function Annulation({ activite, onDone }) {
  const { error, pending, envoyer } = useEnvoi(onDone)
  const submit = (event) => {
    event.preventDefault()
    const { commentaire } = Object.fromEntries(new FormData(event.currentTarget))
    envoyer(() => api.post(`/activites/${activite.id_activite}/annulation`, { commentaire }))
  }
  return (
    <form className="act-form" onSubmit={submit}>
      <Alert>{error}</Alert>
      <p>{t('Les salles demandées ou réservées seront libérées. Les organisateurs et les inscrits recevront un message.')}</p>
      <label>
        {t('Motif de l’annulation')}
        <textarea name="commentaire" rows={3} maxLength={1000} required autoFocus />
      </label>
      <button type="submit" className="button button-danger" disabled={pending}>{t('Annuler l’activité')}</button>
    </form>
  )
}

function Participants({ activite, onDone }) {
  const { error, setError, pending, envoyer } = useEnvoi(onDone)
  const [data, setData] = useState(null)
  const [presents, setPresents] = useState(new Set())

  useEffect(() => {
    let ignore = false
    api.get(`/activites/${activite.id_activite}/participants`)
      .then((result) => {
        if (ignore) return
        setData(result)
        setPresents(new Set(result.participants.map((p) => p.id)))
      })
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [activite.id_activite, setError])

  if (!data) return error ? <Alert>{error}</Alert> : <p className="chart-empty">{t('Chargement…')}</p>

  const basculer = (id) => setPresents((previous) => {
    const next = new Set(previous)
    if (!next.delete(id)) next.add(id)
    return next
  })
  const absents = data.participants.length - presents.size

  return (
    <div className="modal-form">
      <Alert>{error}</Alert>
      {data.participants.length === 0 && <p className="chart-empty">{t('Aucun inscrit pour le moment.')}</p>}
      {data.pointage && data.participants.length > 0 && (
        <p className="field-hint">{t('Décochez les absents, puis enregistrez : seuls les présents restent dans la liste.')}</p>
      )}
      <ul className="club-rows participants">
        {data.participants.map((p) => (
          <li key={p.id}>
            <span><strong>{p.prenom} {p.nom}</strong><small>{[p.apogee, p.niveau].filter(Boolean).join(' · ')}</small></span>
            {data.pointage && (
              <label className="checkbox">
                <input type="checkbox" checked={presents.has(p.id)} onChange={() => basculer(p.id)} aria-label={t('{nom} est présent', { nom: `${p.prenom} ${p.nom}` })} />
                <span>{t('Présent')}</span>
              </label>
            )}
          </li>
        ))}
      </ul>
      {data.pointage && data.participants.length > 0 && (
        <button
          type="button"
          className="button button-primary"
          disabled={pending || absents === 0}
          onClick={() => envoyer(() => api.put(`/activites/${activite.id_activite}/presences`, { presents: [...presents] }))}
        >
          {absents > 0 ? t('Enregistrer et retirer les absents ({nombre})', { nombre: absents }) : t('Tous présents')}
        </button>
      )}
    </div>
  )
}

function Documents({ activite }) {
  const [error, setError] = useState(null)
  const disponibles = DOCUMENTS.filter(({ type }) => type !== 'rapport' || ['realisee', 'archivee'].includes(activite.statut))

  const ouvrir = async (type) => {
    setError(null)
    const onglet = window.open('', '_blank')
    try {
      const { url } = await api.post(`/activites/${activite.id_activite}/documents`, { type })
      if (onglet) onglet.location.replace(url)
      else window.location.assign(url)
    } catch (failure) {
      onglet?.close()
      setError(failure.message)
    }
  }

  return (
    <div className="modal-form">
      <Alert>{error}</Alert>
      <ul className="club-rows">
        {disponibles.map(({ type, label }) => (
          <li key={type}>
            <span className="doc-type"><FileText size={18} aria-hidden="true" /> <strong>{t(label)}</strong></span>
            <button type="button" className="button button-outline button-sm" onClick={() => ouvrir(type)}>
              <Printer size={15} aria-hidden="true" /> {t('Imprimer / PDF')}
            </button>
          </li>
        ))}
      </ul>
    </div>
  )
}
