import { ListChecks, Plus, Users } from 'lucide-react'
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
              <span className={`badge ${poste.ouvert ? 'badge-success' : 'badge-warn'}`}>
                {poste.ouvert ? t('Mandat en cours') : poste.fin ? t('Clôturé le {date}', { date: formatDate(poste.fin) }) : t('Mandat non ouvert')}
              </span>
            </div>
            {!poste.ouvert && (
              <p className="field-hint">{t('Vos droits de gestion sont suspendus tant que l’administration ne rouvre pas le mandat.')}</p>
            )}
            <div className="row-actions poste-actions">
              {poste.ouvert && poste.president && (
                <Link to="/activites?proposer=1" className="button button-primary button-sm"><Plus size={15} aria-hidden="true" /> {t('Proposer une activité')}</Link>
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
