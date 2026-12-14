const STORAGE_KEY = 'enset-theme'
const VALID = new Set(['light', 'dark', 'system'])
const listeners = new Set()

let mediaQuery = null

function resolveTheme(preference) {
  if (preference === 'light' || preference === 'dark') return preference
  return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
}

function applyTheme(preference) {
  const resolved = resolveTheme(preference)
  document.documentElement.dataset.theme = resolved
  document.documentElement.style.colorScheme = resolved
}

export function getThemePreference() {
  try {
    const saved = window.localStorage.getItem(STORAGE_KEY)
    return VALID.has(saved) ? saved : 'system'
  } catch {
    return 'system'
  }
}

export function setThemePreference(preference) {
  const next = VALID.has(preference) ? preference : 'system'
  try {
    window.localStorage.setItem(STORAGE_KEY, next)
  } catch {
    // Ignore storage quota or private-mode restrictions.
  }
  applyTheme(next)
  listeners.forEach((fn) => fn(next))
}

export function subscribeTheme(listener) {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

export function initTheme() {
  applyTheme(getThemePreference())

  if (!mediaQuery && window.matchMedia) {
    mediaQuery = window.matchMedia('(prefers-color-scheme: dark)')
    mediaQuery.addEventListener('change', () => {
      if (getThemePreference() === 'system') applyTheme('system')
    })
  }
}
