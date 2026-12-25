import { Component } from 'react'
import { t } from '../lib/i18n.js'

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
          <h1>{t('Une erreur est survenue')}</h1>
          <p>{t('L’affichage de cette page a été interrompu. Rechargez la page pour réessayer.')}</p>
          <button
            type="button"
            className="button button-primary button-large"
            onClick={() => window.location.reload()}
          >
            {t('Recharger la page')}
          </button>
        </main>
      )
    }

    return this.props.children
  }
}
