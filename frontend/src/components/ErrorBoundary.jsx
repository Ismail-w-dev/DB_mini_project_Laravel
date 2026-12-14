import { Component } from 'react'

export default class ErrorBoundary extends Component {
  constructor(props) {
    super(props)
    this.state = { hasError: false }
  }

  static getDerivedStateFromError() {
    return { hasError: true }
  }

  render() {
    if (this.state.hasError) {
      return (
        <main className="not-found container" role="alert">
          <h1>Une erreur est survenue</h1>
          <p>L’affichage de cette page a été interrompu. Rechargez la page pour réessayer.</p>
          <button
            type="button"
            className="button button-primary button-large"
            onClick={() => window.location.reload()}
          >
            Recharger la page
          </button>
        </main>
      )
    }

    return this.props.children
  }
}
