import { Suspense } from 'react'
import { Route, Routes } from 'react-router'
import { GuestOnly, RequireAdministration, RequireAuth, RequireVerifiedEmail } from './auth/guards.jsx'
import DatabaseNotice from './components/DatabaseNotice.jsx'
import AppLayout from './components/AppLayout.jsx'
import AuthLayout from './components/AuthLayout.jsx'
import ErrorBoundary from './components/ErrorBoundary.jsx'
import LoadingScreen from './components/LoadingScreen.jsx'
import chargerPage from './lib/chargerPage.js'
import Home from './pages/Home.jsx'
import Login from './pages/Login.jsx'

const Account = chargerPage(() => import('./pages/Account.jsx'))
const ActivateAccount = chargerPage(() => import('./pages/ActivateAccount.jsx'))
const Activites = chargerPage(() => import('./pages/Activites.jsx'))
const Admin = chargerPage(() => import('./pages/Admin.jsx'))
const Calendrier = chargerPage(() => import('./pages/Calendrier.jsx'))
const Chat = chargerPage(() => import('./pages/Chat.jsx'))
const Club = chargerPage(() => import('./pages/Club.jsx'))
const Clubs = chargerPage(() => import('./pages/Clubs.jsx'))
const ConfirmEmail = chargerPage(() => import('./pages/ConfirmEmail.jsx'))
const Dashboard = chargerPage(() => import('./pages/Dashboard.jsx'))
const ConfirmEmailChange = chargerPage(() => import('./pages/ConfirmEmailChange.jsx'))
const DocumentImprimable = chargerPage(() => import('./pages/DocumentImprimable.jsx'))
const Documents = chargerPage(() => import('./pages/Documents.jsx'))
const ForgotPassword = chargerPage(() => import('./pages/ForgotPassword.jsx'))
const Messages = chargerPage(() => import('./pages/Messages.jsx'))
const NotFound = chargerPage(() => import('./pages/NotFound.jsx'))
const Renouvellement = chargerPage(() => import('./pages/Renouvellement.jsx'))
const RequestActivation = chargerPage(() => import('./pages/RequestActivation.jsx'))
const ResetPassword = chargerPage(() => import('./pages/ResetPassword.jsx'))
const Salles = chargerPage(() => import('./pages/Salles.jsx'))
const Trombinoscopes = chargerPage(() => import('./pages/Trombinoscopes.jsx'))
const VerifyEmail = chargerPage(() => import('./pages/VerifyEmail.jsx'))

export default function App() {
  return (
    <ErrorBoundary>
      <DatabaseNotice />
      <Suspense fallback={<LoadingScreen />}>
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
                  <Route path="/renouvellement" element={<Renouvellement />} />
                </Route>
              </Route>
            </Route>
          </Route>
          <Route path="*" element={<NotFound />} />
        </Routes>
      </Suspense>
    </ErrorBoundary>
  )
}
