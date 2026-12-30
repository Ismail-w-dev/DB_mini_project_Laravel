import { Printer } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useParams } from 'react-router'
import logo from '../assets/enset-logo.png'
import Alert from '../components/Alert.jsx'
import LoadingScreen from '../components/LoadingScreen.jsx'
import { api } from '../lib/api.js'
import { formatDate, formatFullDay, formatMoney, formatMonthLong, formatNumber, formatTimeRange, parseDay } from '../lib/format.js'
import { t, tn } from '../lib/i18n.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const STATUTS = {
  en_attente: 'En attente', validee: 'Validée', refusee: 'Refusée', realisee: 'Réalisée', archivee: 'Archivée', annulee: 'Annulée',
  transmise: 'Transmise',
}

const lieuDe = (activite) => [activite.lieu, ...activite.salles].filter(Boolean).join(', ')
const signe = (valeur) => `\u2066${valeur > 0 ? '+' : valeur < 0 ? '−' : ''}${formatNumber(Math.abs(Math.round(valeur)))}\u2069`
const somme = (lignes, cle) => lignes.reduce((total, ligne) => total + (ligne[cle] ?? 0), 0)

export default function DocumentImprimable() {
  const { id, type, clubId } = useParams()
  const chemin = clubId ? `/clubs/${clubId}/rapport` : `/activites/${id}/documents/${type}`
  const [annee, setAnnee] = useState('')
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  usePageTitle(data ? `${data.titre} — ${data.activite?.nom ?? data.club.nom}` : t('Document'))

  useEffect(() => {
    let ignore = false
    api.get(`${chemin}${annee ? `?annee=${annee}` : ''}`)
      .then((result) => !ignore && setData(result))
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [chemin, annee])

  if (error) return <main className="print-page"><Alert>{error}</Alert></main>
  if (!data) return <LoadingScreen />

  const Contenu = { affiche: Affiche, liste: Liste, rapport: Rapport, rapport_club: RapportClub }[data.type]
  const debut = Number((data.annee ?? '0').slice(0, 4))

  return (
    <main className="print-page">
      <div className="print-bar">
        <button type="button" className="button button-primary" onClick={() => window.print()}>
          <Printer size={18} aria-hidden="true" /> {t('Imprimer ou enregistrer en PDF')}
        </button>
        {data.annee && (
          <span className="print-years">
            <button type="button" className="button button-outline button-sm" onClick={() => setAnnee(`${debut - 1}-${debut}`)}>{`${debut - 1}-${debut}`}</button>
            <strong>{data.annee}</strong>
            <button type="button" className="button button-outline button-sm" onClick={() => setAnnee(`${debut + 1}-${debut + 2}`)}>{`${debut + 1}-${debut + 2}`}</button>
          </span>
        )}
      </div>
      <article className={data.type === 'affiche' ? 'sheet sheet-poster' : 'sheet'}>
        <Contenu data={data} />
      </article>
    </main>
  )
}

function Affiche({ data: { activite } }) {
  return (
    <>
      <header className="poster-top">
        <img src={logo} alt="ENSET Mohammedia" />
        <span>{activite.organisateur}</span>
      </header>
      <div className="poster-main">
        <svg className="poster-arches" viewBox="0 0 400 400" preserveAspectRatio="xMaxYMax meet" aria-hidden="true">
          {[0, 1, 2, 3, 4].map((i) => <path key={i} d={`M${20 + i * 34} 400V200A${180 - i * 34} ${180 - i * 34} 0 0 1 ${380 - i * 34} 200V400`} />)}
        </svg>
        <h1><bdi>{activite.nom}</bdi></h1>
        {activite.description && <p className="poster-text"><bdi>{activite.description}</bdi></p>}
      </div>
      <footer className="poster-foot">
        <div className="poster-date">
          <strong>{parseDay(activite.date).getDate()}</strong>
          <span>{formatMonthLong(activite.date.slice(0, 7))}</span>
        </div>
        <dl>
          <div><dt>{t('Quand')}</dt><dd>{formatFullDay(activite.date)}<br />{formatTimeRange(activite.heure_debut, activite.heure_fin)}</dd></div>
          <div><dt>{t('Où')}</dt><dd>{lieuDe(activite) || t('Lieu à préciser')}</dd></div>
        </dl>
      </footer>
    </>
  )
}

function EnTete({ data, sousTitre }) {
  return (
    <header className="sheet-head">
      <img src={logo} alt="ENSET Mohammedia" />
      <div>
        <h1>{data.titre}</h1>
        <p>{sousTitre}</p>
      </div>
    </header>
  )
}

function Fiche({ activite }) {
  return (
    <dl className="sheet-facts">
      <div><dt>{t('Organisateur')}</dt><dd>{activite.organisateur}</dd></div>
      <div><dt>{t('Date')}</dt><dd>{formatFullDay(activite.date)}</dd></div>
      <div><dt>{t('Horaire')}</dt><dd>{formatTimeRange(activite.heure_debut, activite.heure_fin)}</dd></div>
      <div><dt>{t('Lieu')}</dt><dd>{lieuDe(activite) || t('Lieu à préciser')}</dd></div>
    </dl>
  )
}

const Pied = ({ data }) => (
  <footer className="sheet-foot">
    <span>{t('Vie étudiante ENSET Mohammedia')}</span>
    <span>{t('Document généré le {date}', { date: formatDate(data.genere_le) })}</span>
  </footer>
)

function Liste({ data }) {
  const { activite, participants } = data
  return (
    <>
      <EnTete data={data} sousTitre={activite.nom} />
      <Fiche activite={activite} />
      <h2>{activite.statut === 'validee' ? tn(participants.length, '{count} inscrit', '{count} inscrits') : tn(participants.length, '{count} participant', '{count} participants')}</h2>
      <table className="sheet-table">
        <thead><tr><th>{t('N°')}</th><th>{t('Nom')}</th><th>{t('Prénom')}</th><th>{t('Apogée')}</th><th>{t('Niveau')}</th><th>{t('Signature')}</th></tr></thead>
        <tbody>
          {participants.map((p, i) => (
            <tr key={p.id}><td>{i + 1}</td><td>{p.nom}</td><td>{p.prenom}</td><td>{p.apogee}</td><td>{p.niveau && t(p.niveau)}</td><td className="sheet-sign" /></tr>
          ))}
        </tbody>
      </table>
      <Pied data={data} />
    </>
  )
}

function Rapport({ data }) {
  const { activite } = data
  const ecart = data.budget != null && data.cout_reel != null ? data.cout_reel - data.budget : null
  return (
    <>
      <EnTete data={data} sousTitre={activite.nom} />
      <Fiche activite={activite} />
      {activite.description && <><h2>{t('Description')}</h2><p><bdi>{activite.description}</bdi></p></>}
      <h2>{t('Bilan')}</h2>
      <dl className="sheet-facts">
        <div><dt>{t('Statut')}</dt><dd>{t(STATUTS[activite.statut])}</dd></div>
        <div><dt>{t('Participants')}</dt><dd>{data.participants_total}</dd></div>
        <div><dt>{t('Budget prévu')}</dt><dd>{data.budget == null ? '—' : formatMoney(data.budget)}</dd></div>
        <div><dt>{t('Coût réel')}</dt><dd>{data.cout_reel == null ? '—' : formatMoney(data.cout_reel)}</dd></div>
        <div><dt>{t('Écart')}</dt><dd>{ecart == null ? '—' : t('{montant} DH', { montant: signe(ecart) })}</dd></div>
      </dl>
      {data.decisions.length > 0 && (
        <>
          <h2>{t('Décisions')}</h2>
          <table className="sheet-table">
            <thead><tr><th>{t('Date')}</th><th>{t('Décision')}</th><th>{t('Par')}</th><th>{t('Commentaire')}</th></tr></thead>
            <tbody>
              {data.decisions.map((d) => (
                <tr key={d.id}><td>{formatDate(d.date.replace(' ', 'T'))}</td><td>{t(STATUTS[d.statut])}</td><td>{d.prenom} {d.nom}</td><td><bdi>{d.commentaire ?? '—'}</bdi></td></tr>
              ))}
            </tbody>
          </table>
        </>
      )}
      <Pied data={data} />
    </>
  )
}

function RapportClub({ data }) {
  const { club, bureau, activites } = data
  const faites = activites.filter((a) => ['realisee', 'archivee'].includes(a.statut))
  return (
    <>
      <EnTete data={data} sousTitre={`${club.nom} · ${data.annee}`} />
      <dl className="sheet-facts">
        <div><dt>{t('Catégorie')}</dt><dd>{t(club.categorie)}</dd></div>
        <div><dt>{t('Marraine / parrain')}</dt><dd>{club.parrain ?? '—'}</dd></div>
        <div><dt>{t('Membres')}</dt><dd>{club.membres}</dd></div>
        <div><dt>{t('Activités réalisées')}</dt><dd>{faites.length}</dd></div>
        <div><dt>{t('Participations')}</dt><dd>{somme(faites, 'participants')}</dd></div>
        <div><dt>{t('Dépensé')}</dt><dd>{formatMoney(somme(faites, 'cout_reel'))}</dd></div>
      </dl>
      <h2>{t('Bureau')}</h2>
      {bureau.length === 0 ? <p>{t('Bureau non renseigné.')}</p> : <p>{bureau.map((m) => `${m.prenom} ${m.nom} (${t(m.fonction)})`).join(' · ')}</p>}
      <h2>{t('Activités')}</h2>
      {activites.length === 0 ? <p>{t('Aucune activité en {annee}', { annee: data.annee })}</p> : (
        <table className="sheet-table">
          <thead><tr><th>{t('Date')}</th><th>{t('Activité')}</th><th>{t('Statut')}</th><th>{t('Participants')}</th><th>{t('Budget prévu')}</th><th>{t('Coût réel')}</th></tr></thead>
          <tbody>
            {activites.map((a) => (
              <tr key={a.id}><td>{formatDate(a.date)}</td><td>{a.nom}</td><td>{t(STATUTS[a.statut] ?? a.statut)}</td><td>{a.participants}</td><td>{a.budget == null ? '—' : formatMoney(a.budget)}</td><td>{a.cout_reel == null ? '—' : formatMoney(a.cout_reel)}</td></tr>
            ))}
          </tbody>
        </table>
      )}
      <Pied data={data} />
    </>
  )
}
