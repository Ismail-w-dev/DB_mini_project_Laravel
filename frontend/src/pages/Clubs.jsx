import { Plus, RefreshCw, Users } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import ClubForm from '../components/ClubForm.jsx'
import ClubRequestsPanel from '../components/admin/ClubRequestsPanel.jsx'
import ClubCreationDialog from '../components/clubs/ClubCreationDialog.jsx'
import MyClubRequests from '../components/clubs/MyClubRequests.jsx'
import SponsorClubRequests from '../components/clubs/SponsorClubRequests.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t, tn } from '../lib/i18n.js'

const INTRO = {
  marrain_parrain: 'Les clubs dont vous êtes la marraine ou le parrain.',
  etudiant: 'Découvrez tous les clubs de l’école. Vous pouvez être membre de plusieurs clubs.',
}

export default function Clubs() {
  usePageTitle(t('Clubs'))
  const { user } = useAuth()
  const { notify } = useToast()
  const navigate = useNavigate()
  const [data, setData] = useState(null)
  const [myRequests, setMyRequests] = useState(null)
  const [sponsorRequests, setSponsorRequests] = useState(null)
  const [error, setError] = useState(null)
  const [creating, setCreating] = useState(false)
  const [requesting, setRequesting] = useState(false)

  const load = useCallback(() => {
    const tasks = [api.get('/clubs').then(setData)]
    if (user.role === 'etudiant') {
      tasks.push(api.get('/club-requests/mine').then(setMyRequests).catch(() => {}))
    }
    if (user.role === 'marrain_parrain') {
      tasks.push(api.get('/club-requests/sponsor').then((res) => setSponsorRequests(res.data ?? [])).catch(() => {}))
    }
    return Promise.all(tasks).catch((failure) => setError(failure.message))
  }, [user.role])
  useEffect(() => { load() }, [load])

  return (
    <>
      <div className="dash-page">
        <main className="account container">
          <div className="dash-top">
            <div>
              <h1>{t('Clubs')}</h1>
              <p className="dash-scope">{t(INTRO[user.role] ?? 'Tous les clubs de l’ENSET.')}</p>
            </div>
            <div className="row-actions">
              {user.role === 'etudiant' && myRequests?.can_submit && (
                <button type="button" className="button button-primary" onClick={() => setRequesting(true)}>
                  <Plus size={18} aria-hidden="true" />{' '}{t('Demander la création d’un club')}
                </button>
              )}
              {data?.can_create && (
                <Link to="/renouvellement" className="button button-outline">
                  <RefreshCw size={17} aria-hidden="true" />{' '}{t('Renouveler les bureaux')}
                </Link>
              )}
              {data?.can_create && (
                <button type="button" className="button button-primary" onClick={() => setCreating(true)}>
                  <Plus size={18} aria-hidden="true" />{' '}{t('Créer un club')}
                </button>
              )}
            </div>
          </div>

          {user.role === 'etudiant' && <MyClubRequests requests={myRequests?.data} />}
          {user.role === 'marrain_parrain' && <SponsorClubRequests requests={sponsorRequests} onChanged={load} />}
          {user.role === 'responsable_vie_estudiantine' && (
            <div className="panel dash-section">
              <ClubRequestsPanel
                apiPrefix="/club-requests"
                listEndpoint="/club-requests/review"
                onChanged={load}
              />
            </div>
          )}

          <div className="dash-section">
            <Alert>{error}</Alert>
            {!data && !error && <p className="chart-empty">{t('Chargement des clubs…')}</p>}
            {data?.data.length === 0 && (
              <div className="panel empty-state">
                <Users size={28} aria-hidden="true" />
                <p>
                  {data.can_create
                    ? t('Aucun club pour le moment. Créez le premier.')
                    : user.role === 'marrain_parrain'
                      ? t('Aucun club ne vous est affecté pour le moment.')
                      : t('Aucun club pour le moment.')}
                </p>
              </div>
            )}
            <ul className="club-list">
              {data?.data.map((club) => (
                <li key={club.id}>
                  <Link to={`/clubs/${club.id}`} className="panel club-card">
                    <span className="club-card-top">
                      <span className="badge badge-neutral">{t(club.categorie)}</span>
                      {user.role === 'etudiant' && club.est_membre && <span className="badge badge-success">{t('Vous êtes membre')}</span>}
                      {club.pending_bureau_requests > 0 && user.role !== 'etudiant' && (
                        <span className="badge badge-warn">{t('Bureau à valider')}</span>
                      )}
                      {club.cherche_equipe && <span className="badge badge-info">{t('Cherche une équipe')}</span>}
                      {club.archive && <span className="badge badge-neutral">{t('Archivé')}</span>}
                    </span>
                    <strong>{club.nom}</strong>
                    <span className="club-card-meta">
                      {club.parrain ? t('Parrainé par {parrain}', { parrain: club.parrain }) : t('Sans marraine / parrain')} · {tn(club.membres, '{count} membre', '{count} membres')}
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          </div>
        </main>
      </div>

      {creating && (
        <ClubForm
          sponsors={data.sponsors}
          onClose={() => setCreating(false)}
          onSaved={({ id }) => navigate(`/clubs/${id}`)}
        />
      )}

      {requesting && (
        <ClubCreationDialog
          sponsors={myRequests?.sponsors ?? []}
          onClose={() => setRequesting(false)}
          onCreated={async (res) => {
            setRequesting(false)
            notify(res.message, 'success')
            await load()
          }}
        />
      )}
    </>
  )
}
