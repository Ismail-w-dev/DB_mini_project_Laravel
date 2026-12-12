import { Link, Outlet } from 'react-router'
import logo from '../assets/enset-logo.png'
import Arches from './Arches.jsx'

export default function AuthLayout() {
  return (
    <div className="auth">
      <div className="auth-side">
        <header className="auth-header">
          <Link to="/" className="logo-link">
            <img src={logo} alt="ENSET Mohammedia, accueil" width="192" height="78" />
          </Link>
        </header>
        <main className="auth-main">
          <Outlet />
        </main>
      </div>
      <div className="auth-bar" aria-hidden="true" />
      <aside className="auth-block">
        <Arches />
        <p className="auth-block-title">La vie étudiante de l’ENSET, au même endroit.</p>
        <p className="auth-block-text">Un seul compte pour les clubs et les activités de l’école.</p>
      </aside>
    </div>
  )
}
