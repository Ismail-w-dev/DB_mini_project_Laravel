import { ChevronLeft, ChevronRight, DoorOpen, List, CalendarDays } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import Alert from '../components/Alert.jsx'
import Modal from '../components/Modal.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatFullDay, formatMonthLong, formatTime, formatTimeRange, localToday, parseDay, toDay } from '../lib/format.js'
import { localeTag, t } from '../lib/i18n.js'
import { usePageTitle } from '../lib/usePageTitle.js'

const STATUTS = { validee: 'Validée', realisee: 'Réalisée', archivee: 'Archivée', reservation: 'Salle réservée' }
const MAX_PAR_JOUR = 3

function joursDuMois(mois) {
  const premier = parseDay(`${mois}-01`)
  const debut = new Date(premier.getFullYear(), premier.getMonth(), 1 - ((premier.getDay() + 6) % 7))
  const dernier = new Date(premier.getFullYear(), premier.getMonth() + 1, 0)
  const total = Math.ceil((Math.round((dernier - debut) / 86_400_000) + 1) / 7) * 7
  return Array.from({ length: total }, (_, i) => toDay(new Date(debut.getFullYear(), debut.getMonth(), debut.getDate() + i)))
}

function decaler(mois, pas) {
  const date = parseDay(`${mois}-01`)
  return toDay(new Date(date.getFullYear(), date.getMonth() + pas, 1)).slice(0, 7)
}

const lieuDe = (evenement) => [evenement.lieu, ...evenement.salles].filter(Boolean).join(', ')

export default function Calendrier() {
  usePageTitle(t('Calendrier'))
  const { notify } = useToast()
  const aujourdhui = localToday()
  const [mois, setMois] = useState(aujourdhui.slice(0, 7))
  const [vue, setVue] = useState(() => (window.innerWidth < 760 ? 'liste' : 'mois'))
  const [filtres, setFiltres] = useState({ organisateur: '', espace: '', statut: '' })
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [choisi, setChoisi] = useState(null)
  const [pending, setPending] = useState(false)

  const jours = joursDuMois(mois)

  const charger = useCallback(() => {
    const periode = joursDuMois(mois)
    const params = new URLSearchParams({ debut: periode[0], fin: periode.at(-1) })
    if (filtres.organisateur === 'ade') params.set('ade', '1')
    else if (filtres.organisateur) params.set('club', filtres.organisateur)
    if (filtres.espace) params.set('espace', filtres.espace)
    if (filtres.statut) params.set('statut', filtres.statut)
    return api.get(`/calendrier?${params}`)
  }, [mois, filtres])

  useEffect(() => {
    let ignore = false
    charger()
      .then((result) => {
        if (ignore) return
        setData(result)
        setError(null)
      })
      .catch((failure) => !ignore && setError(failure.message))
    return () => {
      ignore = true
    }
  }, [charger])

  const filtrer = (nom) => (event) => setFiltres((previous) => ({ ...previous, [nom]: event.target.value }))
  const evenements = data?.evenements ?? []
  const parJour = Map.groupBy ? Map.groupBy(evenements, (e) => e.date) : evenements.reduce((map, e) => map.set(e.date, [...(map.get(e.date) ?? []), e]), new Map())
  const duMois = evenements.filter((e) => e.date.startsWith(mois))
  const datesDuMois = [...new Set(duMois.map((e) => e.date))]

  const basculerInscription = async () => {
    setPending(true)
    try {
      const chemin = `/activites/${choisi.id}/inscription`
      const { message } = choisi.inscrit ? await api.delete(chemin) : await api.post(chemin)
      notify(message)
      setChoisi(null)
      setData(await charger())
    } catch (failure) {
      notify(failure.message, 'error')
    } finally {
      setPending(false)
    }
  }

  return (
    <div className="dash-page">
      <main className="account container">
        <div className="dash-top">
          <div>
            <h1>{t('Calendrier')}</h1>
            <p className="dash-scope">{t('Les activités validées et réalisées de toute l’école, avec leurs salles.')}</p>
          </div>
          <div className="segmented-tabs" role="group" aria-label={t('Affichage')}>
            {[['mois', t('Mois'), CalendarDays], ['liste', t('Liste'), List]].map(([id, label, Icon]) => (
              <button key={id} type="button" aria-pressed={vue === id} className={vue === id ? 'seg-tab is-active' : 'seg-tab'} onClick={() => setVue(id)}>
                <Icon size={15} aria-hidden="true" /> {label}
              </button>
            ))}
          </div>
        </div>

        <div className="cal-bar">
          <div className="cal-month">
            <button type="button" className="button button-outline button-sm" onClick={() => setMois(decaler(mois, -1))} aria-label={t('Mois précédent')}>
              <ChevronLeft size={18} className="flip-rtl" aria-hidden="true" />
            </button>
            <h2 aria-live="polite">{formatMonthLong(mois)}</h2>
            <button type="button" className="button button-outline button-sm" onClick={() => setMois(decaler(mois, 1))} aria-label={t('Mois suivant')}>
              <ChevronRight size={18} className="flip-rtl" aria-hidden="true" />
            </button>
            <button type="button" className="button button-quiet button-sm" onClick={() => setMois(aujourdhui.slice(0, 7))}>{t('Aujourd’hui')}</button>
          </div>
          <div className="cal-filters">
            <select className="admin-select" aria-label={t('Filtrer par organisateur')} value={filtres.organisateur} onChange={filtrer('organisateur')}>
              <option value="">{t('Tous les organisateurs')}</option>
              <option value="ade">{t('ADE')}</option>
              {data?.clubs.map((club) => <option key={club.id} value={club.id}>{club.nom}</option>)}
            </select>
            <select className="admin-select" aria-label={t('Filtrer par salle')} value={filtres.espace} onChange={filtrer('espace')}>
              <option value="">{t('Toutes les salles')}</option>
              {data?.espaces.map((espace) => <option key={espace}>{espace}</option>)}
            </select>
            <select className="admin-select" aria-label={t('Filtrer par statut')} value={filtres.statut} onChange={filtrer('statut')}>
              <option value="">{t('Tous les statuts')}</option>
              {['validee', 'realisee', 'archivee'].map((statut) => <option key={statut} value={statut}>{t(STATUTS[statut])}</option>)}
            </select>
          </div>
        </div>

        <Alert>{error}</Alert>

        {vue === 'mois' ? (
          <div className="cal-grid" role="table" aria-label={formatMonthLong(mois)}>
            <div className="cal-week cal-head" role="row">
              {jours.slice(0, 7).map((jour) => (
                <span key={jour} role="columnheader">{new Intl.DateTimeFormat(localeTag(), { weekday: 'short' }).format(parseDay(jour))}</span>
              ))}
            </div>
            {Array.from({ length: jours.length / 7 }, (_, semaine) => (
              <div key={semaine} className="cal-week" role="row">
                {jours.slice(semaine * 7, semaine * 7 + 7).map((jour) => {
                  const liste = parJour.get(jour) ?? []
                  const classes = ['cal-day', !jour.startsWith(mois) && 'is-out', jour === aujourdhui && 'is-today'].filter(Boolean).join(' ')
                  return (
                    <div key={jour} className={classes} role="cell">
                      <span className="cal-num">{Number(jour.slice(8))}</span>
                      {liste.slice(0, MAX_PAR_JOUR).map((e) => (
                        <button key={`${e.type}${e.id}`} type="button" className={`cal-event cal-${e.statut}`} onClick={() => setChoisi(e)}>
                          <span>{formatTime(e.heure_debut)}</span> {e.nom}
                        </button>
                      ))}
                      {liste.length > MAX_PAR_JOUR && (
                        <button type="button" className="cal-more" onClick={() => setVue('liste')}>{t('+{nombre} autres', { nombre: liste.length - MAX_PAR_JOUR })}</button>
                      )}
                    </div>
                  )
                })}
              </div>
            ))}
          </div>
        ) : (
          <div className="cal-list">
            {data && duMois.length === 0 && <div className="panel empty-state"><CalendarDays size={28} aria-hidden="true" /><p>{t('Aucune activité ce mois-ci avec ces filtres.')}</p></div>}
            {datesDuMois.map((date) => (
              <section key={date} className="panel">
                <h2>{formatFullDay(date)}</h2>
                <ul className="club-rows">
                  {parJour.get(date).map((e) => (
                    <li key={`${e.type}${e.id}`}>
                      <button type="button" className="cal-row" onClick={() => setChoisi(e)}>
                        <span className={`cal-dot cal-${e.statut}`} aria-hidden="true" />
                        <span><strong>{e.nom}</strong><small>{[formatTimeRange(e.heure_debut, e.heure_fin), e.organisateur, lieuDe(e)].filter(Boolean).join(' · ')}</small></span>
                      </button>
                    </li>
                  ))}
                </ul>
              </section>
            ))}
          </div>
        )}

        <ul className="legend cal-legend">
          {Object.entries(STATUTS).map(([statut, label]) => <li key={statut}><span className={`cal-dot cal-${statut}`} aria-hidden="true" />{t(label)}</li>)}
        </ul>
      </main>

      {choisi && (
        <Modal title={choisi.nom} description={[formatFullDay(choisi.date), formatTimeRange(choisi.heure_debut, choisi.heure_fin)].filter(Boolean).join(' · ')} onClose={() => setChoisi(null)}>
          <div className="modal-form cal-detail">
            <p><span className={`act-status ${choisi.statut}`}>{t(STATUTS[choisi.statut])}</span> {choisi.organisateur}</p>
            {lieuDe(choisi) && <p><DoorOpen size={16} aria-hidden="true" /> {lieuDe(choisi)}</p>}
            {choisi.description && <p><bdi>{choisi.description}</bdi></p>}
            {choisi.inscription_ouverte && (
              <button type="button" className={`button ${choisi.inscrit ? 'button-outline' : 'button-primary'}`} disabled={pending} onClick={basculerInscription}>
                {choisi.inscrit ? t('Annuler mon inscription') : t('S’inscrire')}
              </button>
            )}
          </div>
        </Modal>
      )}
    </div>
  )
}
