import { Archive, Ban, CalendarCheck, CheckCheck, CheckCircle2, ClipboardCheck, Download, FileText, Pencil, Plus, RotateCcw, UserMinus, UserPlus, Users } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import ActiviteDialog from '../components/ActiviteDialog.jsx'
import { TextField } from '../components/Field.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDate, formatDateTime, formatFileSize, formatMoney, formatTimeRange, localToday } from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t, tn } from '../lib/i18n.js'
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

function formatPlace(activity) {
  const room = activity.salle
    ? `${activity.salle}${activity.salle_demandee ? t(' (demandée)') : ''}`
    : null
  const parts = [activity.lieu, room].filter(Boolean)
  return parts.length > 0 ? parts.join(' · ') : t('Lieu à préciser')
}

const BOUTONS = [
  { action: 'decider', label: 'Examiner', icon: CheckCheck, primary: true },
  { action: 'realiser', label: 'Déclarer réalisée', icon: CalendarCheck, primary: true },
  { action: 'compte_rendu', label: 'Compte rendu', icon: ClipboardCheck },
  { action: 'resoumettre', label: 'Corriger et soumettre à nouveau', icon: RotateCcw, primary: true },
  { action: 'modifier', label: 'Modifier', icon: Pencil },
  { action: 'participants', label: 'Participants', icon: Users },
  { action: 'documents', label: 'Documents', icon: FileText },
  { action: 'archiver', label: 'Archiver', icon: Archive },
  { action: 'annuler', label: 'Annuler l’activité', icon: Ban, danger: true },
]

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
const estPlein = (organisateur) => (
  Boolean(organisateur)
  && !organisateur.blocage
  && (organisateur.en_attente ?? 0) >= (organisateur.limite_en_attente ?? 3)
)

function Demande({ demande }) {
  return (
    <a href={demande.url} download className="button button-outline button-sm">
      <Download size={16} aria-hidden="true" /> {t('Demande (PDF)')} · {formatFileSize(demande.taille)}
    </a>
  )
}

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
      <TextField name="nom" label={t('Nom de l’activité')} defaultValue={activite?.nom} required maxLength={50} />
      <label>
        {t('Description')}
        <textarea name="description" rows={3} defaultValue={activite?.description} required maxLength={2000} />
      </label>
      <TextField
        name="date_activite"
        label={t('Date')}
        type="date"
        min={aujourdhui}
        defaultValue={activite?.date_activite ?? ''}
        required
      />
      <div className="act-times">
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
        {mode === 'modifier' ? t('Enregistrer les modifications') : t('Soumettre la demande')}
      </button>
    </form>
  )
}

export default function Activites() {
  usePageTitle(t('Activités'))
  const { user } = useAuth()
  const responsable = user.role === 'responsable_vie_estudiantine' || user.admin_role === 'adjoint_vie_etudiante'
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
    const form = new FormData(event.currentTarget)
    let values = Object.fromEntries(form)
    if (PROPOSITIONS.includes(modal.mode)) {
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
      if (modal.mode === 'modifier') form.set('_method', 'PUT')
      values = form
    }
    const id = modal.activite?.id_activite
    setPending(true)
    setFormError('')
    try {
      let result
      if (CHEMINS[modal.mode]) {
        result = await api.post(`/activites/${id}/${CHEMINS[modal.mode]}`, values)
      } else if (modal.mode === 'modifier') {
        result = await api.post(`/activites/${id}`, values)
      } else {
        result = await api.post('/activites', values)
      }
      notify(result.message)
      setModal(null)
      if (modal.mode !== 'decider') setFiltre('en_attente')
      // A decision can change what the user may still see and download.
      if (result.activite && modal.mode !== 'decider') {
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

  async function agir(chemin, activite, methode = 'post') {
    setPending(true)
    try {
      const result = await api[methode](`/activites/${activite.id_activite}/${chemin}`)
      notify(result.message)
    } catch (e) {
      notify(e.message, 'error')
    } finally {
      setPending(false)
      reload()
    }
  }

  const terminer = () => {
    setModal(null)
    reload()
  }

  const clubs = data?.clubs ?? []
  const ade = data?.ade ?? null
  const blocages = [...clubs, ade].filter((organisateur) => organisateur?.blocage)
  const pleins = [...clubs, ade].filter((organisateur) => estPlein(organisateur))
  const peutProposer = clubs.some((c) => !c.blocage && !estPlein(c)) || Boolean(ade && !ade.blocage && !estPlein(ade))
  const statusOptions = data?.is_student
    ? STUDENT_STATUTS.map((key) => [key, STATUTS[key]])
    : Object.entries(STATUTS)
  const liste = data?.activites.filter((a) => !filtre || a.statut === filtre) ?? []

  return (
      <main className="activites">
        <div className="act-heading">
          <h1>{t('Activités')}</h1>
          {peutProposer && (
            <button type="button" className="button button-primary" onClick={() => ouvrir('creer')}>
              <Plus size={18} aria-hidden="true" />{' '}{t('Proposer une activité')}
            </button>
          )}
        </div>
        {blocages.map((c) => <Alert key={c.nom}>{c.nom} — {c.blocage}</Alert>)}
        {pleins.map((c) => (
          <Alert key={`plein-${c.nom}`}>
            {c.nom} — {t('Attendez une décision avant de proposer une autre activité.')} ({c.en_attente}/{c.limite_en_attente ?? 3})
          </Alert>
        ))}
        <Alert>{error}</Alert>
        {error && <button type="button" className="button button-outline" onClick={reload}>{t('Réessayer')}</button>}
        {!data && !error && <p role="status">{t('Chargement…')}</p>}
        {data && (
          <>
            <div className="act-heading">
              <select aria-label={t('Filtrer par statut')} value={filtre} onChange={(e) => setFiltre(e.target.value)}>
                <option value="">{t('Tous les statuts')}</option>
                {statusOptions.map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
              </select>
              <button type="button" className="button button-quiet" onClick={reload}>{t('Actualiser')}</button>
            </div>
            {liste.length === 0 && <p>{t('Aucune activité pour cette sélection.')}</p>}
            {liste.map((a) => (
              <article key={a.id_activite}>
                <div className="act-heading">
                  <strong>{a.club}</strong>
                  <span className={`act-status ${a.statut}`}>
                    {a.refus_definitif ? t('Refusée définitivement') : t(STATUTS[a.statut] ?? a.statut)}
                  </span>
                </div>
                <h2><bdi>{a.nom}</bdi></h2>
                <p>
                  {[
                    a.date_activite ? formatDate(a.date_activite) : t('Date à préciser'),
                    formatTimeRange(a.heure_debut, a.heure_fin),
                    formatPlace(a),
                  ].filter(Boolean).join(' · ')}
                </p>
                {a.description && <p><bdi>{a.description}</bdi></p>}
                {a.budget != null && (
                  <p>
                    {t('Budget demandé')} · {formatMoney(a.budget)}
                    {a.cout_reel != null && ` · ${t('Coût réel')} · ${formatMoney(a.cout_reel)}`}
                  </p>
                )}
                {a.etape_label && ['en_attente', 'refusee'].includes(a.statut) && (
                  <p><strong>{t(a.statut === 'refusee' ? 'Refusée par' : 'En attente de la décision de')}</strong> — {a.etape_label}</p>
                )}
                {a.demande && <Demande demande={a.demande} />}
                {a.inscrits > 0 && a.actions?.includes('participants') && (
                  <p>{a.statut === 'validee' ? tn(a.inscrits, '{count} inscrit', '{count} inscrits') : tn(a.inscrits, '{count} participant', '{count} participants')}</p>
                )}
                {a.commentaire && (
                  <p>
                    <strong>{t(a.statut === 'refusee' ? 'Motif du refus' : a.statut === 'en_attente' ? 'Dernière décision' : 'Commentaire')}</strong> — {a.commentaire}
                  </p>
                )}
                {a.statut === 'refusee' && a.actions?.includes('resoumettre') && a.resoumissions_restantes != null && (
                  <p className="field-hint">
                    {tn(a.resoumissions_restantes, '{count} nouvelle soumission restante', '{count} nouvelles soumissions restantes')}
                  </p>
                )}
                {a.compte_rendu_attendu && (
                  <p className="cr-card-status is-pending">
                    <ClipboardCheck size={15} aria-hidden="true" />
                    <span>{t('Compte rendu et liste des présents à envoyer à l’administration')}</span>
                  </p>
                )}
                {a.compte_rendu && (
                  <p className="cr-card-status is-sent">
                    <CheckCircle2 size={15} aria-hidden="true" />
                    <span>
                      {t('Compte rendu envoyé à l’administration')}
                      {a.compte_rendu.submitted_at ? ` · ${formatDateTime(a.compte_rendu.submitted_at)}` : ''}
                      {' · PDF & Excel'}
                    </span>
                  </p>
                )}
                <div className="act-actions">
                  {a.actions?.includes('inscrire') && (
                    <button
                      type="button"
                      className={a.inscrit ? 'button button-outline button-sm' : 'button button-primary button-sm'}
                      disabled={pending}
                      onClick={() => agir('inscription', a, a.inscrit ? 'delete' : 'post')}
                    >
                      {a.inscrit ? <UserMinus size={16} aria-hidden="true" /> : <UserPlus size={16} aria-hidden="true" />}
                      {a.inscrit ? t('Annuler mon inscription') : t('S’inscrire')}
                    </button>
                  )}
                  {BOUTONS.filter(({ action }) => a.actions?.includes(action)).map(({ action, label, icon: Icon, primary, danger }) => {
                    const isPendingReport = action === 'compte_rendu' && a.compte_rendu_attendu
                    const buttonPrimary = primary || isPendingReport
                    const buttonLabel = isPendingReport ? 'Envoyer le compte rendu' : label
                    return (
                      <button
                        key={action}
                        type="button"
                        className={`button button-sm ${buttonPrimary ? 'button-primary' : danger ? 'button-danger-outline' : 'button-outline'}`}
                        disabled={pending}
                        onClick={() => (action === 'archiver' ? agir('archivage', a) : ouvrir(action, a))}
                      >
                        <Icon size={16} aria-hidden="true" /> {t(buttonLabel)}
                      </button>
                    )
                  })}
                </div>
              </article>
            ))}
          </>
        )}
        {modal && !TITRES[modal.mode] && (
          <ActiviteDialog mode={modal.mode} activite={modal.activite} onClose={() => setModal(null)} onDone={terminer} />
        )}
        {modal && TITRES[modal.mode] && (
          <Modal
            title={t(TITRES[modal.mode])}
            onClose={() => setModal(null)}
            dismissible={!pending}
          >
            <Alert>{formError}</Alert>
            {modal.mode === 'decider' ? (
              <form className="act-form" onSubmit={submit}>
                <strong>{modal.activite.nom} · {modal.activite.club}</strong>
                {modal.activite.budget != null && <p>{t('Budget demandé')} · {formatMoney(modal.activite.budget)}</p>}
                {modal.activite.demande && <Demande demande={modal.activite.demande} />}
                <label>
                  {t('Décision')}
                  <select name="statut" required defaultValue="">
                    <option value="" disabled>{t('Choisir une décision')}</option>
                    <option value="validee">{t('Valider')}</option>
                    {modal.activite.demande && modal.activite.etape === 'responsable' && (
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
                key={modal.activite?.id_activite ?? 'new'}
                clubs={clubs}
                ade={ade}
                mode={modal.mode}
                activite={modal.activite}
                submit={submit}
                pending={pending}
              />
            )}
          </Modal>
        )}
      </main>
  )
}
