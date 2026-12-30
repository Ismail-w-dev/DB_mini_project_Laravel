import { MessageSquare, Plus } from 'lucide-react'
import { Link } from 'react-router'
import { formatDate } from '../../lib/format.js'
import { t, tn } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'
import { estPlein } from './statuts.js'

function Organisateur({ organisateur, bloque, onProposer }) {
  const limite = organisateur.limite_en_attente ?? 3
  const enAttente = organisateur.en_attente ?? 0
  const plein = estPlein(organisateur)
  return (
    <section className="panel presidence" aria-label={organisateur.nom}>
      <div>
        <p className="act-org">{t('Vous présidez')}</p>
        <h2>{organisateur.nom}</h2>
        <p className="presidence-info">
          <span className="presidence-jauge" aria-hidden="true">
            {Array.from({ length: limite }, (_, i) => <span key={i} className={i < enAttente ? 'is-pris' : ''} />)}
          </span>
          {tn(enAttente, '{count} demande en attente sur {limite} possibles', '{count} demandes en attente sur {limite} possibles', { limite })}
        </p>
        {organisateur.blocage && <p className="field-error">{organisateur.blocage}</p>}
        {plein && <p className="field-hint">{t('Attendez une décision avant de proposer une autre activité.')}</p>}
      </div>
      <button type="button" className="button button-primary" disabled={bloque || plein || Boolean(organisateur.blocage)} onClick={onProposer}>
        <Plus size={18} aria-hidden="true" /> {t('Proposer une activité')}
      </button>
    </section>
  )
}

export default function Presidence({ data, onProposer }) {
  const organisateurs = [...data.clubs, data.ade].filter(Boolean)
  return (
    <>
      {data.mandats_fermes?.map((mandat) => (
        <Alert
          key={mandat.id}
          tone="warn"
          action={<Link to="/chat" className="button button-outline button-sm"><MessageSquare size={15} aria-hidden="true" /> {t('Contacter l’administration')}</Link>}
        >
          {mandat.fin
            ? t('Vous êtes président de {club}, mais le mandat {annee} est clôturé depuis le {date}. Vous suivez vos demandes déjà envoyées, mais vous ne pouvez pas en proposer d’autres avant sa réouverture par l’administration.', { club: mandat.nom, annee: mandat.annee, date: formatDate(mandat.fin) })
            : t('Vous êtes président de {club}, mais le mandat {annee} n’est pas ouvert. Vous ne pouvez pas proposer d’activité avant son ouverture par l’administration.', { club: mandat.nom, annee: mandat.annee })}
        </Alert>
      ))}
      {organisateurs.length > 0 && data.circuit_actif === false && (
        <Alert>{t('Le circuit de validation n’est pas encore activé sur ce serveur. Prévenez l’administration : la mise à jour de la base de données doit être lancée.')}</Alert>
      )}
      {organisateurs.map((organisateur) => (
        <Organisateur key={organisateur.nom} organisateur={organisateur} bloque={data.circuit_actif === false} onProposer={onProposer} />
      ))}
    </>
  )
}
