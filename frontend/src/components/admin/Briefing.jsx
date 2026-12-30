import { formatFileSize, formatNumber } from '../../lib/format.js'
import { t, tn } from '../../lib/i18n.js'
import PromotionArcade from './PromotionArcade.jsx'

export default function Briefing({ overview, roleLabel, permissions = [], showArches, filiere, onFiliere, onOpen }) {
  const kpis = overview?.kpis
  const stockage = overview?.stockage
  const promotions = overview?.promotions ?? []
  const listed = promotions.reduce((total, row) => total + row.total, 0)
  const active = promotions.reduce((total, row) => total + row.registered, 0)
  const measures = kpis ? kpis.users_suspended + kpis.users_restricted : 0
  const canRoster = permissions.includes('roster')
  const canClubRequests = permissions.includes('club_requests')
  const canUsers = permissions.includes('users')
  const canClubs = permissions.includes('clubs')

  let title = roleLabel || t('Administration')
  if (canRoster && listed > 0) title = t('{actifs} étudiants sur {total} ont activé leur compte', { actifs: active, total: listed })
  else if (canRoster && kpis) title = t('La liste de la scolarité est vide')

  const showPendingRequests = canClubRequests && kpis?.club_requests_pending > 0
  const showUserMeasures = canUsers && measures > 0
  const showClubMeasures = canClubs && kpis?.clubs_sanctioned > 0

  return (
    <header className={showArches ? 'gc-top' : 'gc-top is-short'}>
      <div className="container">
        {roleLabel && canRoster && <p className="gc-brief" style={{ marginBottom: '0.25rem' }}>{roleLabel}</p>}
        <h1>{title}</h1>
        {(showPendingRequests || showUserMeasures || showClubMeasures) && (
          <p className="gc-brief">
            {showPendingRequests && (
              <button type="button" onClick={() => onOpen('club_requests')}>
                {tn(kpis.club_requests_pending, '{count} demande de club en attente', '{count} demandes de clubs en attente')}
              </button>
            )}
            {showUserMeasures && (
              <button type="button" onClick={() => onOpen('users', kpis.users_suspended > 0 ? 'suspended' : 'restricted')}>
                {tn(measures, '{count} compte sous mesure', '{count} comptes sous mesure')}
              </button>
            )}
            {showClubMeasures && (
              <button type="button" onClick={() => onOpen('clubs')}>
                {tn(kpis.clubs_sanctioned, '{count} club sous mesure', '{count} clubs sous mesure')}
              </button>
            )}
          </p>
        )}
        {stockage && (
          <p className="gc-stockage">
            {t('Base de données remplie à {pourcentage} % ({utilise} sur {limite}).', {
              pourcentage: formatNumber(Math.round(stockage.pourcentage)),
              utilise: formatFileSize(stockage.octets),
              limite: formatFileSize(stockage.limite),
            })}
            {' '}
            {stockage.pourcentage >= 90
              ? t('Les envois de fichiers sont bloqués.')
              : stockage.pourcentage >= 75
                ? t('Les pièces jointes des discussions sont bloquées.')
                : stockage.pourcentage >= 60 && t('Pensez à libérer de l’espace.')}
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
