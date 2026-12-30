import { ArchiveRestore, HandHelping, MessageSquare, Send, UserCheck, UserMinus } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { formatDate } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'

function consigne({ responsable, echeance }, mandatOuvert, attendu, enAttente) {
  const role = t(responsable.libelle)
  if (enAttente) return t('Votre rôle : {role}. L’administration examine le nouveau bureau que vous avez envoyé. Vous gardez vos droits en attendant sa décision.', { role })
  if (attendu && echeance) return t('Votre rôle : {role}. Envoyez le trombinoscope du nouveau bureau avant le {date}. Vous gardez les droits du président jusqu’à sa validation.', { role, date: formatDate(echeance) })
  if (mandatOuvert) return t('Votre rôle : {role}. Envoyez le trombinoscope du nouveau bureau. Vous gardez les droits du président jusqu’à sa validation.', { role })
  return t('Votre rôle : {role}. Le mandat est clôturé, mais vous gardez les droits du président jusqu’à la validation du nouveau bureau.', { role })
}

export function SuccessionBanniere({ data, mandatOuvert, attendu, enAttente, onEnvoyer, onRetirer, onRestaurer, onCandidater, onRetirerCandidature }) {
  const { responsable, abilities } = data

  if (data.archive_le) {
    return (
      <div className="dash-section">
        <Alert
          tone="warn"
          action={abilities.manage_bureau && <button type="button" className="button button-outline button-sm" onClick={onRestaurer}><ArchiveRestore size={15} aria-hidden="true" /> {t('Restaurer')}</button>}
        >
          {t('Ce club est archivé depuis le {date} car il est resté vide plus de 3 mois. Les étudiants ne le voient plus.', { date: formatDate(data.archive_le) })}
        </Alert>
      </div>
    )
  }

  return (
    <>
      {responsable?.moi && (
        <div className="dash-section">
          <Alert
            tone={attendu && !enAttente ? 'warn' : 'info'}
            action={attendu && !enAttente && <button type="button" className="button button-primary button-sm" onClick={onEnvoyer}><Send size={15} aria-hidden="true" /> {t('Envoyer le nouveau bureau')}</button>}
          >
            {consigne(data, mandatOuvert, attendu, enAttente)}
          </Alert>
        </div>
      )}
      {responsable && !responsable.moi && (
        <div className="dash-section">
          <Alert
            tone="info"
            action={abilities.manage_bureau && <button type="button" className="button button-outline button-sm" onClick={onRetirer}><UserMinus size={15} aria-hidden="true" /> {t('Retirer le rôle')}</button>}
          >
            {t('{nom} ({role}) garde les droits du président jusqu’à la validation du nouveau bureau. Ce rôle n’est pas affiché aux autres étudiants.', { nom: responsable.nom, role: t(responsable.libelle) })}
          </Alert>
        </div>
      )}
      {data.cherche_equipe && !data.peut_se_proposer && (
        <div className="dash-section">
          <Alert tone="warn">{t('Ce club n’a plus de président ni de vice-président. Un appel a été envoyé aux étudiants.')}</Alert>
        </div>
      )}
      {data.peut_se_proposer && <Candidature envoyee={data.candidature} onCandidater={onCandidater} onRetirer={onRetirerCandidature} />}
    </>
  )
}

function Candidature({ envoyee, onCandidater, onRetirer }) {
  const [message, setMessage] = useState('')
  const [pending, setPending] = useState(false)
  const lancer = async (action) => {
    setPending(true)
    await action()
    setPending(false)
  }

  return (
    <section className="panel dash-section candidature" aria-labelledby="candidature-titre">
      <header className="panel-header">
        <h2 id="candidature-titre">{t('Ce club cherche une nouvelle équipe')}</h2>
        <p>{t('Son président et son vice-président sont partis. Proposez-vous pour réunir le nouveau bureau.')}</p>
      </header>
      {envoyee ? (
        <div className="candidature-envoyee">
          <p><UserCheck size={18} aria-hidden="true" /> {t('Votre candidature est envoyée. L’administration vous préviendra si elle vous choisit.')}</p>
          <button type="button" className="button button-outline button-sm" disabled={pending} onClick={() => lancer(onRetirer)}>{t('Retirer ma candidature')}</button>
        </div>
      ) : (
        <form className="modal-form" onSubmit={(event) => { event.preventDefault(); lancer(() => onCandidater(message.trim() || null)) }}>
          <div className="field">
            <label htmlFor="candidature">{t('Pourquoi ce club ?')} <span className="optional">{t('(facultatif)')}</span></label>
            <textarea id="candidature" rows="3" maxLength={500} value={message} onChange={(event) => setMessage(event.target.value)} />
          </div>
          <button type="submit" className="button button-primary" disabled={pending}><HandHelping size={17} aria-hidden="true" /> {t('Je me propose')}</button>
        </form>
      )}
    </section>
  )
}

export function Volontaires({ volontaires, peutDesigner, onDesigner }) {
  return (
    <section className="panel dash-section" aria-label={t('Étudiants volontaires')}>
      <header className="panel-header">
        <h2>{t('Étudiants volontaires')} <span className="panel-count">{volontaires.length}</span></h2>
        <p>{t('Choisissez la personne qui réunira le nouveau bureau.')}</p>
      </header>
      <ul className="club-rows">
        {volontaires.map((volontaire) => (
          <li key={volontaire.id}>
            <span>
              <strong>{volontaire.prenom} {volontaire.nom}</strong>
              <small>{volontaire.niveau ? t(volontaire.niveau) : t('niveau non renseigné')}{volontaire.message ? ` · ${volontaire.message}` : ''}</small>
            </span>
            {peutDesigner && <button type="button" className="button button-primary button-sm" onClick={() => onDesigner(volontaire)}>{t('Confier le club')}</button>}
          </li>
        ))}
      </ul>
    </section>
  )
}

export function Consultants({ consultants, peutRetirer, onRetirer }) {
  if (consultants.length === 0) return null
  return (
    <div className="club-consultants">
      <h3>{t('Consultants')}</h3>
      <ul className="club-rows">
        {consultants.map((consultant) => (
          <li key={consultant.id}>
            <span><strong>{consultant.prenom} {consultant.nom}</strong><small>{t('Consultant')}{consultant.niveau ? ` · ${consultant.niveau}` : ''}</small></span>
            {peutRetirer && (
              <button type="button" className="button button-quiet button-sm" onClick={() => onRetirer(consultant)} aria-label={t('Retirer le rôle de consultant à {nom}', { nom: `${consultant.prenom} ${consultant.nom}` })}><UserMinus size={15} aria-hidden="true" /></button>
            )}
            {consultant.moi && !peutRetirer && (
              <Link to="/chat" className="button button-quiet button-sm"><MessageSquare size={15} aria-hidden="true" /> {t('Demander à quitter ce rôle')}</Link>
            )}
          </li>
        ))}
      </ul>
    </div>
  )
}
