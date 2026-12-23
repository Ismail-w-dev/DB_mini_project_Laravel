import { Plus, Users } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import AppHeader from '../components/AppHeader.jsx'
import ClubForm from '../components/ClubForm.jsx'
import { api } from '../lib/api.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import '../club.css'

const INTRO = {
  marrain_parrain: 'Les clubs dont vous êtes la marraine ou le parrain.',
  etudiant: 'Les clubs dont vous êtes membre.',
}

export default function Clubs() {
  usePageTitle('Clubs')
  const { user } = useAuth()
  const navigate = useNavigate()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [creating, setCreating] = useState(false)

  const load = useCallback(() => api.get('/clubs').then(setData).catch((failure) => setError(failure.message)), [])
  useEffect(() => { load() }, [load])

  return (
    <>
      <AppHeader />
      <div className="dash-page">
        <main className="account container">
          <div className="dash-top">
            <div>
              <h1>Clubs</h1>
              <p className="dash-scope">{INTRO[user.role] ?? 'Tous les clubs de l’ENSET.'}</p>
            </div>
            {data?.can_create && (
              <button type="button" className="button button-primary" onClick={() => setCreating(true)}>
                <Plus size={18} aria-hidden="true" /> Créer un club
              </button>
            )}
          </div>

          <div className="dash-section">
            <Alert>{error}</Alert>
            {!data && !error && <p className="chart-empty">Chargement des clubs…</p>}
            {data?.data.length === 0 && (
              <div className="panel empty-state">
                <Users size={28} aria-hidden="true" />
                <p>{data.can_create ? 'Aucun club pour le moment. Créez le premier.' : 'Vous n’êtes membre d’aucun club pour le moment.'}</p>
              </div>
            )}
            <ul className="club-list">
              {data?.data.map((club) => (
                <li key={club.id}>
                  <Link to={`/clubs/${club.id}`} className="panel club-card">
                    <span className="badge badge-neutral">{club.categorie}</span>
                    <strong>{club.nom}</strong>
                    <span className="club-card-meta">
                      {club.parrain ? `Parrainé par ${club.parrain}` : 'Sans marraine / parrain'} · {club.membres} membre{club.membres > 1 ? 's' : ''}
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
    </>
  )
}
