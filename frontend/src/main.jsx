import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router'
import '@fontsource-variable/archivo/wdth.css'
import '@fontsource-variable/cairo/wght.css'
import './index.css'
import './modules.css'
import './admin.css'
import './club.css'
import './activites.css'
import './dashboard.css'
import App from './App.jsx'
import AuthProvider from './auth/AuthProvider.jsx'
import LocaleBoundary from './components/LocaleBoundary.jsx'
import ToastProvider from './components/ToastProvider.jsx'
import { initLocale } from './lib/i18n.js'
import { initTheme } from './lib/theme.js'

initTheme()

initLocale().then(() => createRoot(document.getElementById('root')).render(
  <StrictMode>
    <BrowserRouter>
      <ToastProvider>
        <AuthProvider>
          <LocaleBoundary>
            <App />
          </LocaleBoundary>
        </AuthProvider>
      </ToastProvider>
    </BrowserRouter>
  </StrictMode>,
))
