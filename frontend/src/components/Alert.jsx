import { CircleAlert, CircleCheck } from 'lucide-react'

export default function Alert({ tone = 'error', children }) {
  if (!children) return null
  const Icon = tone === 'error' ? CircleAlert : CircleCheck
  return (
    <div className={`alert alert-${tone}`} role={tone === 'error' ? 'alert' : 'status'}>
      <Icon size={20} aria-hidden="true" />
      <p>{children}</p>
    </div>
  )
}
