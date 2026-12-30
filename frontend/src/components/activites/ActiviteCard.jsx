import {
  Archive, Ban, CalendarCheck, CheckCheck, CheckCircle2, ClipboardCheck, Clock, Download, FileText, MapPin, MessageSquareWarning,
  Pencil, RotateCcw, UserMinus, UserPlus, Users, Wallet,
} from 'lucide-react'
import { formatDateTime, formatFileSize, formatMonthShort, formatMoney, formatTimeRange, formatWeekday, parseDay } from '../../lib/format.js'
import { t, tn } from '../../lib/i18n.js'
import Circuit from './Circuit.jsx'
import { etapesDe, STATUTS } from './statuts.js'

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

const DECISIONS = { ...STATUTS, transmise: 'Transmise' }

function lieuDe(activite) {
  const salle = activite.salle ? `${activite.salle}${activite.salle_demandee ? t(' (demandée)') : ''}` : null
  return [activite.lieu, salle].filter(Boolean).join(' · ') || t('Lieu à préciser')
}

export function Demande({ demande }) {
  return (
    <a href={demande.url} download className="button button-outline button-sm">
      <Download size={16} aria-hidden="true" /> {t('Demande (PDF)')} · {formatFileSize(demande.taille)}
    </a>
  )
}

function Historique({ decisions }) {
  if (!decisions?.length) return null
  return (
    <details className="act-history">
      <summary>{tn(decisions.length, 'Historique : {count} décision', 'Historique : {count} décisions')}</summary>
      <ol>
        {decisions.map((d) => (
          <li key={d.id} className={`is-${d.statut}`}>
            <p><strong>{t(DECISIONS[d.statut] ?? d.statut)}</strong> · {[d.par, formatDateTime(d.date)].filter(Boolean).join(', ')}</p>
            {d.commentaire && <p dir="auto">{d.commentaire}</p>}
          </li>
        ))}
      </ol>
    </details>
  )
}

export default function ActiviteCard({ activite: a, pending, onOuvrir, onInscrire }) {
  const refusee = a.statut === 'refusee'
  const inscrits = a.inscrits > 0 && a.actions?.includes('participants')

  return (
    <article className={`act-card is-${a.statut}`}>
      {a.date_activite ? (
        <time className="act-date" dateTime={a.date_activite.slice(0, 10)}>
          <strong>{parseDay(a.date_activite).getDate()}</strong>
          <span>{formatMonthShort(a.date_activite.slice(0, 7))}</span>
          <small>{a.date_activite.slice(0, 4)}</small>
        </time>
      ) : <span className="act-date"><small>{t('Date à préciser')}</small></span>}

      <div className="act-main">
        <header className="act-card-head">
          <div>
            <p className="act-org">{a.club}</p>
            <h2><bdi>{a.nom}</bdi></h2>
          </div>
          <span className={`act-status ${a.statut}`}>{a.refus_definitif ? t('Refusée définitivement') : t(STATUTS[a.statut] ?? a.statut)}</span>
        </header>

        <ul className="act-facts">
          <li><Clock size={15} aria-hidden="true" /> {[a.date_activite && formatWeekday(a.date_activite), formatTimeRange(a.heure_debut, a.heure_fin)].filter(Boolean).join(', ')}</li>
          <li><MapPin size={15} aria-hidden="true" /> {lieuDe(a)}</li>
          {a.budget != null && (
            <li>
              <Wallet size={15} aria-hidden="true" /> {formatMoney(a.budget)}
              {a.cout_reel != null && ` · ${t('Coût réel')} ${formatMoney(a.cout_reel)}`}
            </li>
          )}
          {inscrits && (
            <li><Users size={15} aria-hidden="true" /> {a.statut === 'validee' ? tn(a.inscrits, '{count} inscrit', '{count} inscrits') : tn(a.inscrits, '{count} participant', '{count} participants')}</li>
          )}
        </ul>

        {a.description && <p className="act-desc"><bdi>{a.description}</bdi></p>}

        <Circuit etapes={etapesDe(a)} />

        {refusee && a.commentaire && (
          <p className="act-note is-refus">
            <MessageSquareWarning size={16} aria-hidden="true" />
            <span><strong>{t('Motif du refus')}</strong> — {a.commentaire}</span>
          </p>
        )}
        {refusee && a.actions?.includes('resoumettre') && a.resoumissions_restantes != null && (
          <p className="field-hint">{tn(a.resoumissions_restantes, '{count} nouvelle soumission restante', '{count} nouvelles soumissions restantes')}</p>
        )}
        {a.compte_rendu_attendu && (
          <p className="act-note is-attendu">
            <ClipboardCheck size={16} aria-hidden="true" />
            <span>{t('Compte rendu et liste des présents à envoyer à l’administration')}</span>
          </p>
        )}
        {a.compte_rendu && (
          <p className="act-note is-envoye">
            <CheckCircle2 size={16} aria-hidden="true" />
            <span>
              {t('Compte rendu envoyé à l’administration')}
              {a.compte_rendu.submitted_at ? ` · ${formatDateTime(a.compte_rendu.submitted_at)}` : ''}
            </span>
          </p>
        )}

        <Historique decisions={a.historique} />

        <div className="act-actions">
          {a.actions?.includes('inscrire') && (
            <button
              type="button"
              className={a.inscrit ? 'button button-outline button-sm' : 'button button-primary button-sm'}
              disabled={pending}
              onClick={() => onInscrire(a)}
            >
              {a.inscrit ? <UserMinus size={16} aria-hidden="true" /> : <UserPlus size={16} aria-hidden="true" />}
              {a.inscrit ? t('Annuler mon inscription') : t('S’inscrire')}
            </button>
          )}
          {BOUTONS.filter(({ action }) => a.actions?.includes(action)).map(({ action, label, icon: Icon, primary, danger }) => {
            const attendu = action === 'compte_rendu' && a.compte_rendu_attendu
            return (
              <button
                key={action}
                type="button"
                className={`button button-sm ${primary || attendu ? 'button-primary' : danger ? 'button-danger-outline' : 'button-outline'}`}
                disabled={pending}
                onClick={() => onOuvrir(action, a)}
              >
                <Icon size={16} aria-hidden="true" /> {t(attendu ? 'Envoyer le compte rendu' : label)}
              </button>
            )
          })}
          {a.demande && <Demande demande={a.demande} />}
        </div>
      </div>
    </article>
  )
}
