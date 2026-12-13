import { useEffect, useRef, useState } from 'react'

/** Width of an element, updated when it resizes. Charts use it to draw at real pixel size. */
export function useElementWidth(initial = 640) {
  const ref = useRef(null)
  const [width, setWidth] = useState(initial)

  useEffect(() => {
    const element = ref.current
    if (!element) return undefined
    const observer = new ResizeObserver(([entry]) => setWidth(Math.round(entry.contentRect.width)))
    observer.observe(element)
    return () => observer.disconnect()
  }, [])

  return [ref, width]
}
