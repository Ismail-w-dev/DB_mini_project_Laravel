import { Navigate, Outlet, useLocation } from 'react-router'
import LoadingScreen from '../components/LoadingScreen.jsx'
import { useAuth } from './useAuth.js'

export function RequireAuth() {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) return <LoadingScreen />
  if (!user) return <Navigate to="/connexion" replace state={{ from: `${location.pathname}${location.search}` }} />
  return <Outlet />
}

/** Use inside RequireAuth. */
export function RequireVerifiedEmail() {
  const { user } = useAuth()
  return user.email_verified ? <Outlet /> : <Navigate to="/confirmer-email" replace />
}

/** Use inside RequireVerifiedEmail. */
export function RequireAdministration() {
  const { user } = useAuth()
  return user?.is_administration ? <Outlet /> : <Navigate to="/tableau-de-bord" replace />
}

export function GuestOnly() {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) return <LoadingScreen />
  if (user) return <Navigate to={location.state?.from ?? '/tableau-de-bord'} replace />
  return <Outlet />
}
