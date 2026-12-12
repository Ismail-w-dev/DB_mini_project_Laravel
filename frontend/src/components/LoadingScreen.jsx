import logo from '../assets/enset-logo.png'

export default function LoadingScreen() {
  return (
    <div className="loading-screen" role="status">
      <img src={logo} alt="ENSET Mohammedia" width="192" height="78" />
      <span className="loading-bar" aria-hidden="true" />
      <span className="sr-only">Chargement…</span>
    </div>
  )
}
