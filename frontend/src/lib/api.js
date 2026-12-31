import { recordDatabaseStatus } from './databaseStatus.js'
import { getLocale, t, tn } from './i18n.js'

export class ApiError extends Error {
  constructor(message, status, errors = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
}

let unauthorizedHandler = null

export function setUnauthorizedHandler(handler) {
  unauthorizedHandler = handler
}

const AUTH_ENDPOINTS = new Set(['/user', '/login', '/logout'])
const RETRYABLE_POST_ENDPOINTS = new Set(['/login'])
const TRANSIENT_STATUSES = new Set([502, 503, 504])
const REQUEST_TIMEOUT_MS = 25000
const RETRY_DELAY_MS = 600

function readXsrfToken() {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return match ? decodeURIComponent(match[1]) : null
}

const delay = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms))

async function sendOnce(path, options) {
  const signal = typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function'
    ? AbortSignal.timeout(REQUEST_TIMEOUT_MS)
    : undefined

  try {
    return await fetch(path, { credentials: 'same-origin', signal, ...options })
  } catch (error) {
    if (error?.name === 'TimeoutError' || error?.name === 'AbortError') {
      throw new ApiError(t('Le serveur met trop de temps à répondre. Vérifiez votre connexion, puis réessayez.'), 0)
    }
    throw new ApiError(t('Connexion au serveur impossible. Vérifiez votre connexion, puis réessayez.'), 0)
  }
}

async function send(path, options, { retry = false } = {}) {
  const maxAttempts = retry ? 2 : 1
  let lastError = null

  for (let attempt = 0; attempt < maxAttempts; attempt++) {
    if (attempt > 0) await delay(RETRY_DELAY_MS)

    try {
      const response = await sendOnce(path, options)
      recordDatabaseStatus(response)
      if (response.headers.get('X-Database-Mode') === 'standby' || response.headers.get('X-Database-Mode') === 'unavailable') {
        return response
      }
      if (retry && attempt + 1 < maxAttempts && TRANSIENT_STATUSES.has(response.status)) {
        continue
      }
      return response
    } catch (error) {
      lastError = error
      if (!retry || attempt + 1 >= maxAttempts) {
        throw error
      }
    }
  }

  throw lastError
}

let csrfInFlight = null

async function refreshCsrfCookie() {
  if (!csrfInFlight) {
    csrfInFlight = send('/sanctum/csrf-cookie', { headers: { Accept: 'application/json' } }, { retry: true })
      .then((response) => {
        if (!response.ok) {
          throw new ApiError(t('Le serveur a rencontré un problème. Réessayez dans un instant.'), response.status)
        }
        return response
      })
      .finally(() => {
        csrfInFlight = null
      })
  }
  return csrfInFlight
}

/** Pre-fetches the CSRF cookie (and warms the container) if not already present. Errors are ignored. */
export function warmSession() {
  if (typeof document === 'undefined' || readXsrfToken()) return
  refreshCsrfCookie().catch(() => {})
}

/** "45 secondes", "12 minutes" or "3 heures", from Laravel's Retry-After header. */
function waitTime(response) {
  const seconds = Number(response.headers.get('Retry-After')) || 60
  if (seconds < 60) return tn(seconds, '{count} seconde', '{count} secondes')
  if (seconds < 3600) return tn(Math.ceil(seconds / 60), '{count} minute', '{count} minutes')
  return tn(Math.ceil(seconds / 3600), '{count} heure', '{count} heures')
}

async function request(method, path, body) {
  const canRetry = method === 'GET' || (method === 'POST' && RETRYABLE_POST_ENDPOINTS.has(path))
  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData

  const attempt = () => {
    const headers = { Accept: 'application/json', 'X-Locale': getLocale() }
    if (body && !isFormData) headers['Content-Type'] = 'application/json'
    const token = readXsrfToken()
    if (method !== 'GET' && token) headers['X-XSRF-TOKEN'] = token
    return send(
      `/api${path}`,
      { method, headers, body: isFormData ? body : (body && JSON.stringify(body)) },
      { retry: canRetry },
    )
  }

  if (method !== 'GET' && !readXsrfToken()) await refreshCsrfCookie()
  let response = await attempt()

  // 419: the CSRF token expired. Get a new one and try once more.
  if (response.status === 419) {
    await refreshCsrfCookie()
    response = await attempt()
  }

  const data = response.status === 204 ? null : await response.json().catch(() => null)
  if (response.ok) return data

  // Laravel returns { errors: { field: [messages] } }. Keep the first message of each field.
  const errors = Object.fromEntries(
    Object.entries(data?.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
  )
  let message = t('Le serveur a rencontré un problème. Réessayez dans un instant.')
  if (response.status === 401) {
    message = t('Votre session a expiré. Reconnectez-vous.')
    if (!AUTH_ENDPOINTS.has(path)) unauthorizedHandler?.()
  } else if (response.status === 403) {
    message = Object.values(errors)[0] ?? (data?.message || t('Action non autorisée.'))
    if (data?.code === 'account_suspended' && !AUTH_ENDPOINTS.has(path)) {
      unauthorizedHandler?.()
    }
  } else if (response.status === 409) {
    message = data?.message ?? t('Les données ont changé. Actualisez la page.')
  } else if (response.status === 413) {
    message = t('Les fichiers dépassent la taille maximale autorisée.')
  } else if (response.status === 429) {
    message = Object.values(errors)[0] ?? t('Trop de demandes. Réessayez dans {duree}.', { duree: waitTime(response) })
  } else if (response.status === 422) {
    message = Object.values(errors)[0] ?? t('Certaines informations sont incorrectes.')
  } else if (data?.code === 'database_read_only') {
    message = t('Lecture seule. Réessayez à la reprise du service.')
  } else if (data?.code === 'database_unavailable') {
    message = t('Données temporairement indisponibles. Réessayez dans un instant.')
  } else if (TRANSIENT_STATUSES.has(response.status)) {
    message = t('Le serveur est temporairement surchargé. Réessayez dans un instant.')
  }
  throw new ApiError(message, response.status, errors)
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body) => request('POST', path, body),
  put: (path, body) => request('PUT', path, body),
  delete: (path, body) => request('DELETE', path, body),
}
