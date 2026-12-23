import { Route, Routes } from 'react-router'
import { GuestOnly, RequireAdministration, RequireAuth, RequireVerifiedEmail } from './auth/guards.jsx'
<<<<<<< HEAD
import AppLayout from './components/AppLayout.jsx'
=======
>>>>>>> 4d04360 (club workflow)
import AuthLayout from './components/AuthLayout.jsx'
import ErrorBoundary from './components/ErrorBoundary.jsx'
import Account from './pages/Account.jsx'
import Activites from './pages/Activites.jsx'
import Admin from './pages/Admin.jsx'
<<<<<<< HEAD
=======
import Club from './pages/Club.jsx'
import Clubs from './pages/Clubs.jsx'
>>>>>>> 4d04360 (club workflow)
import ConfirmEmail from './pages/ConfirmEmail.jsx'
import Dashboard from './pages/Dashboard.jsx'
import ConfirmEmailChange from './pages/ConfirmEmailChange.jsx'
import ForgotPassword from './pages/ForgotPassword.jsx'
import Home from './pages/Home.jsx'
import Login from './pages/Login.jsx'
import Messages from './pages/Messages.jsx'
import NotFound from './pages/NotFound.jsx'
import Register from './pages/Register.jsx'
import ResetPassword from './pages/ResetPassword.jsx'
import VerifyEmail from './pages/VerifyEmail.jsx'

export default function App() {
  return (
    <ErrorBoundary>
      <Routes>
        <Route path="/" element={<Home />} />
        <Route element={<GuestOnly />}>
          <Route element={<AuthLayout />}>
            <Route path="/connexion" element={<Login />} />
            <Route path="/inscription" element={<Register />} />
          </Route>
        </Route>
        <Route element={<AuthLayout />}>
          <Route path="/mot-de-passe-oublie" element={<ForgotPassword />} />
          <Route path="/reinitialiser-mot-de-passe" element={<ResetPassword />} />
          <Route path="/verifier-email/:id/:hash" element={<VerifyEmail />} />
        </Route>
        <Route element={<RequireAuth />}>
          <Route element={<AuthLayout />}>
            <Route path="/confirmer-email" element={<ConfirmEmail />} />
            <Route path="/changer-email/:token" element={<ConfirmEmailChange />} />
          </Route>
          <Route element={<RequireVerifiedEmail />}>
<<<<<<< HEAD
            <Route element={<AppLayout />}>
              <Route path="/tableau-de-bord" element={<Dashboard />} />
              <Route path="/activites" element={<Activites />} />
              <Route path="/messagerie" element={<Messages />} />
              <Route path="/mon-espace" element={<Account />} />
              <Route element={<RequireAdministration />}>
                <Route path="/administration" element={<Admin />} />
              </Route>
=======
            <Route path="/tableau-de-bord" element={<Dashboard />} />
            <Route path="/activites" element={<Activites />} />
            <Route path="/clubs" element={<Clubs />} />
            <Route path="/clubs/:id" element={<Club />} />
            <Route path="/messagerie" element={<Messages />} />
            <Route path="/mon-espace" element={<Account />} />
            <Route element={<RequireAdministration />}>
              <Route path="/administration" element={<Admin />} />
>>>>>>> 4d04360 (club workflow)
            </Route>
          </Route>
        </Route>
        <Route path="*" element={<NotFound />} />
      </Routes>
    </ErrorBoundary>
  )
}
