export default function SubmitButton({ pending, pendingLabel, children }) {
  return (
    <button type="submit" className="button button-primary button-wide" aria-disabled={pending}>
      {pending && <span className="spinner" aria-hidden="true" />}
      {pending ? pendingLabel : children}
    </button>
  )
}
