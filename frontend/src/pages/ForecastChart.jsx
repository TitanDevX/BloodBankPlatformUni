export default function ForecastChart({ history, points }) {
  // Older saved runs may have several series on the same day.
  const series = Map.groupBy(points, (point) =>
    `${point.component_type.replaceAll("_", " ")} · ${point.abo_group}${point.rh_factor}`);
  const observed = observedDays(history);

  return Array.from(series, ([name, values]) => {
    const predicted = values.map((point) => ({
      date: point.forecast_date.slice(0, 10),
      units: Number(point.predicted_units),
    }));
    const max = Math.max(1, ...observed.map((day) => day.units), ...predicted.map((day) => day.units));
    return (
      <section key={name}>
        <h3>{name}</h3>
        <div className="forecast-charts">
          <DemandPlot title="Previous demand" days={observed} max={max} color="#22648a" />
          <DemandPlot title="Predicted demand" days={predicted} max={max} color="#a42445" dashed />
        </div>
      </section>
    );
  });
}

function observedDays(history) {
  return history.map((day) => ({ date: day.date, units: Number(day.units_requested) }));
}

export function PreviousDemandPlot({ history }) {
  const days = observedDays(history);
  const max = Math.max(1, ...days.map((day) => day.units));
  return <DemandPlot title="Previous demand" days={days} max={max} color="#22648a" />;
}

export function RecordedDemandValues({ history }) {
  if (history.length === 0) return null;
  return (
    <details>
      <summary>Recorded demand values</summary>
      <ul>
        {history.map((day) => <li key={day.date}>{day.date} · {day.units_requested} requested units</li>)}
      </ul>
    </details>
  );
}

function DemandPlot({ title, days, max, color, dashed }) {
  if (days.length === 0) {
    return <figure className="forecast-chart"><figcaption>{title}</figcaption><p>No daily values were saved.</p></figure>;
  }

  const x = (index) => days.length === 1 ? 332 : 62 + index * 540 / (days.length - 1);
  const y = (value) => 165 - value * 138 / max;
  const path = days.map((day, index) => `${x(index)},${y(day.units)}`).join(" ");
  const first = days[0].date;
  const last = days.at(-1).date;
  const ticks = [0, max / 2, max];

  return (
    <figure className="forecast-chart">
      <figcaption>{title} · Units per day</figcaption>
      <svg viewBox="0 0 640 205" role="img" aria-label={`${title}, ${first} through ${last}. Exact values are listed below.`}>
        {ticks.map((value) => (
          <g key={value}>
            <line x1="62" x2="602" y1={y(value)} y2={y(value)} stroke="currentColor" opacity=".22" />
            <text x="54" y={y(value) + 4} textAnchor="end">{Number(value.toFixed(2))}</text>
          </g>
        ))}
        <polyline points={path} fill="none" stroke={color} strokeWidth="2.5" strokeDasharray={dashed ? "7 4" : undefined} />
        {days.map((day, index) => (
          <circle key={day.date} cx={x(index)} cy={y(day.units)} r="2.5" fill={color}>
            <title>{day.date} · {day.units} units</title>
          </circle>
        ))}
        <text x="62" y="188">{first}</text>
        {first !== last && <text x="602" y="188" textAnchor="end">{last}</text>}
      </svg>
    </figure>
  );
}
