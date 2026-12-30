import { Building2, ClipboardList, ListChecks, Mail, Plus, RefreshCw, RotateCw, Search, Shield, Users, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import BureauAttendu from '../components/clubs/BureauAttendu.jsx'
import { DataTable } from '../components/Charts.jsx'
import YearArches, { YearArchesSkeleton } from '../components/YearArches.jsx'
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
  localToday,
  parseDay,
} from '../lib/format.js'
import { estPresident } from '../lib/postes.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t, tn } from '../lib/i18n.js'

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

const sum = (rows, key) => rows.reduce((total, row) => total + (row[key] ?? 0), 0)
const add = (counts) => counts.reduce((a, b) => a + b, 0)
const countByKind = (rows) => KINDS.map((kind) => rows.filter((row) => row.kind === kind).length)

function inDays(date, today) {
  const days = Math.round((parseDay(date) - parseDay(today)) / 86_400_000)
  if (days === 0) return t('aujourd’hui')
  return days === 1 ? t('demain') : tn(days, 'dans {count} jour', 'dans {count} jours')
}

export default function Dashboard() {
  const { user } = useAuth()
  const pageLabel = user?.is_administration ? t('Espace Administration') : t('Tableau de bord')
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
      <main className={loading && data ? 'dash is-loading' : 'dash'} aria-busy={loading}>
        {!data && loading && <DashboardSkeleton />}

        {!loading && result?.error && (
          <div className="container dash-failed">
            <h1>{pageLabel}</h1>
            <Alert>{result.error}</Alert>
            <button type="button" className="button button-outline" onClick={() => setAttempt((n) => n + 1)}>
              <RotateCw size={18} aria-hidden="true" />{' '}{t('Réessayer')}
            </button>
          </div>
        )}

        {/* The key clears the chosen month and the filter when the year changes. */}
        {user?.is_administration && (
          <div className="admin-quickbar">
            <div className="container admin-quickbar-inner">
              <span className="admin-quickbar-label">
                <Shield size={16} aria-hidden="true" />{' '}{t('Contrôle administratif')}
              </span>
              <div className="admin-quickbar-links">
                <Link to="/administration?tab=users" className="button button-outline button-sm">
                  <Users size={15} aria-hidden="true" />{' '}{t('Utilisateurs & sanctions')}
                </Link>
                <Link to="/administration?tab=clubs" className="button button-outline button-sm">
                  <Building2 size={15} aria-hidden="true" />{' '}{t('Gouvernance clubs')}
                </Link>
                {user.admin_permissions?.includes('clubs') && (
                  <Link to="/renouvellement" className="button button-outline button-sm">
                    <RefreshCw size={15} aria-hidden="true" />{' '}{t('Renouvellement des bureaux')}
                  </Link>
                )}
                <Link to="/administration?tab=messages" className="button button-primary button-sm">
                  <Mail size={15} aria-hidden="true" />{' '}{t('Diffuser e-mail + message')}
                </Link>
                <Link to="/administration?tab=audit" className="button button-quiet button-sm">
                  <ClipboardList size={15} aria-hidden="true" />{' '}{t('Annonce & audit')}
                </Link>
              </div>
            </div>
          </div>
        )}

        <BureauAttendu postes={user?.postes} />

        {data && (
          <View
            key={data.annee}
            data={data}
            user={user}
            yearSelect={<YearSelect annees={data.annees} value={annee || data.annee} onChange={setAnnee} />}
          />
        )}
      </main>
  )
}

function YearSelect({ annees, value, onChange }) {
  return (
    <div className="year-field">
      <label htmlFor="annee">{t('Année universitaire')}</label>
      <select id="annee" value={value} onChange={(event) => onChange(event.target.value)}>
        {annees.map((label) => <option key={label} value={label}>{label}</option>)}
      </select>
    </div>
  )
}

function scopeText(scope, user) {
  switch (scope.type) {
    case 'global':
      return t('{role}, tous les clubs et l’ADE', { role: t(ROLE_LABELS[user.role] ?? 'Vie étudiante') })
    case 'parrain':
      return scope.clubs.length
        ? t('Marraine ou parrain : {clubs}', { clubs: scope.clubs.map((club) => club.nom).join(', ') })
        : t('Marraine ou parrain, aucun club pour le moment')
    case 'bureau':
      return scope.clubs.map((club) => `${club.nom}, ${t(club.fonction)}`).join(' · ')
    default:
      return t('Bonjour {prenom}', { prenom: user.prenom })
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
              ? `${formatMonthLong(month)} : ${tn(chosen.length, '{count} activité', '{count} activités')}${waiting > 0 ? t(', dont {nombre} en attente', { nombre: waiting }) : ''}`
              : activities.length > 0 && t('Une ligne = une activité. Choisissez un mois pour filtrer.')}
          </p>
        </div>
      </div>
    </section>
  )
}

function MonthReset({ month, onClear }) {
  if (!month) return null
  return (
    <button type="button" className="month-reset" onClick={onClear} aria-label={t('Retirer le filtre {month}', { month: formatMonthLong(month) })}>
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
        t('Une activité attend une décision'),
        [
          first
            ? t('{nom}, prévue le {date}, {delai}.', { nom: only.nom, date: formatLongDay(only.date), delai: inDays(only.date, today) })
            : t('{nom}, prévue le {date}.', { nom: only.nom, date: formatLongDay(only.date) }),
          rooms > 0 && t('La salle est aussi à confirmer.'),
        ].filter(Boolean).join(' '),
      ]
    }
    return [
      tn(waiting.length, '{count} activité attend une décision', '{count} activités attendent une décision'),
      [
        first && t('La plus proche, {nom}, est prévue le {date}, {delai}.', { nom: first.nom, date: formatLongDay(first.date), delai: inDays(first.date, today) }),
        rooms > 0 && tn(rooms, '{count} demande porte aussi sur une salle.', '{count} demandes portent aussi sur une salle.'),
      ].filter(Boolean).join(' '),
    ]
  }

  const first = next(planned)
  if (first) {
    return [
      t('Aucune décision en attente'),
      t('Prochaine activité : {nom}, le {date}, {delai}.', { nom: first.nom, date: formatLongDay(first.date), delai: inDays(first.date, today) }),
    ]
  }

  return done.length > 0
    ? [tn(done.length, '{count} activité réalisée en {annee}', '{count} activités réalisées en {annee}', { annee }), t('Aucune autre activité n’est prévue pour cette année.')]
    : [t('Aucune activité en {annee}', { annee }), t('Les activités proposées par les clubs apparaîtront ici.')]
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
  const preside = data.scope.type === 'bureau' && data.scope.clubs.some((club) => estPresident(club.fonction))

  const rooms = visible(data.salles_a_confirmer.map((r) => ({
    ...r,
    nom: r.activite ?? t('Réservation sans activité'),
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
          { kind: 'done', count: done.length, label: tn(done.length, '{count} réalisée', '{count} réalisées') },
          { kind: 'planned', count: planned.length, label: tn(planned.length, '{count} validée', '{count} validées') },
          { kind: 'waiting', count: waiting.length, label: t('{nombre} en attente', { nombre: waiting.length }) },
        ]}
      >
        {lead}
        {elsewhere > 0 && ` ${tn(elsewhere, '{count} demande concerne une autre année universitaire.', '{count} demandes concernent une autre année universitaire.')}`}
      </YearHero>

      <div className="container">
        <div className="agenda-tools">
          <div className="dash-search">
            <Search size={16} aria-hidden="true" />
            <input
              type="search"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder={t('Filtrer par activité, club, salle…')}
              aria-label={t('Filtrer les listes')}
            />
            {query && (
              <button type="button" className="dash-search-clear" onClick={() => setQuery('')} aria-label={t('Effacer le filtre')}>
                <X size={15} aria-hidden="true" />
              </button>
            )}
          </div>
          <MonthReset month={month} onClear={() => setMonth(null)} />
          <div className="agenda-actions">
            <Link to="/activites" className="button button-outline button-sm"><ListChecks size={15} aria-hidden="true" /> {t('Suivre les activités')}</Link>
            {preside && <Link to="/activites?proposer=1" className="button button-primary button-sm"><Plus size={15} aria-hidden="true" /> {t('Proposer une activité')}</Link>}
          </div>
        </div>

        <div className="agenda">
          <div>
            <Agenda
              title={t('En attente de décision')}
              empty={filtered ? t('Aucune demande ne correspond à ce filtre.') : t('Aucune activité en attente de décision.')}
            >
              {visible(waiting).map((a) => <AgendaRow key={a.id} activity={a} amount={a.budget} today={today} wide />)}
            </Agenda>

            {rooms.length > 0 && (
              <Agenda title={t('Salles à confirmer')}>
                {rooms.map((r) => <AgendaRow key={r.id} activity={r} today={today} wide />)}
              </Agenda>
            )}

            {carriedOut.length > 0 && (
              <Agenda title={t('Réalisées')}>
                {carriedOut.map((a) => <AgendaRow key={a.id} activity={a} amount={a.cout_reel} today={today} wide />)}
              </Agenda>
            )}
          </div>

          <div>
            <Agenda
              title={t('Au programme')}
              empty={filtered ? t('Aucune activité validée ne correspond à ce filtre.') : t('Aucune activité validée à venir.')}
            >
              {visible(planned).map((a) => <AgendaRow key={a.id} activity={a} today={today} />)}
            </Agenda>

            <section className="agenda-block">
              <h2>{t('Dernières décisions')}</h2>
              {decisions.length === 0 ? (
                <p className="agenda-empty">{needle ? t('Aucune décision ne correspond à ce filtre.') : t('Aucune décision pour le moment.')}</p>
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
        <h2>{t('L’année {annee} en lignes', { annee })}</h2>
        <div className="year-lines-grid">
          <section>
            <h3>{t('Budget')}</h3>
            {add(money) > 0 && (
              <div className="money" aria-hidden="true">
                {KINDS.map((kind, i) => money[i] > 0 && (
                  <span key={kind} className={`money-${kind}`} style={{ flexGrow: money[i] }} />
                ))}
              </div>
            )}
            <dl className="sums">
              <div className={over ? 'is-over' : undefined}>
                <dt>{expected > 0 ? t('Dépensé (prévu : {montant})', { montant: formatMoney(expected) }) : t('Dépensé')}</dt>
                <dd>{formatMoney(spent)}</dd>
              </div>
              <div><dt>{t('Validé, pas encore réalisé')}</dt><dd>{formatMoney(money[1])}</dd></div>
              <div><dt>{t('Demandé, pas encore validé')}</dt><dd>{formatMoney(money[2])}</dd></div>
            </dl>
          </section>

          {clubs.length > 0 && (
            <section>
              <h3>{t('Clubs, en activités')}</h3>
              <Tally rows={clubs} format={formatNumber} />
              <DataTable
                caption={`${t('Activités par club')} ${annee}`}
                columns={['Club', 'Réalisées', 'Validées', 'En attente', 'Dépensé'].map((label) => t(label))}
                rows={clubs.map((club) => [club.name, ...club.counts, formatMoney(club.spent)])}
              />
            </section>
          )}

          <section>
            <h3>{t('Salles, en heures')}</h3>
            {usedRooms.length > 0
              ? <Tally rows={usedRooms} format={formatHours} />
              : <p className="agenda-empty">{t('Aucune salle réservée en {annee}.', { annee })}</p>}
            {usedRooms.length > 0 && unusedRooms.length > 0 && (
              <p className="year-lines-note">{t('Aucune demande pour {v2}.', { v2: unusedRooms.map((room) => room.name).join(', ') })}</p>
            )}
            {rooms.length > 0 && (
              <DataTable
                caption={`${t('Occupation des salles')} ${annee}`}
                columns={['Salle', 'Places', 'Passées', 'À venir', 'Demandées'].map((label) => t(label))}
                rows={rooms.map((room) => [room.name, room.capacity, ...room.counts.map(formatHours)])}
              />
            )}
          </section>
        </div>

        <div className="year-lines-end">
          <p>
            {[
              !oneClub && tn(kpis.clubs, '{count} club', '{count} clubs'),
              tn(kpis.membres, '{count} membre', '{count} membres'),
              tn(kpis.documents, '{count} document généré', '{count} documents générés'),
            ].filter(Boolean).join(t(', '))}.
            {notDrawn.length > 0 && ` ${t('Activités non dessinées : {liste}.', { liste: notDrawn.map((row) => `${row.label.toLowerCase()} (${row.total})`).join(t(', ')) })}`}
          </p>
          <DataTable
            label={t('Voir les activités par mois')}
            caption={`${t('Activités par mois')} ${annee}`}
            columns={['Mois', 'Réalisées', 'Validées', 'En attente'].map((label) => t(label))}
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
      {unit > 1 && <p className="year-lines-note">{t('Une ligne = {unit}.', { unit: format(unit) })}</p>}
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
          : t('Rien de prévu pour le moment')}
        yearSelect={yearSelect}
        months={data.mois}
        activities={[...past, ...comingThisYear]}
        month={month}
        onMonth={setMonth}
        today={today}
        legend={[
          { kind: 'done', count: past.length, label: tn(past.length, '{count} participation', '{count} participations') },
          { kind: 'planned', count: comingThisYear.length, label: t('{nombre} à venir', { nombre: comingThisYear.length }) },
        ]}
      >
        {next
          ? `${[
            t('Votre prochaine activité, {delai}', { delai: inDays(next.date, today) }),
            formatTimeRange(next.heure_debut, next.heure_fin),
            next.lieu,
            next.clubs,
          ].filter(Boolean).join(', ')}.`
          : t('Les prochaines activités validées de vos clubs apparaîtront ici.')}
      </YearHero>

      <div className="container">
        <div className="agenda agenda-student">
          <div>
            <Agenda
              title={t('À venir dans vos clubs')}
              empty={month ? t('Rien de prévu ce mois-ci.') : t('Aucune activité validée à venir dans vos clubs.')}
              action={<MonthReset month={month} onClear={() => setMonth(null)} />}
            >
              {visible(coming).map((a) => (
                <AgendaRow key={a.id} activity={a} today={today} note={a.inscrit ? t('Inscription faite') : null} />
              ))}
            </Agenda>
            <Agenda
              title={t('Vous y étiez')}
              empty={month ? t('Aucune participation ce mois-ci.') : t('Aucune participation en {annee}.', { annee: data.annee })}
            >
              {visible(past).map((a) => <AgendaRow key={a.id} activity={a} today={today} />)}
            </Agenda>
          </div>

          <section className="agenda-block">
            {data.annonces.length > 0 && (
              <div className="student-news">
                <h2>{t('Annonces de vos clubs')}</h2>
                <ul className="my-clubs">
                  {data.annonces.map((news) => (
                    <li key={news.id}>
                      <h3 dir="auto">{news.titre}</h3>
                      <p dir="auto" className="student-news-body">{news.contenu}</p>
                      <p><Link to={`/clubs/${news.club_id}`}>{news.club}</Link>, {formatLongDay(news.created_at)}</p>
                    </li>
                  ))}
                </ul>
              </div>
            )}
            <h2>{t('Vos clubs')}</h2>
            {data.mes_clubs.length === 0 ? (
              <p className="agenda-empty">{t('Vous n’êtes membre d’aucun club pour le moment.')}</p>
            ) : (
              <ul className="my-clubs">
                {data.mes_clubs.map((club) => (
                  <li key={club.id}>
                    <h3><Link to={`/clubs/${club.id}`}>{club.nom}</Link></h3>
                    <p>{[club.categorie && t(club.categorie), tn(club.membres, '{count} membre', '{count} membres')].filter(Boolean).join(', ')}</p>
                    {club.date_adhesion && <p>{t('Membre depuis {v2}', { v2: formatMonthLong(club.date_adhesion.slice(0, 7)) })}</p>}
                  </li>
                ))}
              </ul>
            )}
            <p className="student-discover"><Link to="/clubs">{t('Découvrir les autres clubs')}</Link></p>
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
        {late && <p className="row-late">{t('Date passée')}</p>}
      </div>
      <div className="row-place row-meta">
        <p>{when}</p>
        {lieu && <p>{lieu}{activity.salle_demandee && t(', demandée')}</p>}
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
        <span className="sr-only">{t('Chargement du tableau de bord…')}</span>
        <div className="year-top year-top-loading" aria-hidden="true" />
        <YearArchesSkeleton />
        <div className="year-key" aria-hidden="true" />
      </div>
    </section>
  )
}
