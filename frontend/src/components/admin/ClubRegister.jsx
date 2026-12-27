import { Link } from 'react-router'
import { t, tn } from '../../lib/i18n.js'
import Measures, { MeasureNote } from './Measures.jsx'
import Register from './Register.jsx'

export default function ClubRegister({ clubs, onCreate, onContact, onSanction, onRevoke }) {
  return (
    <section aria-labelledby="gc-clubs">
      <div className="gc-head">
        <h2 id="gc-clubs">{t('Clubs')}</h2>
        <button type="button" className="button button-primary button-sm" onClick={onCreate}>{t('Créer un club')}</button>
      </div>
      <Register
        rows={clubs}
        empty={t('Aucun club enregistré.')}
        sortName={(club) => club.nom}
        renderName={(club) => <strong>{club.nom}</strong>}
        renderFacts={(club) => tn(club.membres, '{count} membre', '{count} membres')}
        renderNote={(club) => (
          <>
            <MeasureNote status={club.status} />
            {!club.parrain && <span className="gc-flag is-warn">{t('Sans parrain')}</span>}
          </>
        )}
        renderDetails={(club) => (
          <>
            <dl>
              <div><dt>{t('Marraine / Parrain')}</dt><dd>{club.parrain ?? t('Sans parrain')}</dd></div>
              <div><dt>{t('Catégorie')}</dt><dd>{club.categorie ? t(club.categorie) : t('Non renseigné')}</dd></div>
              <div><dt>{t('Activités')}</dt><dd>{club.activites}</dd></div>
              {club.email_club && <div><dt>{t('Adresse e-mail')}</dt><dd>{club.email_club}</dd></div>}
            </dl>
            <Measures sanctions={club.sanctions} onRevoke={onRevoke} />
            <div className="reg-actions">
              <Link to={`/clubs/${club.id}`} className="button button-primary button-sm">{t('Ouvrir le club')}</Link>
              <button type="button" className="button button-outline button-sm" onClick={() => onContact(club)}>{t('Écrire')}</button>
              <button type="button" className="button button-danger-outline button-sm" onClick={() => onSanction(club)}>{t('Sanctionner')}</button>
            </div>
          </>
        )}
      />
    </section>
  )
}
