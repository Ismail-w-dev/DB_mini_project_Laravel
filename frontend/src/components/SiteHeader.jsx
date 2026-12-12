import { Link } from 'react-router'
import mark from '../assets/enset-mark.png'

export default function SiteHeader({ children }) {
  return (
    <header className="site-header">
      <div className="container">
        <Link to="/" className="logo-link">
          <img src={mark} alt="ENSET Mohammedia, accueil" width="172" height="40" />
        </Link>
        <nav aria-label="Compte">{children}</nav>
      </div>
    </header>
  )
}
