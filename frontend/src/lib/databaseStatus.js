let status = null
const listeners = new Set()

export const databaseStatus = () => status

export function subscribeDatabase(listener) {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

export function recordDatabaseStatus(response) {
  const mode = response.headers.get('X-Database-Mode')
  if (!mode) return
  const next = mode === 'standby' ? response.headers.get('X-Snapshot-At')
    : mode === 'unavailable' ? 'unavailable' : null
  if (status === next) return
  status = next
  listeners.forEach((listener) => listener())
}
