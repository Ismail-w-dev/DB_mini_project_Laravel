import { Inbox, RotateCw, Search } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import Alert from '../components/Alert.jsx'
import ActiviteCard, { Demande } from '../components/activites/ActiviteCard.jsx'
import Presidence from '../components/activites/Presidence.jsx'
import { aTraiter, estPlein, STATUTS } from '../components/activites/statuts.js'
import ActiviteDialog from '../components/ActiviteDialog.jsx'
import ConfirmDialog from '../components/ConfirmDialog.jsx'
import { TextField } from '../components/Field.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatMoney, localToday } from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t, tn } from '../lib/i18n.js'

const PAR_PAGE = 15

const TITRES = {
  creer: 'Proposer une activité',
  modifier: 'Modifier la proposition',
  resoumettre: 'Corriger la proposition',
  decider: 'Examiner la proposition',
}

const PDF_MAX = 3 * 1024 * 1024

const CHEMINS = { decider: 'decision', resoumettre: 'resoumission' }
const PROPOSITIONS = ['creer', 'modifier', 'resoumettre']

const cleOrganisateur = (activite) => (activite.is_ade ? `ade:${activite.id_ade}` : `club:${activite.id_club}`)

function Proposition({ clubs, ade, activite, mode, pending, submit }) {
  const disponible = (organisateur) => (mode === 'creer' ? !estPlein(organisateur) : true)
  const organisateurs = [
    ...clubs.filter((club) => !club.blocage && disponible(club)).map((club) => ({ cle: `club:${club.id}`, nom: club.nom })),
    ...(ade && !ade.blocage && disponible(ade) ? [{ cle: `ade:${ade.id}`, nom: ade.nom }] : []),
  ].filter(({ cle }) => !activite || cle === cleOrganisateur(activite))
  const aujourdhui = localToday()
  return (
    <form className="act-form" onSubmit={submit}>
      {mode === 'resoumettre' && (
        <p className="field-hint">
          {activite?.commentaire && <><strong>{t('Motif du refus')}</strong> — {activite.commentaire}<br /></>}
          {t('Modifiez au moins un élément avant de soumettre à nouveau.')}
          {activite?.resoumissions_restantes != null && (
            <> ({tn(activite.resoumissions_restantes, '{count} nouvelle soumission restante', '{count} nouvelles soumissions restantes')})</>
          )}
        </p>
      )}
      <label>
        {t('Organisateur')}
        <select name="organisateur" required defaultValue={organisateurs[0]?.cle}>
          {organisateurs.map(({ cle, nom }) => <option key={cle} value={cle}>{nom}</option>)}
        </select>
      </label>
      {mode === 'creer' && (
        <p className="field-hint">{t('Votre demande passe par la marraine ou le parrain, l’ADE, puis la vie estudiantine. Vous suivez chaque étape sur cette page.')}</p>
      )}
      <TextField name="nom" label={t('Nom de l’activité')} defaultValue={activite?.nom} required maxLength={50} />
      <label>
        {t('Description')}
        <textarea name="description" rows={3} defaultValue={activite?.description} required maxLength={2000} />
      </label>
      <div className="act-times">
        <TextField
          name="date_activite"
          label={t('Date')}
          type="date"
          min={aujourdhui}
          defaultValue={activite?.date_activite ?? ''}
          required
        />
        <TextField name="heure_debut" label={t('Début')} type="time" defaultValue={activite?.heure_debut?.slice(0, 5)} required />
        <TextField name="heure_fin" label={t('Fin')} type="time" defaultValue={activite?.heure_fin?.slice(0, 5)} required />
      </div>
      <TextField
        name="lieu"
        label={t('Lieu hors campus')}
        optional
        hint={t('Laissez vide pour une activité sur campus (la salle se demande dans la page Salles).')}
        defaultValue={activite?.lieu ?? ''}
        maxLength={50}
      />
      <TextField name="budget" label={t('Budget (DH)')} type="number" min="0" step="0.01" defaultValue={activite?.budget} required />
      <TextField
        name="demande_pdf"
        label={t('Demande complète (PDF, 3 Mo maximum)')}
        type="file"
        accept=".pdf,application/pdf"
        required={mode !== 'modifier' && !activite?.demande}
        hint={activite?.demande ? t('Laissez vide pour garder le fichier actuel : {nom}', { nom: activite.demande.nom }) : undefined}
      />
      <button type="submit" className="button button-primary" disabled={pending}>
        {pending ? t('Envoi…') : mode === 'modifier' ? t('Enregistrer les modifications') : t('Soumettre la demande')}
      </button>
    </form>
  )
}

export default function Activites() {
  usePageTitle(t('Activités'))
  const { notify } = useToast()
  const [searchParams, setSearchParams] = useSearchParams()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [choix, setChoix] = useState(null)
  const [recherche, setRecherche] = useState('')
  const [visibles, setVisibles] = useState(PAR_PAGE)
  const [modal, setModal] = useState(null)
  const [pending, setPending] = useState(false)
  const [formError, setFormError] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    let ignore = false
    api.get('/activites')
      .then((result) => {
        if (!ignore) {
          setData(result)
          setError('')
        }
      })
      .catch((e) => {
        if (!ignore) setError(e.message)
      })
    return () => {
      ignore = true
    }
  }, [revision])

  const reload = () => setRevision((n) => n + 1)

  const clubs = data?.clubs ?? []
  const ade = data?.ade ?? null
  const peutProposer = data?.circuit_actif !== false
    && [...clubs, ade].some((organisateur) => organisateur && !organisateur.blocage && !estPlein(organisateur))
  const actif = modal ?? (searchParams.has('proposer') && peutProposer ? { mode: 'creer', activite: null } : null)

  const activites = data?.activites ?? []
  const nombreATraiter = activites.filter(aTraiter).length
  const decideur = activites.some((a) => a.actions?.includes('decider'))
  const filtre = choix === 'a_traiter' && nombreATraiter === 0 ? '' : choix ?? (decideur ? 'a_traiter' : '')
  const comptes = activites.reduce((total, a) => ({ ...total, [a.statut]: (total[a.statut] ?? 0) + 1 }), {})
  const onglets = [
    ...(nombreATraiter > 0 ? [{ id: 'a_traiter', label: 'À traiter', nombre: nombreATraiter }] : []),
    { id: '', label: 'Toutes', nombre: activites.length },
    ...Object.entries(STATUTS)
      .filter(([id]) => comptes[id] > 0 || id === filtre)
      .map(([id, label]) => ({ id, label, nombre: comptes[id] ?? 0 })),
  ]
  const besoin = recherche.trim().toLowerCase()
  const liste = activites.filter((a) => (
    (!filtre || (filtre === 'a_traiter' ? aTraiter(a) : a.statut === filtre))
    && (!besoin || [a.nom, a.club, a.lieu, a.salle].some((texte) => String(texte ?? '').toLowerCase().includes(besoin)))
  ))

  function setFiltre(id) {
    setChoix(id)
    setVisibles(PAR_PAGE)
  }

  function ouvrir(mode, activite = null) {
    setFormError('')
    setModal({ mode, activite })
  }

  function fermer() {
    setModal(null)
    setFormError('')
    if (searchParams.has('proposer')) setSearchParams({}, { replace: true })
  }

  async function submit(event) {
    event.preventDefault()
    if (pending) return
    const form = new FormData(event.currentTarget)
    let values = Object.fromEntries(form)
    if (PROPOSITIONS.includes(actif.mode)) {
      const [type, organisateur] = values.organisateur.split(':')
      form.delete('organisateur')
      form.set(type === 'ade' ? 'id_ade' : 'id_club', organisateur)
      const pdf = values.demande_pdf
      if (!pdf?.size) form.delete('demande_pdf')
      else if (pdf.size > PDF_MAX || !pdf.name.toLowerCase().endsWith('.pdf')) {
        setFormError(t('La demande doit être un fichier PDF valide de 3 Mo maximum.'))
        return
      }
      // PHP only reads uploaded files on POST, so an edit is a POST that Laravel handles as PUT.
      if (actif.mode === 'modifier') form.set('_method', 'PUT')
      values = form
    }
    const id = actif.activite?.id_activite
    setPending(true)
    setFormError('')
    try {
      let result
      if (CHEMINS[actif.mode]) {
        result = await api.post(`/activites/${id}/${CHEMINS[actif.mode]}`, values)
      } else if (actif.mode === 'modifier') {
        result = await api.post(`/activites/${id}`, values)
      } else {
        result = await api.post('/activites', values)
      }
      notify(result.message)
      fermer()
      if (actif.mode !== 'decider') setFiltre('en_attente')
      // A decision can change what the user may still see and download.
      if (result.activite && actif.mode !== 'decider') {
        const updated = result.activite
        setData((prev) => {
          if (!prev) return prev
          let nextList
          if (actif.mode === 'creer') {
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
          const nextClubs = typeof result.en_attente === 'number' && !updated.is_ade
            ? prev.clubs.map((club) => (club.id === updated.id_club ? { ...club, en_attente: result.en_attente } : club))
            : prev.clubs
          const nextAde = typeof result.en_attente === 'number' && updated.is_ade && prev.ade
            ? { ...prev.ade, en_attente: result.en_attente }
            : prev.ade
          return { ...prev, activites: nextList, clubs: nextClubs, ade: nextAde }
        })
      } else {
        reload()
      }
    } catch (e) {
      if (e.status === 409) {
        fermer()
        notify(e.message, 'error')
        reload()
      } else {
        setFormError(e.message)
      }
    } finally {
      setPending(false)
    }
  }

  async function agir(chemin, activite, methode = 'post') {
    setPending(true)
    try {
      const result = await api[methode](`/activites/${activite.id_activite}/${chemin}`)
      notify(result.message)
      if (chemin === 'inscription') {
        setData((prev) => ({
          ...prev,
          activites: prev.activites.map((item) => (
            item.id_activite === activite.id_activite
              ? { ...item, inscrit: !activite.inscrit, inscrits: Math.max(0, item.inscrits + (activite.inscrit ? -1 : 1)) }
              : item
          )),
        }))
      } else {
        reload()
      }
    } catch (e) {
      notify(e.message, 'error')
      reload()
    } finally {
      setPending(false)
      setModal(null)
    }
  }

  const terminer = () => {
    fermer()
    reload()
  }

  return (
    <div className="dash-page">
      <main className="account container activites">
        <div className="dash-top">
          <div>
            <h1>{t('Activités')}</h1>
            <p className="dash-scope">
              {t(clubs.length > 0 || ade
                ? 'Proposez vos activités et suivez chaque étape de leur validation.'
                : data?.is_student
                  ? 'Les activités de vos clubs et de l’ADE. Inscrivez-vous jusqu’au jour même.'
                  : 'Les demandes des clubs et de l’ADE, de la proposition au compte rendu.')}
            </p>
          </div>
          <button type="button" className="button button-quiet button-sm" onClick={reload}>
            <RotateCw size={15} aria-hidden="true" /> {t('Actualiser')}
          </button>
        </div>

        {error && (
          <Alert action={<button type="button" className="button button-outline button-sm" onClick={reload}>{t('Réessayer')}</button>}>{error}</Alert>
        )}

        {!data && !error && (
          <div role="status">
            <span className="sr-only">{t('Chargement…')}</span>
            {[0, 1, 2].map((i) => <div key={i} className="skeleton skeleton-card" aria-hidden="true" />)}
          </div>
        )}

        {data && (
          <>
            <Presidence data={data} onProposer={() => ouvrir('creer')} />

            <div className="act-tools">
              <div className="segmented-tabs" role="group" aria-label={t('Filtrer par statut')}>
                {onglets.map(({ id, label, nombre }) => (
                  <button key={id} type="button" aria-pressed={filtre === id} className={filtre === id ? 'seg-tab is-active' : 'seg-tab'} onClick={() => setFiltre(id)}>
                    {t(label)} <span className="seg-count">{nombre}</span>
                  </button>
                ))}
              </div>
              <label className="dash-search">
                <Search size={16} aria-hidden="true" />
                <input
                  type="search"
                  value={recherche}
                  onChange={(event) => {
                    setRecherche(event.target.value)
                    setVisibles(PAR_PAGE)
                  }}
                  placeholder={t('Nom, club ou salle…')}
                  aria-label={t('Rechercher une activité')}
                />
              </label>
            </div>

            {liste.length === 0 && (
              <div className="panel empty-state">
                <Inbox size={28} aria-hidden="true" />
                <p>{activites.length === 0 ? t('Aucune activité pour le moment.') : t('Aucune activité pour cette sélection.')}</p>
              </div>
            )}

            <div className="act-list">
              {liste.slice(0, visibles).map((a) => (
                <ActiviteCard
                  key={a.id_activite}
                  activite={a}
                  pending={pending}
                  onOuvrir={ouvrir}
                  onInscrire={(activite) => agir('inscription', activite, activite.inscrit ? 'delete' : 'post')}
                />
              ))}
            </div>

            {liste.length > visibles && (
              <button type="button" className="button button-outline act-more" onClick={() => setVisibles((n) => n + PAR_PAGE)}>
                {tn(liste.length - visibles, 'Afficher plus ({count} restante)', 'Afficher plus ({count} restantes)')}
              </button>
            )}
            {data.has_more && liste.length <= visibles && (
              <p className="field-hint">{t('Seules les 200 activités les plus récentes sont affichées.')}</p>
            )}
          </>
        )}

        {actif?.mode === 'archiver' && (
          <ConfirmDialog title={t('Archiver l’activité')} confirm={t('Archiver')} onClose={fermer} onConfirm={() => agir('archivage', actif.activite)}>
            {t('« {nom} » ne pourra plus être modifiée et son compte rendu sera figé.', { nom: actif.activite.nom })}
          </ConfirmDialog>
        )}
        {actif && !TITRES[actif.mode] && actif.mode !== 'archiver' && (
          <ActiviteDialog mode={actif.mode} activite={actif.activite} onClose={fermer} onDone={terminer} />
        )}
        {actif && TITRES[actif.mode] && (
          <Modal
            title={t(TITRES[actif.mode])}
            onClose={fermer}
            dismissible={!pending}
            wide={actif.mode !== 'decider'}
          >
            <Alert>{formError}</Alert>
            {actif.mode === 'decider' ? (
              <form className="act-form" onSubmit={submit}>
                <strong>{actif.activite.nom} · {actif.activite.club}</strong>
                {actif.activite.budget != null && <p>{t('Budget demandé')} · {formatMoney(actif.activite.budget)}</p>}
                {actif.activite.demande && <Demande demande={actif.activite.demande} />}
                <label>
                  {t('Décision')}
                  <select name="statut" required defaultValue="">
                    <option value="" disabled>{t('Choisir une décision')}</option>
                    <option value="validee">{t('Valider')}</option>
                    {actif.activite.demande && actif.activite.etape === 'responsable' && (
                      <option value="transmise">{t('Transmettre au secrétariat général (budget ou logistique)')}</option>
                    )}
                    <option value="refusee">{t('Refuser')}</option>
                  </select>
                </label>
                <label>
                  {t('Commentaire (obligatoire en cas de refus)')}
                  <textarea name="commentaire" rows={3} maxLength={1000} />
                </label>
                <button type="submit" className="button button-primary" disabled={pending}>{t('Confirmer la décision')}</button>
              </form>
            ) : (
              <Proposition
                key={actif.activite?.id_activite ?? 'new'}
                clubs={clubs}
                ade={ade}
                mode={actif.mode}
                activite={actif.activite}
                submit={submit}
                pending={pending}
              />
            )}
          </Modal>
        )}
      </main>
    </div>
  )
}
