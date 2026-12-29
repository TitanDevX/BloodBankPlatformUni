import { useEffect, useState } from "react";
import { api } from "../lib/api.js";
import ForecastChart, { PreviousDemandPlot, RecordedDemandValues } from "./ForecastChart.jsx";

const TIMEFRAMES = { 7: "Weekly (7 days)", 30: "Monthly (30 days)" };

export default function SavedForecasts({ canGenerate = false }) {
  const [selection, setSelection] = useState({
    component_type: "packed_red_cells", abo_group: "O", rh_factor: "+", horizon_days: "7",
  });
  const [page, setPage] = useState(1);
  const [id, setId] = useState(null);
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");
  const [retry, setRetry] = useState(0);
  const [pending, setPending] = useState(false);
  const [job, setJob] = useState(null);
  const [generationError, setGenerationError] = useState("");

  useEffect(() => {
    if (job === null) return;
    let active = true;
    let timer;
    function schedule() {
      timer = setTimeout(async () => {
        try {
          const { data } = await api(`/forecasts/runs/${job}`);
          if (!active) return;
          if (data.status === "succeeded") {
            setJob(null);
            setResult(null);
            setError("");
            setId(job);
          } else if (data.status === "failed") {
            setJob(null);
            setGenerationError("The forecast could not be completed. Check service availability and try again.");
          } else {
            schedule();
          }
        } catch (failure) {
          if (!active) return;
          setJob(null);
          setGenerationError(failure.message);
        }
      }, 1500);
    }
    schedule();
    return () => { active = false; clearTimeout(timer); };
  }, [job]);

  async function generate(event) {
    event.preventDefault();
    setPending(true);
    setGenerationError("");
    try {
      const { data } = await api("/forecasts", {
        method: "POST",
        body: { ...selection, horizon_days: Number(selection.horizon_days) },
      });
      if (data.status === "succeeded") {
        navigate(() => setId(data.id));
      } else {
        setJob(data.id);
      }
    } catch (failure) {
      setGenerationError(failure.fields?.history?.[0] || failure.message);
    } finally {
      setPending(false);
    }
  }

  useEffect(() => {
    let cancelled = false;
    const path = id === null ? `/forecasts?page=${page}` : `/forecasts/${id}`;
    api(path)
      .then((response) => { if (!cancelled) setResult(response); })
      .catch((failure) => { if (!cancelled) setError(failure.message); });
    return () => { cancelled = true; };
  }, [id, page, retry]);

  function navigate(change) {
    setResult(null);
    setError("");
    change();
  }

  function changeSelection(event) {
    const { name, value } = event.target;
    setSelection((current) => ({ ...current, [name]: value }));
  }

  const historyQuery = new URLSearchParams(selection).toString();

  return (
    <section className="workspace-page">
      <h1>Saved demand forecasts</h1>
      <p>These results estimate submitted requests addressed to your blood bank.</p>
      {id !== null && <button type="button" onClick={() => navigate(() => setId(null))}>Back to saved forecasts</button>}
      {id === null && (
        <form className="forecast-form" onSubmit={canGenerate ? generate : (event) => event.preventDefault()}>
          <h2>Demand by component and blood type</h2>
          <div className="forecast-controls">
            <label>Component
              <select name="component_type" value={selection.component_type} onChange={changeSelection}>
                <option value="packed_red_cells">Packed red cells</option>
                <option value="platelets">Platelets</option>
                <option value="fresh_frozen_plasma">Fresh frozen plasma</option>
              </select>
            </label>
            <label>ABO group
              <select name="abo_group" value={selection.abo_group} onChange={changeSelection}>{["A", "B", "AB", "O"].map((group) => <option key={group}>{group}</option>)}</select>
            </label>
            <label>Rh factor
              <select name="rh_factor" value={selection.rh_factor} onChange={changeSelection}><option value="+">Positive</option><option value="-">Negative</option></select>
            </label>
            <label>Timeframe
              <select name="horizon_days" value={selection.horizon_days} onChange={changeSelection}>{Object.entries(TIMEFRAMES).map(([days, label]) => <option key={days} value={days}>{label}</option>)}</select>
            </label>
            {canGenerate && <button type="submit" disabled={pending || job !== null}>Generate forecast</button>}
          </div>
          {(pending || job !== null) && <p role="status">Generating forecast…</p>}
          {generationError && <p role="alert">{generationError}</p>}
        </form>
      )}
      {id === null && <CurrentDemand key={historyQuery} query={historyQuery} />}
      {error && <><p role="alert">{error}</p><button type="button" onClick={() => navigate(() => setRetry(retry + 1))}>Retry</button></>}
      {!result && !error && <p role="status">Loading saved forecasts…</p>}
      {result && id === null && (
        <>
          {!result.data.length && <p role="status">No saved forecasts on this page.</p>}
          <ul className="record-list">
            {result.data.map((run) => (
              <li key={run.id}>
                <button type="button" onClick={() => navigate(() => setId(run.id))}>
                  View forecast {run.id} · {TIMEFRAMES[run.horizon_days] ?? `${run.horizon_days} days`} · {new Date(run.completed_at).toLocaleString()}
                </button>
              </li>
            ))}
          </ul>
          {page > 1 && <button type="button" onClick={() => navigate(() => setPage(page - 1))}>Previous page</button>}
          {page * result.meta.per_page < result.meta.total && <button type="button" onClick={() => navigate(() => setPage(page + 1))}>Next page</button>}
        </>
      )}
      {result && id !== null && (
        <section>
          <h2>Forecast {result.data.id} · {result.data.blood_bank.display_name}</h2>
          <p>{TIMEFRAMES[result.data.horizon_days] ?? `${result.data.horizon_days} days`} · Model {result.data.model_version}</p>
          {result.data.status === "partial" && <p role="status">Some results are unavailable for this run.</p>}
          {result.data.quality_flags?.length > 0 && <p>Run warnings · {result.data.quality_flags.join(", ")}</p>}
          <ForecastChart history={result.data.history ?? []} points={result.data.points} />
          <RecordedDemandValues history={result.data.history ?? []} />
          <h3>Daily predictions</h3>
          <ul className="record-list">
            {result.data.points.map((point) => (
              <li key={JSON.stringify([point.forecast_date, point.component_type, point.abo_group, point.rh_factor])}>
                <strong>{point.forecast_date.slice(0, 10)}</strong>{" "}
                {point.component_type.replaceAll("_", " ")} · {point.abo_group}{point.rh_factor} · {point.predicted_units} expected units
                {point.p10_units !== null && point.p90_units !== null && <> · p10–p90 range {point.p10_units}–{point.p90_units}</>}
              </li>
            ))}
          </ul>
        </section>
      )}
    </section>
  );
}

function CurrentDemand({ query }) {
  const [history, setHistory] = useState(null);
  const [error, setError] = useState("");
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let active = true;
    api(`/forecasts/history?${query}`)
      .then(({ data }) => { if (active) setHistory(data); })
      .catch((failure) => { if (active) setError(failure.message); });
    return () => { active = false; };
  }, [query, attempt]);

  if (error) {
    return (
      <section>
        <p role="alert">Previous demand could not load. {error}</p>
        <button type="button" onClick={() => { setError(""); setAttempt(attempt + 1); }}>Retry previous demand</button>
      </section>
    );
  }
  if (!history) return <p role="status">Loading previous demand…</p>;

  return (
    <section>
      <p>Daily totals count submitted requests for completed days. Zero means no requests were recorded.</p>
      <PreviousDemandPlot history={history} />
      <RecordedDemandValues history={history} />
    </section>
  );
}
