// Striped arches drawn from the parallel lines of the school's UH emblem.
const STRIPES = [0, 1, 2, 3, 4]

function Arch({ x, y, radius, className }) {
  return STRIPES.map((i) => {
    const r = radius - i * 34
    return (
      <path
        key={i}
        className={className}
        pathLength="1"
        style={{ '--i': i }}
        d={`M${x - r} 900V${y}A${r} ${r} 0 0 1 ${x + r} ${y}V900`}
      />
    )
  })
}

export default function Arches() {
  return (
    <svg className="arches" viewBox="0 0 800 800" preserveAspectRatio="xMaxYMax slice" aria-hidden="true">
      <Arch x={560} y={420} radius={200} className="arch-light" />
      {/* Hides the tall arch behind the short one, so their stripes do not tangle. */}
      <path className="arch-mask" d="M0 900V640A220 220 0 0 1 440 640V900Z" />
      <Arch x={220} y={640} radius={200} className="arch-grey" />
    </svg>
  )
}
