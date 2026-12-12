export class ApiError extends Error {
  constructor(message, status, errors = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
}

function readXsrfToken() {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return match ? decodeURIComponent(match[1]) : null
}

async function send(path, options) {
  try {
    return await fetch(path, { credentials: 'same-origin', ...options })
  } catch {
    throw new ApiError('Connexion au serveur impossible. Vérifiez votre connexion, puis réessayez.', 0)
  }
}

const refreshCsrfCookie = () => send('/sanctum/csrf-cookie', { headers: { Accept: 'application/json' } })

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
  if (response.status === 429) {
    message = Object.values(errors)[0] ?? 'Trop de tentatives. Patientez une minute, puis réessayez.'
  } else if (response.status === 422) {
    message = Object.values(errors)[0] ?? 'Certaines informations sont incorrectes.'
  }
  throw new ApiError(message, response.status, errors)
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body) => request('POST', path, body),
  put: (path, body) => request('PUT', path, body),
}
