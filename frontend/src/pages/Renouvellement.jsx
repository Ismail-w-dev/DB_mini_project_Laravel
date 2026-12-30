import { ArrowLeft, BellRing, CalendarPlus, Lock, Search } from 'lucide-react'
import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router'
import Alert from '../components/Alert.jsx'
import ConfirmDialog from '../components/ConfirmDialog.jsx'
import Echeance from '../components/clubs/Echeance.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatDate, localToday } from '../lib/format.js'
import { t, tn } from '../lib/i18n.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const ETATS = {
  recu: { label: 'À valider', badge: 'badge-info' },
  en_attente: { label: 'Bureau attendu', badge: 'badge-warn' },
  refuse: { label: 'Correction attendue', badge: 'badge-error' },
  sans_responsable: { label: 'Sans responsable', badge: 'badge-error' },
  a_ouvrir: { label: 'Mandat à ouvrir', badge: 'badge-warn' },
  a_cloturer: { label: 'Ancien mandat à clôturer', badge: 'badge-warn' },
  en_fonction: { label: 'Bureau en fonction', badge: 'badge-success' },
  archive: { label: 'Archivé', badge: 'badge-neutral' },
}

const ONGLETS = [
  { id: 'tous', label: 'Tous', etats: null },
  { id: 'traiter', label: 'À valider', etats: ['recu'] },
  { id: 'attente', label: 'En attente du club', etats: ['en_attente', 'refuse', 'sans_responsable'] },
  { id: 'mandats', label: 'Mandats à changer', etats: ['a_ouvrir', 'a_cloturer'] },
  { id: 'fonction', label: 'En fonction', etats: ['en_fonction'] },
  { id: 'archives', label: 'Archivés', etats: ['archive'] },
]

const cloturable = (club) => club.mandat_ouvert && club.etat !== 'archive'
const ouvrable = (club) => !club.mandat_courant && club.etat !== 'archive'
const relancable = (club) => club.mandat_courant && ['en_attente', 'refuse', 'sans_responsable'].includes(club.etat)

export default function Renouvellement() {
  usePageTitle(t('Renouvellement des bureaux'))
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [onglet, setOnglet] = useState('tous')
  const [recherche, setRecherche] = useState('')
  const [choisis, setChoisis] = useState(() => new Set())
  const [dialogue, setDialogue] = useState(null)
  const [echeance, setEcheance] = useState('')

  const charger = useCallback(
    () => api.get('/clubs/renouvellement').then((result) => { setData(result); setEcheance((valeur) => valeur || result.echeance_proposee) }).catch((failure) => setError(failure.message)),
    [],
  )
  useEffect(() => { charger() }, [charger])

  const clubs = useMemo(() => data?.clubs ?? [], [data])
  const affiches = useMemo(() => {
    const etats = ONGLETS.find((o) => o.id === onglet).etats
    const mot = recherche.trim().toLowerCase()
    return clubs.filter((club) => (!etats || etats.includes(club.etat))
      && (!mot || [club.nom, club.responsable?.nom, club.parrain].some((texte) => texte?.toLowerCase().includes(mot))))
  }, [clubs, onglet, recherche])

  const selection = clubs.filter((club) => choisis.has(club.id))
  const cochables = affiches.filter((club) => club.etat !== 'archive')
  const toutCoche = cochables.length > 0 && cochables.every((club) => choisis.has(club.id))

  const basculer = (id) => setChoisis((avant) => {
    const apres = new Set(avant)
    if (!apres.delete(id)) apres.add(id)
    return apres
  })
  const basculerTout = () => setChoisis((avant) => {
    const apres = new Set(avant)
    cochables.forEach((club) => (toutCoche ? apres.delete(club.id) : apres.add(club.id)))
    return apres
  })

  const lancer = async (chemin, cibles, corps = {}) => {
    try {
      const { message } = await api.post(`/clubs/renouvellement/${chemin}`, { clubs: cibles.map((club) => club.id), ...corps })
      notify(message, 'success')
      setChoisis(new Set())
      await charger()
    } catch (failure) {
      notify(failure.message, 'error')
    }
    setDialogue(null)
  }

  const cibles = { cloture: selection.filter(cloturable), ouverture: selection.filter(ouvrable), rappel: selection.filter(relancable) }
  const noms = (liste) => (
    <ul className="renouv-noms">{liste.map((club) => <li key={club.id}>{club.nom}</li>)}</ul>
  )

  return (
    <div className="dash-page">
      <main className="account container">
        <Link to="/clubs" className="back-link"><ArrowLeft size={16} aria-hidden="true" /> {t('Clubs')}</Link>
        <div className="dash-top">
          <div>
            <h1>{t('Renouvellement des bureaux')}</h1>
            <p className="dash-scope">{data && t('Année {annee}. Clôturez les anciens mandats, ouvrez les nouveaux, puis validez les bureaux reçus.', { annee: data.annee })}</p>
          </div>
        </div>

        <Alert>{error}</Alert>
        {!data && !error && <p className="chart-empty">{t('Chargement…')}</p>}

        {data && (
          <>
            <div className="act-tools">
              <div className="segmented-tabs" role="group" aria-label={t('Filtrer par état')}>
                {ONGLETS.map(({ id, label, etats }) => (
                  <button key={id} type="button" aria-pressed={onglet === id} className={onglet === id ? 'seg-tab is-active' : 'seg-tab'} onClick={() => setOnglet(id)}>
                    {t(label)} <span className="seg-count">{etats ? clubs.filter((club) => etats.includes(club.etat)).length : clubs.length}</span>
                  </button>
                ))}
              </div>
              <label className="dash-search">
                <Search size={16} aria-hidden="true" />
                <input type="search" value={recherche} onChange={(event) => setRecherche(event.target.value)} placeholder={t('Club, responsable, parrain…')} aria-label={t('Rechercher un club')} />
              </label>
            </div>

            <div className="renouv-actions" role="group" aria-label={t('Actions sur les clubs choisis')}>
              <label className="checkbox">
                <input type="checkbox" checked={toutCoche} disabled={cochables.length === 0} onChange={basculerTout} />
                <span>{selection.length === 0 ? t('Tout choisir') : tn(selection.length, '{count} club choisi', '{count} clubs choisis')}</span>
              </label>
              <div className="row-actions">
                <button type="button" className="button button-outline button-sm" disabled={cibles.cloture.length === 0} onClick={() => setDialogue('cloture')}><Lock size={15} aria-hidden="true" /> {t('Clôturer les mandats')}{cibles.cloture.length > 0 && ` (${cibles.cloture.length})`}</button>
                <button type="button" className="button button-primary button-sm" disabled={cibles.ouverture.length === 0} onClick={() => setDialogue('ouverture')}><CalendarPlus size={15} aria-hidden="true" /> {t('Ouvrir les mandats')}{cibles.ouverture.length > 0 && ` (${cibles.ouverture.length})`}</button>
                <button type="button" className="button button-outline button-sm" disabled={cibles.rappel.length === 0} onClick={() => setDialogue('rappel')}><BellRing size={15} aria-hidden="true" /> {t('Relancer')}{cibles.rappel.length > 0 && ` (${cibles.rappel.length})`}</button>
              </div>
            </div>

            {affiches.length === 0 && <p className="chart-empty">{t('Aucun club ne correspond.')}</p>}
            <ul className="renouv-liste">
              {affiches.map((club) => <LigneClub key={club.id} club={club} choisi={choisis.has(club.id)} onChoisir={() => basculer(club.id)} />)}
            </ul>
          </>
        )}
      </main>

      {dialogue === 'cloture' && (
        <ConfirmDialog
          title={tn(cibles.cloture.length, 'Clôturer {count} mandat', 'Clôturer {count} mandats')}
          confirm={t('Clôturer')}
          danger
          options={noms(cibles.cloture)}
          onClose={() => setDialogue(null)}
          onConfirm={() => lancer('cloture', cibles.cloture)}
        >
          {t('Les bureaux passent dans l’historique et ne sont plus affichés. Chaque président garde ses droits comme président sortant jusqu’à la validation du nouveau bureau.')}
        </ConfirmDialog>
      )}
      {dialogue === 'ouverture' && (
        <ConfirmDialog
          title={tn(cibles.ouverture.length, 'Ouvrir {count} mandat {annee}', 'Ouvrir {count} mandats {annee}', { annee: data.annee })}
          confirm={t('Ouvrir et prévenir')}
          options={<>{noms(cibles.ouverture)}<Echeance value={echeance} onChange={setEcheance} /></>}
          onClose={() => setDialogue(null)}
          onConfirm={() => lancer('ouverture', cibles.ouverture, { echeance })}
        >
          {t('Chaque responsable reçoit un e-mail et un message pour envoyer le trombinoscope du nouveau bureau. Si le président et le vice-président sont partis, un appel est envoyé aux étudiants.')}
        </ConfirmDialog>
      )}
      {dialogue === 'rappel' && (
        <ConfirmDialog
          title={tn(cibles.rappel.length, 'Relancer {count} club', 'Relancer {count} clubs')}
          confirm={t('Envoyer les rappels')}
          options={noms(cibles.rappel)}
          onClose={() => setDialogue(null)}
          onConfirm={() => lancer('rappel', cibles.rappel)}
        >
          {t('Un club déjà prévenu dans les dernières 24 heures ne reçoit pas de nouveau rappel.')}
        </ConfirmDialog>
      )}
    </div>
  )
}

function LigneClub({ club, choisi, onChoisir }) {
  const etat = ETATS[club.etat]
  const enRetard = club.echeance && club.echeance < localToday() && relancable(club)
  return (
    <li className={choisi ? 'renouv-ligne is-choisi' : 'renouv-ligne'}>
      <input type="checkbox" checked={choisi} disabled={club.etat === 'archive'} onChange={onChoisir} aria-label={t('Choisir {nom}', { nom: club.nom })} />
      <div className="renouv-club">
        <Link to={`/clubs/${club.id}`}>{club.nom}</Link>
        <small>{club.responsable ? `${club.responsable.nom} · ${t(club.responsable.libelle)}` : club.membres > 0 ? tn(club.membres, '{count} membre au bureau', '{count} membres au bureau') : t('Aucun responsable')}</small>
      </div>
      <div className="renouv-etat">
        <span className={`badge ${etat.badge}`}>{t(etat.label)}</span>
        {relancable(club) && club.echeance && (
          <small className={enRetard ? 'is-retard' : ''}>{enRetard ? t('En retard depuis le {date}', { date: formatDate(club.echeance) }) : t('Attendu avant le {date}', { date: formatDate(club.echeance) })}</small>
        )}
        {club.volontaires > 0 && <small>{tn(club.volontaires, '{count} volontaire', '{count} volontaires')}</small>}
        {club.archivage_le && <small>{t('Vide, archivage le {date}', { date: formatDate(club.archivage_le) })}</small>}
        {club.archive_le && <small>{t('Depuis le {date}', { date: formatDate(club.archive_le) })}</small>}
      </div>
      <Link to={`/clubs/${club.id}`} className={`button button-sm ${club.etat === 'recu' ? 'button-primary' : 'button-quiet'}`}>{club.etat === 'recu' ? t('Examiner') : t('Voir le club')}</Link>
    </li>
  )
}
