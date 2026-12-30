import { Send } from 'lucide-react'
import { Link } from 'react-router'
import { formatDate } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'

export default function BureauAttendu({ postes }) {
  const attendus = (postes ?? []).filter((poste) => poste.bureau_attendu)
  if (attendus.length === 0) return null
  return (
    <div className="container bureau-attendu">
      {attendus.map((poste) => (
        <Alert
          key={poste.id}
          tone="warn"
          action={<Link to={`/clubs/${poste.id}?bureau=1`} className="button button-primary button-sm"><Send size={15} aria-hidden="true" /> {t('Envoyer le nouveau bureau')}</Link>}
        >
          {poste.echeance
            ? t('{club} : l’administration attend le trombinoscope du nouveau bureau avant le {date}.', { club: poste.nom, date: formatDate(poste.echeance) })
            : t('{club} : l’administration attend le trombinoscope du nouveau bureau.', { club: poste.nom })}
        </Alert>
      ))}
    </div>
  )
}
