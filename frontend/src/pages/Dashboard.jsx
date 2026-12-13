import { CalendarClock, CircleCheck, CircleX, Clock, MapPin, RotateCw, Users } from 'lucide-react'
import { useEffect, useId, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import AppHeader from '../components/AppHeader.jsx'
import { BarChart, ChartCard, ColumnChart, SegmentedBar } from '../components/Charts.jsx'
import { api } from '../lib/api.js'
import {
  formatDate,
  formatDay,
  formatHours,
  formatMoney,
  formatMonthLong,
  formatMonthShort,
  formatNumber,
  formatPercent,
  formatTimeRange,
  parseDay,
} from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'

/* Colours checked with a colour-blindness validator, in this order (adjacent parts stay distinct). */
const STATUTS = {
  en_attente: { label: 'En attente', color: '#f2a600' },
  validee: { label: 'Validée', color: '#00b894' },
  refusee: { label: 'Refusée', color: '#ec4647' },
  realisee: { label: 'Réalisée', color: '#257de0' },
  archivee: { label: 'Archivée', color: '#ee7fac' },
  annulee: { label: 'Annulée', color: '#6a4ce2' },
}
const OTHER_STATUT = '#8a9099'

/* Done and still planned: one hue, dark then light. */
const PROGRESS = [
  { key: 'realisees', label: 'Réalisées', color: '#257de0' },
  { key: 'prevues', label: 'Prévues', color: '#84b9f3' },
]
const HOURS = [{ key: 'heures', label: 'Heures réservées', color: '#257de0' }]

const ROLE_LABELS = {
  responsable_vie_estudiantine: 'Responsable Vie Estudiantine',
  administration: 'Administration',
}

export default function Dashboard() {
  usePageTitle('Tableau de bord')
  const { user } = useAuth()
  const [annee, setAnnee] = useState('')
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState(null)

  const requestKey = `${annee}#${attempt}`
  useEffect(() => {
    let ignore = false
    api
      .get(`/dashboard${annee ? `?annee=${annee}` : ''}`)
      .then((data) => !ignore && setResult({ key: requestKey, data }))
      .catch((error) => !ignore && setResult({ key: requestKey, error: error.message }))
    return () => {
      ignore = true
    }
  }, [annee, requestKey])

  const loading = result?.key !== requestKey
  // While another year loads, result still holds the previous year, which stays on screen (dimmed).
  const data = result?.data

  return (
    <>
      <AppHeader />
      <main className="dashboard container" aria-busy={loading}>
        <div className="dash-top">
          <div>
            <h1>Tableau de bord</h1>
            {data && <p className="dash-scope">{scopeText(data.scope, user)}</p>}
          </div>
          {data && (
            <div className="field year-select">
              <label htmlFor="annee">Année universitaire</label>
              <select id="annee" value={annee || data.annee} onChange={(event) => setAnnee(event.target.value)}>
                {data.annees.map((label) => <option key={label} value={label}>{label}</option>)}
              </select>
            </div>
          )}
        </div>

        {!loading && result?.error && (
          <div className="dash-error">
            <Alert>{result.error}</Alert>
            <button type="button" className="button button-outline" onClick={() => setAttempt((n) => n + 1)}>
              <RotateCw size={18} aria-hidden="true" /> Réessayer
            </button>
          </div>
        )}

        {!data && loading && <DashboardSkeleton />}

        {data && (
          <div className={loading ? 'dash-body is-loading' : 'dash-body'}>
            {data.scope.type === 'etudiant' ? <StudentView data={data} /> : <ManagementView data={data} />}
          </div>
        )}
      </main>
    </>
  )
}

function scopeText(scope, user) {
  switch (scope.type) {
    case 'global':
      return `${ROLE_LABELS[user.role] ?? 'Vie étudiante'} · tous les clubs et l’ADE`
    case 'parrain':
      return scope.clubs.length
        ? `Clubs parrainés : ${scope.clubs.map((club) => club.nom).join(', ')}`
        : 'Vous ne parrainez aucun club pour le moment.'
    case 'bureau':
      return scope.clubs.map((club) => `${club.nom} · ${club.fonction}`).join(' · ')
    default:
      return 'Vos clubs et vos activités'
  }
}

/* Staff, sponsors and bureau members. */
function ManagementView({ data }) {
  const { kpis, budget, annee } = data
  const months = data.par_mois.map((month) => ({
    key: month.mois,
    label: formatMonthShort(month.mois),
    title: formatMonthLong(month.mois),
    values: month,
  }))
  const statuts = data.par_statut.map((row) => ({
    key: row.statut || 'aucun',
    label: STATUTS[row.statut]?.label ?? row.label,
    value: row.total,
    color: STATUTS[row.statut]?.color ?? OTHER_STATUT,
  }))
  const oneClub = data.scope.type === 'bureau' && data.scope.clubs.length === 1

  return (
    <>
      <section className="kpis" aria-label="Chiffres clés">
        <div className="kpi kpi-hero">
          <p className="kpi-label">Activités réalisées</p>
          <p className="kpi-value">{formatNumber(kpis.activites_realisees)}</p>
          <p className="kpi-note">en {annee}</p>
        </div>
        <Kpi label="En attente de validation" value={kpis.activites_en_attente} note="à traiter" />
        <Kpi label="Activités à venir" value={kpis.activites_a_venir} note="validées" />
        <Kpi label="Réservations en attente" value={kpis.reservations_en_attente} note="salles et espaces" />
        <Kpi
          label={oneClub ? 'Membres du club' : 'Membres'}
          value={kpis.membres}
          note={oneClub ? 'adhérents' : `dans ${formatNumber(kpis.clubs)} club${kpis.clubs > 1 ? 's' : ''}`}
        />
        <Kpi label="Documents générés" value={kpis.documents} note={`en ${annee}`} />
      </section>

      <div className="dash-grid">
        <ChartCard
          className="span-2"
          title="Activités par mois"
          description="Réalisées et prévues, de septembre à août. Les activités refusées ou annulées ne sont pas comptées."
          legend={PROGRESS}
          table={{
            caption: 'Activités par mois',
            columns: ['Mois', 'Réalisées', 'Prévues'],
            rows: data.par_mois.map((m) => [formatMonthLong(m.mois), m.realisees, m.prevues]),
          }}
        >
          <ColumnChart data={months} series={PROGRESS} emptyText={`Aucune activité en ${annee}.`} />
        </ChartCard>

        <BudgetPanel budget={budget} annee={annee} />

        <ChartCard
          title="Activités par statut"
          description={`Toutes les activités de ${annee}, selon leur étape de validation.`}
          table={{
            caption: 'Activités par statut',
            columns: ['Statut', 'Activités'],
            rows: statuts.map((s) => [s.label, s.value]),
          }}
        >
          <SegmentedBar parts={statuts} emptyText={`Aucune activité en ${annee}.`} />
        </ChartCard>

        {data.par_club.length > 0 && (
          <ChartCard
            title="Activités par club"
            description="Réalisées et prévues ; le total est au bout de chaque barre."
            legend={PROGRESS}
            table={{
              caption: 'Activités par club',
              columns: ['Club', 'Réalisées', 'Prévues', 'Dépensé'],
              rows: data.par_club.map((c) => [c.nom, c.realisees, c.prevues, formatMoney(c.depense)]),
            }}
          >
            <BarChart
              rows={data.par_club.map((club) => ({ key: club.id, label: club.nom, values: club }))}
              series={PROGRESS}
              emptyText={`Aucune activité en ${annee}.`}
            />
          </ChartCard>
        )}

        <ChartCard
          title="Occupation des espaces"
          description="Heures réservées (réservations acceptées)."
          table={{
            caption: 'Occupation des espaces',
            columns: ['Espace', 'Type', 'Capacité', 'Réservations', 'Heures'],
            rows: data.espaces.map((e) => [e.num_espace, e.type_espace ?? '—', e.capacite, e.reservations, formatHours(e.heures)]),
          }}
        >
          <BarChart
            rows={data.espaces.map((e) => ({
              key: e.num_espace,
              label: e.num_espace,
              values: e,
            }))}
            series={HOURS}
            formatValue={formatHours}
            emptyText={`Aucune salle réservée en ${annee}.`}
          />
        </ChartCard>

        <ListPanel title="À valider" count={kpis.activites_en_attente} empty="Aucune activité en attente de validation.">
          {data.en_attente.map((a) => (
            <ActivityItem key={a.id} activity={a} aside={a.budget !== null ? formatMoney(a.budget) : null} />
          ))}
        </ListPanel>

        <ListPanel title="Prochaines activités" count={kpis.activites_a_venir} empty="Aucune activité validée à venir.">
          {data.a_venir.map((a) => <ActivityItem key={a.id} activity={a} showPlace />)}
        </ListPanel>

        <ListPanel title="Réservations en attente" count={kpis.reservations_en_attente} empty="Aucune réservation en attente.">
          {data.reservations_en_attente.map((r) => (
            <li key={r.id} className="item">
              <DateChip date={r.date} />
              <div className="item-body">
                <p className="item-title">{r.espaces ?? 'Espace non précisé'}</p>
                <p className="item-meta">
                  <span><Clock size={14} aria-hidden="true" />{formatTimeRange(r.heure_debut, r.heure_fin)}</span>
                  <span>{r.activite}</span>
                  {r.clubs && <span>{r.clubs}</span>}
                </p>
              </div>
            </li>
          ))}
        </ListPanel>

        <ListPanel title="Dernières décisions" empty="Aucune décision pour le moment.">
          {data.decisions.map((d) => (
            <li key={d.id} className="item">
              <DecisionBadge statut={d.statut} label={d.label} />
              <div className="item-body">
                <p className="item-title">{d.activite}</p>
                <p className="item-meta">
                  <span>{formatDate(d.date)}</span>
                  <span>{d.par}</span>
                </p>
                {d.commentaire && <p className="item-comment">{d.commentaire}</p>}
              </div>
            </li>
          ))}
        </ListPanel>
      </div>
    </>
  )
}

/* Students outside any bureau. */
function StudentView({ data }) {
  const { kpis, annee } = data
  return (
    <>
      <section className="kpis kpis-student" aria-label="Chiffres clés">
        <div className="kpi kpi-hero">
          <p className="kpi-label">Activités à venir</p>
          <p className="kpi-value">{formatNumber(kpis.activites_a_venir)}</p>
          <p className="kpi-note">dans vos clubs</p>
        </div>
        <Kpi label="Mes clubs" value={kpis.clubs} note="adhésions" />
        <Kpi label="Participations" value={kpis.participations} note={`en ${annee}`} />
      </section>

      <div className="dash-grid">
        <section className="panel span-2" aria-labelledby="mes-clubs">
          <header className="panel-header"><h2 id="mes-clubs">Mes clubs</h2></header>
          {data.mes_clubs.length === 0 ? (
            <p className="chart-empty">Vous n’êtes membre d’aucun club pour le moment.</p>
          ) : (
            <ul className="club-cards">
              {data.mes_clubs.map((club) => (
                <li key={club.id}>
                  <p className="club-name">{club.nom}</p>
                  {club.categorie && <p className="club-category">{club.categorie}</p>}
                  <p className="item-meta">
                    <span><Users size={14} aria-hidden="true" />{formatNumber(club.membres)} membres</span>
                    {club.date_adhesion && <span>Membre depuis {formatDate(club.date_adhesion)}</span>}
                  </p>
                </li>
              ))}
            </ul>
          )}
        </section>

        <ListPanel title="Prochaines activités" count={kpis.activites_a_venir} empty="Aucune activité validée à venir dans vos clubs.">
          {data.a_venir.map((a) => (
            <ActivityItem key={a.id} activity={a} showPlace aside={a.inscrit ? <span className="badge badge-success">Inscrit</span> : null} />
          ))}
        </ListPanel>

        <ListPanel title="Mes participations" count={kpis.participations} empty={`Aucune participation en ${annee}.`}>
          {data.participations.map((a) => <ActivityItem key={a.id} activity={a} />)}
        </ListPanel>
      </div>
    </>
  )
}

function Kpi({ label, value, note }) {
  return (
    <div className="kpi">
      <p className="kpi-label">{label}</p>
      <p className="kpi-value">{formatNumber(value)}</p>
      {note && <p className="kpi-note">{note}</p>}
    </div>
  )
}

/* "Prix": what the carried-out activities planned to spend against what they spent. */
function BudgetPanel({ budget, annee }) {
  const { prevu_realisees: prevu, depense_realisees: depense, engage_a_venir: engage } = budget
  const ratio = prevu > 0 ? depense / prevu : 0
  const over = depense > prevu && prevu > 0

  return (
    <section className="panel budget" aria-labelledby="budget-title">
      <header className="panel-header">
        <h2 id="budget-title">Budget des activités</h2>
        <p>Activités réalisées en {annee}.</p>
      </header>
      {prevu === 0 && depense === 0 ? (
        <p className="chart-empty">Aucune dépense enregistrée en {annee}.</p>
      ) : (
        <>
          <p className="budget-spent">{formatMoney(depense)}</p>
          <p className="budget-of">dépensés sur {formatMoney(prevu)} prévus</p>
          <div className="meter" role="img" aria-label={`${formatPercent(ratio)} du budget prévu utilisé`}>
            <span style={{ width: `${Math.min(ratio, 1) * 100}%` }} />
          </div>
          <p className={over ? 'budget-ratio over' : 'budget-ratio'}>
            {over
              ? `Dépassement de ${formatMoney(depense - prevu)} sur le budget prévu`
              : `${formatPercent(ratio)} du budget prévu utilisé`}
          </p>
        </>
      )}
      <dl className="budget-next">
        <dt>Engagé pour les activités à venir</dt>
        <dd>{formatMoney(engage)}</dd>
      </dl>
    </section>
  )
}

function ListPanel({ title, count, empty, children }) {
  const items = Array.isArray(children) ? children : [children]
  const id = useId()
  return (
    <section className="panel" aria-labelledby={id}>
      <header className="panel-header panel-header-row">
        <h2 id={id}>{title}</h2>
        {count > items.length && <span className="panel-count">{items.length} sur {formatNumber(count)}</span>}
      </header>
      {items.length === 0 ? <p className="chart-empty">{empty}</p> : <ul className="item-list">{items}</ul>}
    </section>
  )
}

function ActivityItem({ activity, aside, showPlace = false }) {
  return (
    <li className="item">
      <DateChip date={activity.date} />
      <div className="item-body">
        <p className="item-title">{activity.nom}</p>
        <p className="item-meta">
          {activity.heure_debut && (
            <span><Clock size={14} aria-hidden="true" />{formatTimeRange(activity.heure_debut, activity.heure_fin)}</span>
          )}
          {showPlace && activity.lieu && <span><MapPin size={14} aria-hidden="true" />{activity.lieu}</span>}
          {activity.clubs && <span>{activity.clubs}</span>}
        </p>
      </div>
      {aside && <div className="item-aside">{aside}</div>}
    </li>
  )
}

function DateChip({ date }) {
  const day = parseDay(date)
  return (
    <time className="date-chip" dateTime={date.slice(0, 10)} title={formatDay(date)}>
      <span className="date-chip-day">{day.getDate()}</span>
      <span className="date-chip-month">{formatMonthShort(date.slice(0, 7))}</span>
    </time>
  )
}

function DecisionBadge({ statut, label }) {
  const [Icon, tone] = {
    validee: [CircleCheck, 'success'],
    refusee: [CircleX, 'error'],
  }[statut] ?? [CalendarClock, 'neutral']
  return (
    <span className={`badge badge-${tone} badge-decision`}>
      <Icon size={15} aria-hidden="true" />
      {label}
    </span>
  )
}

function DashboardSkeleton() {
  return (
    <div className="dash-skeleton" role="status">
      <span className="sr-only">Chargement du tableau de bord…</span>
      <div className="kpis" aria-hidden="true">
        {Array.from({ length: 6 }, (_, i) => <div key={i} className="kpi skeleton" />)}
      </div>
      <div className="panel skeleton skeleton-chart" aria-hidden="true" />
    </div>
  )
}
