import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-react'

const ICONS = { error: CircleAlert, success: CircleCheck, info: Info, warn: TriangleAlert }

export default function Alert({ tone = 'error', action, children }) {
  if (!children) return null
  const Icon = ICONS[tone] ?? Info
  return (
    <div className={`alert alert-${tone}`} role={tone === 'error' ? 'alert' : 'status'}>
      <Icon size={20} aria-hidden="true" />
      <p>{children}</p>
      {action}
    </div>
  )
}
