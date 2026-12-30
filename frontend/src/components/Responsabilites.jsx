import { ListChecks, Plus, Send, Users } from 'lucide-react'
import { Link } from 'react-router'
import { formatDate } from '../lib/format.js'
import { t } from '../lib/i18n.js'

export default function Responsabilites({ postes }) {
  if (postes.length === 0) return null
  return (
    <section className="panel" aria-labelledby="responsabilites-title">
      <header className="panel-header">
        <h2 id="responsabilites-title">{t('Mes responsabilités')}</h2>
      </header>
      <ul className="postes">
        {postes.map((poste) => (
          <li key={`${poste.type}${poste.id}`} className={poste.ouvert ? 'poste' : 'poste is-ferme'}>
            <div className="poste-head">
              <div>
                <strong>{t(poste.fonction)}</strong>
                <p>{poste.nom} · {poste.annee}</p>
              </div>
              <span className={`badge ${poste.statut === 'consultant' ? 'badge-neutral' : poste.ouvert && !poste.statut ? 'badge-success' : 'badge-warn'}`}>
                {poste.statut === 'consultant' ? t('Sans droits de gestion') : poste.statut ? t('Jusqu’au nouveau bureau') : poste.ouvert ? t('Mandat en cours') : poste.fin ? t('Clôturé le {date}', { date: formatDate(poste.fin) }) : t('Mandat non ouvert')}
              </span>
            </div>
            {!poste.ouvert && (
              <p className="field-hint">{t('Vos droits de gestion sont suspendus tant que l’administration ne rouvre pas le mandat.')}</p>
            )}
            {poste.statut === 'consultant' && (
              <p className="field-hint">
                {poste.fin
                  ? t('Vous conseillez la nouvelle équipe jusqu’au {date} (fin automatique après un an). Pour quitter ce rôle plus tôt, écrivez à l’administration.', { date: formatDate(poste.fin) })
                  : t('Vous conseillez la nouvelle équipe. Ce rôle prend fin automatiquement après un an. Pour quitter ce rôle, écrivez à l’administration.')}{' '}
                <Link to="/chat">{t('Contacter l’administration')}</Link>
              </p>
            )}
            {poste.bureau_attendu && (
              <p className="field-hint">{poste.echeance
                ? t('Le nouveau mandat est ouvert. Envoyez le trombinoscope du nouveau bureau avant le {date}.', { date: formatDate(poste.echeance) })
                : t('Le nouveau mandat est ouvert. Envoyez le trombinoscope du nouveau bureau.')}</p>
            )}
            <div className="row-actions poste-actions">
              {poste.bureau_attendu && (
                <Link to={`/clubs/${poste.id}?bureau=1`} className="button button-primary button-sm"><Send size={15} aria-hidden="true" /> {t('Envoyer le nouveau bureau')}</Link>
              )}
              {poste.ouvert && poste.president && (
                <Link to="/activites?proposer=1" className={`button ${poste.bureau_attendu ? 'button-outline' : 'button-primary'} button-sm`}><Plus size={15} aria-hidden="true" /> {t('Proposer une activité')}</Link>
              )}
              <Link to="/activites" className="button button-outline button-sm"><ListChecks size={15} aria-hidden="true" /> {t('Suivre les activités')}</Link>
              {poste.type === 'club' && (
                <Link to={`/clubs/${poste.id}`} className="button button-outline button-sm"><Users size={15} aria-hidden="true" /> {t('Ouvrir le club')}</Link>
              )}
            </div>
          </li>
        ))}
      </ul>
    </section>
  )
}
