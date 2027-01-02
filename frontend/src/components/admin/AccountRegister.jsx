import { Search } from 'lucide-react'
import Avatar from '../Avatar.jsx'
import { t } from '../../lib/i18n.js'
import Measures, { MeasureNote } from './Measures.jsx'
import Register from './Register.jsx'

export default function AccountRegister({ users, roleLabels, filters, canManage, onContact, onEdit, onNiveau, onVerify, onReset, onSanction, onRevoke }) {
  const { query, setQuery, role, setRole, status, setStatus } = filters
  return (
    <section aria-labelledby="gc-accounts">
      <div className="gc-head">
        <h2 id="gc-accounts">{t('Comptes')}</h2>
      </div>
      <div className="gc-filters gc-filters-row">
        <div className="dash-search">
          <Search size={16} aria-hidden="true" />
          <input
            type="search"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder={t('Nom, e-mail ou Apogée')}
            aria-label={t('Rechercher un utilisateur')}
          />
        </div>
        <select className="admin-select" value={role} onChange={(event) => setRole(event.target.value)} aria-label={t('Filtrer par rôle')}>
          <option value="">{t('Tous les rôles')}</option>
          {Object.entries(roleLabels).map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
        </select>
        <select className="admin-select" value={status} onChange={(event) => setStatus(event.target.value)} aria-label={t('Filtrer par statut')}>
          <option value="all">{t('Tous les statuts')}</option>
          <option value="active">{t('Actifs')}</option>
          <option value="suspended">{t('Suspendus')}</option>
          <option value="restricted">{t('Restreints')}</option>
          <option value="unverified">{t('E-mail non confirmé')}</option>
        </select>
      </div>

      <Register
        rows={users}
        empty={t('Aucun utilisateur ne correspond à ces critères.')}
        sortName={(user) => user.nom}
        renderName={(user) => <><strong>{user.nom}</strong> {user.prenom}</>}
        renderFacts={(user) => user.niveau ?? user.admin_role_label ?? t(roleLabels[user.role] ?? user.role)}
        renderNote={(user) => (
          <>
            <MeasureNote status={user.status} />
            {!user.email_verified && <span className="gc-flag is-warn">{t('Non confirmé')}</span>}
          </>
        )}
        renderDetails={(user) => (
          <>
            {user.photo && <div className="photo-row"><Avatar personne={user} className="trombi-photo" /></div>}
            <dl>
              <div><dt>{t('Adresse e-mail')}</dt><dd>{user.email}</dd></div>
              {user.apogee && <div><dt>{t('Apogée')}</dt><dd>{user.apogee}</dd></div>}
              <div><dt>{t('Téléphone')}</dt><dd>{user.tel || t('Non renseigné')}</dd></div>
              <div><dt>{t('Rôle')}</dt><dd>{user.admin_role_label ?? t(roleLabels[user.role] ?? user.role)}</dd></div>
            </dl>
            <Measures sanctions={user.sanctions} onRevoke={canManage ? onRevoke : undefined} />
            <div className="reg-actions">
              <button type="button" className="button button-primary button-sm" onClick={() => onContact(user)}>{t('Écrire')}</button>
              {user.can_edit_profile && (
                <button type="button" className="button button-outline button-sm" onClick={() => onEdit(user)}>{t('Modifier le profil')}</button>
              )}
              {canManage && !user.can_edit_profile && user.role === 'etudiant' && (
                <button type="button" className="button button-outline button-sm" onClick={() => onNiveau(user)}>{t('Changer le niveau')}</button>
              )}
              {canManage && !user.email_verified && (
                <button type="button" className="button button-outline button-sm" onClick={() => onVerify(user)}>{t('Confirmer l’e-mail')}</button>
              )}
              {canManage && !user.is_demo && (
                <button type="button" className="button button-outline button-sm" onClick={() => onReset(user)}>{t('Envoyer un lien de mot de passe')}</button>
              )}
              {canManage && user.role !== 'administration' && (
                <button type="button" className="button button-danger-outline button-sm" onClick={() => onSanction(user)}>{t('Sanctionner')}</button>
              )}
            </div>
          </>
        )}
      />
    </section>
  )
}
