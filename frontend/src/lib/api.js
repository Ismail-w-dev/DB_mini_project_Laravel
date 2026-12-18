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

const AUTH_ENDPOINTS = new Set(['/user', '/login', '/register', '/logout'])

function readXsrfToken() {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return match ? decodeURIComponent(match[1]) : null
}

async function send(path, options) {
  const signal = typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function'
    ? AbortSignal.timeout(15000)
    : undefined

  try {
    return await fetch(path, { credentials: 'same-origin', signal, ...options })
  } catch (error) {
    if (error?.name === 'TimeoutError' || error?.name === 'AbortError') {
      throw new ApiError('Le serveur met trop de temps à répondre. Vérifiez votre connexion, puis réessayez.', 0)
    }
    throw new ApiError('Connexion au serveur impossible. Vérifiez votre connexion, puis réessayez.', 0)
  }
}

const refreshCsrfCookie = () => send('/sanctum/csrf-cookie', { headers: { Accept: 'application/json' } })

/** "45 secondes", "12 minutes" or "3 heures", from Laravel's Retry-After header. */
function waitTime(response) {
  const seconds = Number(response.headers.get('Retry-After')) || 60
  const [count, unit] = seconds < 60
    ? [seconds, 'seconde']
    : seconds < 3600
      ? [Math.ceil(seconds / 60), 'minute']
      : [Math.ceil(seconds / 3600), 'heure']
  return `${count} ${unit}${count > 1 ? 's' : ''}`
}

async function request(method, path, body) {
  const attempt = () => {
    const headers = { Accept: 'application/json' }
    if (body) headers['Content-Type'] = 'application/json'
    const token = readXsrfToken()
    if (method !== 'GET' && token) headers['X-XSRF-TOKEN'] = token
    return send(`/api${path}`, { method, headers, body: body && JSON.stringify(body) })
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
  let message = 'Le serveur a rencontré un problème. Réessayez dans un instant.'
  if (response.status === 401) {
    message = 'Votre session a expiré. Reconnectez-vous.'
    if (!AUTH_ENDPOINTS.has(path)) unauthorizedHandler?.()
  } else if (response.status === 403) {
    message = Object.values(errors)[0] ?? data?.message ?? 'Action non autorisée.'
    if (data?.code === 'account_suspended' && !AUTH_ENDPOINTS.has(path)) {
      unauthorizedHandler?.()
    }
  } else if (response.status === 409) {
    message = data?.message ?? 'Les données ont changé. Actualisez la page.'
  } else if (response.status === 429) {
    message = Object.values(errors)[0] ?? `Trop de demandes. Réessayez dans ${waitTime(response)}.`
  } else if (response.status === 422) {
    message = Object.values(errors)[0] ?? 'Certaines informations sont incorrectes.'
  }
  throw new ApiError(message, response.status, errors)
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body) => request('POST', path, body),
  put: (path, body) => request('PUT', path, body),
  delete: (path, body) => request('DELETE', path, body),
}
