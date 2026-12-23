import { Building2, ClipboardList, Mail, RotateCw, Search, Shield, Users, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
<<<<<<< HEAD
=======
import AppHeader from '../components/AppHeader.jsx'
>>>>>>> 4d04360 (club workflow)
import { DataTable } from '../components/Charts.jsx'
import YearArches, { YearArchesSkeleton } from '../components/YearArches.jsx'
import '../dashboard.css'
import { api } from '../lib/api.js'
import {
  formatDate,
  formatHours,
  formatLongDay,
  formatMoney,
  formatMonthLong,
  formatMonthShort,
  formatNumber,
  formatTimeRange,
  formatWeekday,
  parseDay,
} from '../lib/format.js'
import { usePageTitle } from '../lib/usePageTitle.js'

/* How an activity is drawn: solid when done, light when validated, dashed while it waits for a decision. */
const KIND_OF_STATUT = { realisee: 'done', archivee: 'done', validee: 'planned', en_attente: 'waiting' }
const KINDS = ['done', 'planned', 'waiting']

const ROLE_LABELS = {
  responsable_vie_estudiantine: 'Responsable Vie Estudiantine',
  administration: 'Administration',
}

// Spending a little more than planned is not worth a red figure.
const OVERRUN_TOLERANCE = 1.05
const DECISIONS_SHOWN = 4
const MAX_LINES = 24

// The no-break space keeps a number and its noun on the same line.
const plural = (count, one, many = `${one}s`) => `${formatNumber(count)}\u00a0${count > 1 ? many : one}`
const sum = (rows, key) => rows.reduce((total, row) => total + (row[key] ?? 0), 0)
const add = (counts) => counts.reduce((a, b) => a + b, 0)
const countByKind = (rows) => KINDS.map((kind) => rows.filter((row) => row.kind === kind).length)

/** Today as "2026-12-14", in local time. */
function localToday() {
  const now = new Date()
  return [now.getFullYear(), now.getMonth() + 1, now.getDate()].map((n) => String(n).padStart(2, '0')).join('-')
}

function inDays(date, today) {
  const days = Math.round((parseDay(date) - parseDay(today)) / 86_400_000)
  if (days === 0) return 'aujourd’hui'
  return days === 1 ? 'demain' : `dans ${days} jours`
}

export default function Dashboard() {
  const { user } = useAuth()
  const pageLabel = user?.is_administration ? 'Espace Administration' : 'Tableau de bord'
  usePageTitle(pageLabel)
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
  const View = data?.scope.type === 'etudiant' ? StudentView : ManagementView

  return (
<<<<<<< HEAD
=======
    <>
      <AppHeader />
>>>>>>> 4d04360 (club workflow)
      <main className={loading && data ? 'dash is-loading' : 'dash'} aria-busy={loading}>
        {!data && loading && <DashboardSkeleton />}

        {!loading && result?.error && (
          <div className="container dash-failed">
            <h1>{pageLabel}</h1>
            <Alert>{result.error}</Alert>
            <button type="button" className="button button-outline" onClick={() => setAttempt((n) => n + 1)}>
              <RotateCw size={18} aria-hidden="true" /> Réessayer
            </button>
          </div>
        )}

        {/* The key clears the chosen month and the filter when the year changes. */}
        {user?.is_administration && (
          <div className="admin-quickbar">
            <div className="container admin-quickbar-inner">
              <span className="admin-quickbar-label">
                <Shield size={16} aria-hidden="true" /> Contrôle administratif
              </span>
              <div className="admin-quickbar-links">
                <Link to="/administration?tab=users" className="button button-outline button-sm">
                  <Users size={15} aria-hidden="true" /> Utilisateurs &amp; sanctions
                </Link>
                <Link to="/administration?tab=clubs" className="button button-outline button-sm">
                  <Building2 size={15} aria-hidden="true" /> Gouvernance clubs
                </Link>
                <Link to="/administration?tab=messages" className="button button-primary button-sm">
                  <Mail size={15} aria-hidden="true" /> Diffuser e-mail + message
                </Link>
                <Link to="/administration?tab=audit" className="button button-quiet button-sm">
                  <ClipboardList size={15} aria-hidden="true" /> Annonce &amp; audit
                </Link>
              </div>
            </div>
          </div>
        )}

        {data && (
          <View
            key={data.annee}
            data={data}
            user={user}
            yearSelect={<YearSelect annees={data.annees} value={annee || data.annee} onChange={setAnnee} />}
          />
        )}
      </main>
<<<<<<< HEAD
=======
    </>
>>>>>>> 4d04360 (club workflow)
  )
}

function YearSelect({ annees, value, onChange }) {
  return (
    <div className="year-field">
      <label htmlFor="annee">Année universitaire</label>
      <select id="annee" value={value} onChange={(event) => onChange(event.target.value)}>
        {annees.map((label) => <option key={label} value={label}>{label}</option>)}
      </select>
    </div>
  )
}

function scopeText(scope, user) {
  switch (scope.type) {
    case 'global':
      return `${ROLE_LABELS[user.role] ?? 'Vie étudiante'}, tous les clubs et l’ADE`
    case 'parrain':
      return scope.clubs.length
        ? `Marraine ou parrain : ${scope.clubs.map((club) => club.nom).join(', ')}`
        : 'Marraine ou parrain, aucun club pour le moment'
    case 'bureau':
      return scope.clubs.map((club) => `${club.nom}, ${club.fonction}`).join(' · ')
    default:
      return `Bonjour ${user.prenom}`
  }
}

/** The blue block: what matters now as a title, then the year drawn as arches. */
function YearHero({ scope, title, yearSelect, months, activities, month, onMonth, today, legend, children }) {
  const chosen = month ? activities.filter((activity) => activity.date.startsWith(month)) : []
  const waiting = chosen.filter((activity) => activity.kind === 'waiting').length

  return (
    <section className="year-hero">
      <div className="container">
        <div className="year-top">
          <div>
            <p className="year-scope">{scope}</p>
            <h1>{title}</h1>
            <p className="year-lead">{children}</p>
          </div>
          {yearSelect}
        </div>
        <YearArches months={months} activities={activities} selected={month} onSelect={onMonth} today={today} />
        <div className="year-key">
          <ul>
            {legend.filter((item) => item.count > 0).map((item) => (
              <li key={item.kind}><span className={`key-line key-${item.kind}`} aria-hidden="true" />{item.label}</li>
            ))}
          </ul>
          <p aria-live="polite">
            {month
              ? `${formatMonthLong(month)} : ${plural(chosen.length, 'activité')}${waiting > 0 ? `, dont ${waiting} en attente` : ''}`
              : activities.length > 0 && 'Une ligne = une activité. Choisissez un mois pour filtrer.'}
          </p>
        </div>
      </div>
    </section>
  )
}

function MonthReset({ month, onClear }) {
  if (!month) return null
  return (
    <button type="button" className="month-reset" onClick={onClear} aria-label={`Retirer le filtre ${formatMonthLong(month)}`}>
      {formatMonthLong(month)} <X size={16} aria-hidden="true" />
    </button>
  )
}

/** Title and first sentences for staff, sponsors and bureau members, from the most to the least pressing. */
function managementHeadline({ waiting, planned, done, annee, today }) {
  const next = (rows) => rows.find((activity) => activity.date.slice(0, 10) >= today)

  if (waiting.length > 0) {
    const first = next(waiting)
    const rooms = waiting.filter((activity) => activity.salle_demandee).length
    if (waiting.length === 1) {
      const [only] = waiting
      return [
        'Une activité attend une décision',
        `${only.nom}, prévue le ${formatLongDay(only.date)}${first ? `, ${inDays(only.date, today)}` : ''}.${rooms ? ' La salle est aussi à confirmer.' : ''}`,
      ]
    }
    return [
      `${waiting.length} activités attendent une décision`,
      [
        first && `La plus proche, ${first.nom}, est prévue le ${formatLongDay(first.date)}, ${inDays(first.date, today)}.`,
        rooms > 0 && `${plural(rooms, 'demande porte', 'demandes portent')} aussi sur une salle.`,
      ].filter(Boolean).join(' '),
    ]
  }

  const first = next(planned)
  if (first) {
    return [
      'Aucune décision en attente',
      `Prochaine activité : ${first.nom}, le ${formatLongDay(first.date)}, ${inDays(first.date, today)}.`,
    ]
  }

  return done.length > 0
    ? [`${plural(done.length, 'activité réalisée', 'activités réalisées')} en ${annee}`, 'Aucune autre activité n’est prévue pour cette année.']
    : [`Aucune activité en ${annee}`, 'Les activités proposées par les clubs apparaîtront ici.']
}

/* Staff, sponsors and bureau members. */
function ManagementView({ data, user, yearSelect }) {
  const [month, setMonth] = useState(null)
  const [query, setQuery] = useState('')
  const today = localToday()

  const activities = data.activites.map((activity) => ({ ...activity, kind: KIND_OF_STATUT[activity.statut] }))
  const [done, planned, waiting] = KINDS.map((kind) => activities.filter((activity) => activity.kind === kind))
  const [title, lead] = managementHeadline({ waiting, planned, done, annee: data.annee, today })
  const elsewhere = data.kpis.activites_en_attente - waiting.length

  const needle = query.trim().toLowerCase()
  const matches = (...fields) =>
    !needle || fields.some((value) => String(value ?? '').toLowerCase().includes(needle))
  const visible = (rows) =>
    rows.filter((row) => (!month || row.date.startsWith(month)) && matches(row.nom, row.clubs, row.lieu))
  const filtered = Boolean(month || needle)

  const rooms = visible(data.salles_a_confirmer.map((r) => ({
    ...r,
    nom: r.activite ?? 'Réservation sans activité',
    lieu: r.espaces,
    salle_demandee: true,
  })))
  const carriedOut = visible(done)
  const decisions = data.decisions
    .filter((d) => matches(d.activite, d.par, d.commentaire, d.label))
    .slice(0, DECISIONS_SHOWN)

  return (
    <>
      <YearHero
        scope={scopeText(data.scope, user)}
        title={title}
        yearSelect={yearSelect}
        months={data.mois}
        activities={activities}
        month={month}
        onMonth={setMonth}
        today={today}
        legend={[
          { kind: 'done', count: done.length, label: plural(done.length, 'réalisée') },
          { kind: 'planned', count: planned.length, label: plural(planned.length, 'validée') },
          { kind: 'waiting', count: waiting.length, label: `${waiting.length} en attente` },
        ]}
      >
        {lead}
        {elsewhere > 0 && ` ${plural(elsewhere, 'demande concerne', 'demandes concernent')} une autre année universitaire.`}
      </YearHero>

      <div className="container">
        <div className="agenda-tools">
          <div className="dash-search">
            <Search size={16} aria-hidden="true" />
            <input
              type="search"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="Filtrer par activité, club, salle…"
              aria-label="Filtrer les listes"
            />
            {query && (
              <button type="button" className="dash-search-clear" onClick={() => setQuery('')} aria-label="Effacer le filtre">
                <X size={15} aria-hidden="true" />
              </button>
            )}
          </div>
          <MonthReset month={month} onClear={() => setMonth(null)} />
        </div>

        <div className="agenda">
          <div>
            <Agenda
              title={user.role === 'responsable_vie_estudiantine' ? 'À décider' : 'En attente de décision'}
              empty={filtered ? 'Aucune demande ne correspond à ce filtre.' : 'Aucune activité en attente de décision.'}
            >
              {visible(waiting).map((a) => <AgendaRow key={a.id} activity={a} amount={a.budget} today={today} wide />)}
            </Agenda>

            {rooms.length > 0 && (
              <Agenda title="Salles à confirmer">
                {rooms.map((r) => <AgendaRow key={r.id} activity={r} today={today} wide />)}
              </Agenda>
            )}

            {carriedOut.length > 0 && (
              <Agenda title="Réalisées">
                {carriedOut.map((a) => <AgendaRow key={a.id} activity={a} amount={a.cout_reel} today={today} wide />)}
              </Agenda>
            )}
          </div>

          <div>
            <Agenda
              title="Au programme"
              empty={filtered ? 'Aucune activité validée ne correspond à ce filtre.' : 'Aucune activité validée à venir.'}
            >
              {visible(planned).map((a) => <AgendaRow key={a.id} activity={a} today={today} />)}
            </Agenda>

            <section className="agenda-block">
              <h2>Dernières décisions</h2>
              {decisions.length === 0 ? (
                <p className="agenda-empty">{needle ? 'Aucune décision ne correspond à ce filtre.' : 'Aucune décision pour le moment.'}</p>
              ) : (
                <ul className="decisions">
                  {decisions.map((d) => (
                    <li key={d.id}>
                      <p><strong>{d.activite}</strong>, <span className={`decision-${d.statut}`}>{d.label.toLowerCase()}</span></p>
                      <p className="row-meta">{formatDate(d.date)}, {d.par}</p>
                      {d.commentaire && <p className="row-meta">{d.commentaire}</p>}
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </div>
        </div>
      </div>

      <YearInLines data={data} activities={activities} />
    </>
  )
}

/** The year's totals, drawn with the same lines as the arches. */
function YearInLines({ data, activities }) {
  const { annee, kpis, scope } = data
  const [done, planned, waiting] = KINDS.map((kind) => activities.filter((activity) => activity.kind === kind))

  const spent = sum(done, 'cout_reel')
  const expected = sum(done, 'budget')
  const money = [spent, sum(planned, 'budget'), sum(waiting, 'budget')]
  const over = expected > 0 && spent > expected * OVERRUN_TOLERANCE

  const clubs = data.par_club.map((club) => ({
    name: club.nom,
    counts: [club.realisees, club.validees, club.en_attente],
    spent: club.depense,
  }))
  const ade = activities.filter((activity) => activity.clubs === 'ADE')
  if (clubs.length > 0 && ade.length > 0) {
    clubs.push({ name: 'ADE', counts: countByKind(ade), spent: sum(ade, 'cout_reel') })
  }

  const rooms = data.espaces.map((room) => ({
    name: room.num_espace,
    capacity: room.capacite,
    counts: [room.passees, room.a_venir, room.demandees],
  }))
  const usedRooms = rooms.filter((room) => add(room.counts) > 0)
  const unusedRooms = rooms.filter((room) => add(room.counts) === 0)

  // Refused, cancelled and unknown statuses are counted here, not drawn.
  const notDrawn = data.par_statut.filter((row) => !KIND_OF_STATUT[row.statut])
  const oneClub = scope.type === 'bureau' && scope.clubs.length === 1

  return (
    <section className="year-lines">
      <div className="container">
        <h2>L’année {annee} en lignes</h2>
        <div className="year-lines-grid">
          <section>
            <h3>Budget</h3>
            {add(money) > 0 && (
              <div className="money" aria-hidden="true">
                {KINDS.map((kind, i) => money[i] > 0 && (
                  <span key={kind} className={`money-${kind}`} style={{ flexGrow: money[i] }} />
                ))}
              </div>
            )}
            <dl className="sums">
              <div className={over ? 'is-over' : undefined}>
                <dt>Dépensé{expected > 0 && ` (prévu : ${formatMoney(expected)})`}</dt>
                <dd>{formatMoney(spent)}</dd>
              </div>
              <div><dt>Validé, pas encore réalisé</dt><dd>{formatMoney(money[1])}</dd></div>
              <div><dt>Demandé, pas encore validé</dt><dd>{formatMoney(money[2])}</dd></div>
            </dl>
          </section>

          {clubs.length > 0 && (
            <section>
              <h3>Clubs, en activités</h3>
              <Tally rows={clubs} format={formatNumber} />
              <DataTable
                caption={`Activités par club ${annee}`}
                columns={['Club', 'Réalisées', 'Validées', 'En attente', 'Dépensé']}
                rows={clubs.map((club) => [club.name, ...club.counts, formatMoney(club.spent)])}
              />
            </section>
          )}

          <section>
            <h3>Salles, en heures</h3>
            {usedRooms.length > 0
              ? <Tally rows={usedRooms} format={formatHours} />
              : <p className="agenda-empty">Aucune salle réservée en {annee}.</p>}
            {usedRooms.length > 0 && unusedRooms.length > 0 && (
              <p className="year-lines-note">Aucune demande pour {unusedRooms.map((room) => room.name).join(', ')}.</p>
            )}
            {rooms.length > 0 && (
              <DataTable
                caption={`Occupation des salles ${annee}`}
                columns={['Salle', 'Places', 'Passées', 'À venir', 'Demandées']}
                rows={rooms.map((room) => [room.name, room.capacity, ...room.counts.map(formatHours)])}
              />
            )}
          </section>
        </div>

        <div className="year-lines-end">
          <p>
            {!oneClub && `${plural(kpis.clubs, 'club')}, `}
            {plural(kpis.membres, 'membre')}, {plural(kpis.documents, 'document généré', 'documents générés')}.
            {notDrawn.length > 0 && ` Activités non dessinées : ${notDrawn.map((row) => `${row.label.toLowerCase()} (${row.total})`).join(', ')}.`}
          </p>
          <DataTable
            label="Voir les activités par mois"
            caption={`Activités par mois ${annee}`}
            columns={['Mois', 'Réalisées', 'Validées', 'En attente']}
            rows={data.mois.map((month) => [
              formatMonthLong(month),
              ...countByKind(activities.filter((activity) => activity.date.startsWith(month))),
            ])}
          />
        </div>
      </div>
    </section>
  )
}

/** One line per activity or per hour; when a row would be too long, each line stands for several. */
function Tally({ rows, format }) {
  const unit = Math.max(1, Math.ceil(Math.max(...rows.map((row) => add(row.counts))) / MAX_LINES))

  return (
    <>
      <ul className="tally">
        {rows.map((row) => (
          <li key={row.name}>
            <span className="tally-name">{row.name.replace(/^Club /, '')}</span>
            <span className="tally-lines" aria-hidden="true">
              {KINDS.flatMap((kind, k) => Array.from(
                { length: Math.ceil(row.counts[k] / unit) },
                (_, i) => <span key={`${kind}${i}`} className={`line-${kind}`} />,
              ))}
            </span>
            <span className="tally-total">{format(add(row.counts))}</span>
          </li>
        ))}
      </ul>
      {unit > 1 && <p className="year-lines-note">Une ligne = {format(unit)}.</p>}
    </>
  )
}

/* Students outside any bureau. */
function StudentView({ data, user, yearSelect }) {
  const [month, setMonth] = useState(null)
  const today = localToday()

  // The API sends the latest participation first; the timetable reads in date order.
  const past = data.participations.map((a) => ({ ...a, kind: 'done' })).reverse()
  const coming = data.a_venir.map((a) => ({ ...a, kind: 'planned' }))
  const comingThisYear = coming.filter((a) => data.mois.includes(a.date.slice(0, 7)))
  const visible = (rows) => rows.filter((a) => !month || a.date.startsWith(month))
  const next = coming[0]

  return (
    <>
      <YearHero
        scope={scopeText(data.scope, user)}
        title={next
          ? <>{next.nom}, <span className="keep">{formatWeekday(next.date)} {formatLongDay(next.date)}</span></>
          : 'Rien de prévu pour le moment'}
        yearSelect={yearSelect}
        months={data.mois}
        activities={[...past, ...comingThisYear]}
        month={month}
        onMonth={setMonth}
        today={today}
        legend={[
          { kind: 'done', count: past.length, label: plural(past.length, 'participation') },
          { kind: 'planned', count: comingThisYear.length, label: `${comingThisYear.length} à venir` },
        ]}
      >
        {next
          ? `${[
            `Votre prochaine activité, ${inDays(next.date, today)}`,
            formatTimeRange(next.heure_debut, next.heure_fin),
            next.lieu,
            next.clubs,
          ].filter(Boolean).join(', ')}.`
          : 'Les prochaines activités validées de vos clubs apparaîtront ici.'}
      </YearHero>

      <div className="container">
        <div className="agenda agenda-student">
          <div>
            <Agenda
              title="À venir dans vos clubs"
              empty={month ? 'Rien de prévu ce mois-ci.' : 'Aucune activité validée à venir dans vos clubs.'}
              action={<MonthReset month={month} onClear={() => setMonth(null)} />}
            >
              {visible(coming).map((a) => (
                <AgendaRow key={a.id} activity={a} today={today} note={a.inscrit ? 'Inscription faite' : null} />
              ))}
            </Agenda>
            <Agenda
              title="Vous y étiez"
              empty={month ? 'Aucune participation ce mois-ci.' : `Aucune participation en ${data.annee}.`}
            >
              {visible(past).map((a) => <AgendaRow key={a.id} activity={a} today={today} />)}
            </Agenda>
          </div>

          <section className="agenda-block">
            <h2>Vos clubs</h2>
            {data.mes_clubs.length === 0 ? (
              <p className="agenda-empty">Vous n’êtes membre d’aucun club pour le moment.</p>
            ) : (
              <ul className="my-clubs">
                {data.mes_clubs.map((club) => (
                  <li key={club.id}>
                    <h3>{club.nom}</h3>
                    <p>{[club.categorie, plural(club.membres, 'membre')].filter(Boolean).join(', ')}</p>
                    {club.date_adhesion && <p>Membre depuis {formatMonthLong(club.date_adhesion.slice(0, 7))}</p>}
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
      </div>
    </>
  )
}

function Agenda({ title, empty, action, children }) {
  return (
    <section className="agenda-block">
      <div className="agenda-head"><h2>{title}</h2>{action}</div>
      {children.length === 0 ? <p className="agenda-empty">{empty}</p> : <ul>{children}</ul>}
    </section>
  )
}

/** One line of the timetable. "wide" gives the place and the amount their own columns. */
function AgendaRow({ activity, amount, note, today, wide = false }) {
  const { date, nom, clubs, lieu } = activity
  const when = [formatWeekday(date), formatTimeRange(activity.heure_debut, activity.heure_fin)].filter(Boolean).join(', ')
  const late = activity.kind !== 'done' && date.slice(0, 10) < today

  return (
    <li className={wide ? 'row row-wide' : 'row'}>
      <time className="row-date" dateTime={date.slice(0, 10)}>
        <span className="row-day">{parseDay(date).getDate()}</span>
        <span>{formatMonthShort(date.slice(0, 7))}</span>
      </time>
      <div>
        <p className="row-title">{nom}</p>
        {clubs && <p className="row-meta">{clubs}</p>}
        {late && <p className="row-late">Date passée</p>}
      </div>
      <div className="row-place row-meta">
        <p>{when}</p>
        {lieu && <p>{lieu}{activity.salle_demandee && ', demandée'}</p>}
      </div>
      {amount != null && <p className="row-aside">{formatMoney(amount)}</p>}
      {note && <p className="row-aside">{note}</p>}
    </li>
  )
}

function DashboardSkeleton() {
  return (
    <section className="year-hero" role="status">
      <div className="container">
        <span className="sr-only">Chargement du tableau de bord…</span>
        <div className="year-top year-top-loading" aria-hidden="true" />
        <YearArchesSkeleton />
        <div className="year-key" aria-hidden="true" />
      </div>
    </section>
  )
}
