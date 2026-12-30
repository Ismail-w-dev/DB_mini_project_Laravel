import EnsetLogo from './EnsetLogo.jsx'
import { t } from '../lib/i18n.js'

export default function StudentCard({ prenom, nom, role, structure, etudiant }) {
  return (
    <section className="card-enset" aria-label={t('Carte de membre')}>
      <div className="card-top">
        <EnsetLogo alt="" width="160" height="65" />
        <span>{role}</span>
      </div>
      <div className="card-body">
        <div>
          <p className="card-name">{prenom} {nom}</p>
          {structure && <p className="card-structure">{structure}</p>}
        </div>
        {etudiant && (
          <dl>
            <div><dt>{t('Apogée')}</dt><dd>{etudiant.apogee}</dd></div>
            <div><dt>{t('Niveau')}</dt><dd>{etudiant.niveau ?? t('Non renseigné')}</dd></div>
          </dl>
        )}
      </div>
    </section>
  )
}
