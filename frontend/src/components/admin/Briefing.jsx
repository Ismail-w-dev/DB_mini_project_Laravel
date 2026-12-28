import { t, tn } from '../../lib/i18n.js'
import PromotionArcade from './PromotionArcade.jsx'

export default function Briefing({ overview, showArches, filiere, onFiliere, onOpen }) {
  const kpis = overview?.kpis
  const promotions = overview?.promotions ?? []
  const listed = promotions.reduce((total, row) => total + row.total, 0)
  const active = promotions.reduce((total, row) => total + row.registered, 0)
  const measures = kpis ? kpis.users_suspended + kpis.users_restricted : 0

  let title = t('Administration')
  if (listed > 0) title = t('{actifs} étudiants sur {total} ont activé leur compte', { actifs: active, total: listed })
  else if (kpis) title = t('La liste de la scolarité est vide')

  return (
    <header className={showArches ? 'gc-top' : 'gc-top is-short'}>
      <div className="container">
        <h1>{title}</h1>
        {(measures > 0 || kpis?.clubs_sanctioned > 0 || kpis?.club_requests_pending > 0) && (
          <p className="gc-brief">
            {kpis?.club_requests_pending > 0 && (
              <button type="button" onClick={() => onOpen('club_requests')}>
                {tn(kpis.club_requests_pending, '{count} demande de club en attente', '{count} demandes de clubs en attente')}
              </button>
            )}
            {measures > 0 && (
              <button type="button" onClick={() => onOpen('users', kpis.users_suspended > 0 ? 'suspended' : 'restricted')}>
                {tn(measures, '{count} compte sous mesure', '{count} comptes sous mesure')}
              </button>
            )}
            {kpis.clubs_sanctioned > 0 && (
              <button type="button" onClick={() => onOpen('clubs')}>
                {tn(kpis.clubs_sanctioned, '{count} club sous mesure', '{count} clubs sous mesure')}
              </button>
            )}
          </p>
        )}
        {showArches && listed > 0 && (
          <>
            <PromotionArcade promotions={promotions} selected={filiere} onSelect={onFiliere} />
            <p className="gc-legend">
              {t('Une arche par filière, une ligne par année, la 1re à l’extérieur. La ligne se remplit quand les étudiants activent leur compte.')}
            </p>
          </>
        )}
      </div>
    </header>
  )
}
