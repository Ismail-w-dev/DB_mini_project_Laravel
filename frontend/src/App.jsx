import { Route, Routes } from 'react-router'
import { GuestOnly, RequireAdministration, RequireAuth, RequireVerifiedEmail } from './auth/guards.jsx'
import AppLayout from './components/AppLayout.jsx'
import AuthLayout from './components/AuthLayout.jsx'
import ErrorBoundary from './components/ErrorBoundary.jsx'
import Account from './pages/Account.jsx'
import ActivateAccount from './pages/ActivateAccount.jsx'
import Activites from './pages/Activites.jsx'
import Admin from './pages/Admin.jsx'
import Calendrier from './pages/Calendrier.jsx'
import Chat from './pages/Chat.jsx'
import Club from './pages/Club.jsx'
import Clubs from './pages/Clubs.jsx'
import ConfirmEmail from './pages/ConfirmEmail.jsx'
import Dashboard from './pages/Dashboard.jsx'
import ConfirmEmailChange from './pages/ConfirmEmailChange.jsx'
import DocumentImprimable from './pages/DocumentImprimable.jsx'
import Documents from './pages/Documents.jsx'
import ForgotPassword from './pages/ForgotPassword.jsx'
import Home from './pages/Home.jsx'
import Login from './pages/Login.jsx'
import Messages from './pages/Messages.jsx'
import NotFound from './pages/NotFound.jsx'
import RequestActivation from './pages/RequestActivation.jsx'
import ResetPassword from './pages/ResetPassword.jsx'
import Salles from './pages/Salles.jsx'
import Trombinoscopes from './pages/Trombinoscopes.jsx'
import VerifyEmail from './pages/VerifyEmail.jsx'

export default function App() {
  return (
    <ErrorBoundary>
      <Routes>
        <Route path="/" element={<Home />} />
        <Route element={<GuestOnly />}>
          <Route element={<AuthLayout />}>
            <Route path="/connexion" element={<Login />} />
            <Route path="/inscription" element={<RequestActivation />} />
          </Route>
        </Route>
        <Route element={<AuthLayout />}>
          <Route path="/mot-de-passe-oublie" element={<ForgotPassword />} />
          <Route path="/reinitialiser-mot-de-passe" element={<ResetPassword />} />
          <Route path="/activer-compte/:id/:hash" element={<ActivateAccount />} />
          <Route path="/verifier-email/:id/:hash" element={<VerifyEmail />} />
        </Route>
        <Route element={<RequireAuth />}>
          <Route element={<AuthLayout />}>
            <Route path="/confirmer-email" element={<ConfirmEmail />} />
            <Route path="/changer-email/:token" element={<ConfirmEmailChange />} />
          </Route>
          <Route element={<RequireVerifiedEmail />}>
            <Route path="/documents/activites/:id/:type" element={<DocumentImprimable />} />
            <Route path="/documents/clubs/:clubId" element={<DocumentImprimable />} />
            <Route element={<AppLayout />}>
              <Route path="/tableau-de-bord" element={<Dashboard />} />
              <Route path="/activites" element={<Activites />} />
              <Route path="/calendrier" element={<Calendrier />} />
              <Route path="/salles" element={<Salles />} />
              <Route path="/trombinoscopes" element={<Trombinoscopes />} />
              <Route path="/documents" element={<Documents />} />
              <Route path="/clubs" element={<Clubs />} />
              <Route path="/clubs/:id" element={<Club />} />
              <Route path="/messagerie" element={<Messages />} />
              <Route path="/chat" element={<Chat />} />
              <Route path="/mon-espace" element={<Account />} />
              <Route element={<RequireAdministration />}>
                <Route path="/administration" element={<Admin />} />
              </Route>
            </Route>
          </Route>
        </Route>
        <Route path="*" element={<NotFound />} />
      </Routes>
    </ErrorBoundary>
  )
}
