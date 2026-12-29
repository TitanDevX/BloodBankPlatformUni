import { useRef, useState } from "react";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

const screeningTests = [
  ["hiv", "HIV"], ["hbv", "Hepatitis B"], ["hcv", "Hepatitis C"], ["syphilis", "Syphilis"],
];

export default function LaboratoryControls({ attempt, session, onSaved }) {
  const existing = attempt.laboratory_result;
  const [samples, setSamples] = useState(attempt.blood_unit?.samples?.map((sample) => sample.sample_reference) ?? []);
  const [results, setResults] = useState({ hiv: "negative", hbv: "negative", hcv: "negative", syphilis: "negative" });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const message = useRef(null);
  const needsReason = Object.values(existing?.results ?? results).some((value) => value !== "negative");

  async function submit(event, action) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setBusy(true);
    setError(null);
    try {
      const response = await api(`/attempts/${attempt.id}/laboratory/${action}`, {
        method: "POST",
        body: action === "results"
          ? { sample_references: samples, results, abo_group: fields.get("abo_group"), rh_factor: fields.get("rh_factor") }
          : { failure_reason: fields.get("failure_reason")?.trim() || undefined },
      });
      onSaved(response.data.attempt, action === "results" ? "Results saved. Review them and select Finalize screening." : `Laboratory screening finalized: ${response.data.attempt.laboratory_result.status}.`);
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="management-panel" aria-labelledby="laboratory-title">
      <h2 id="laboratory-title">Laboratory screening</h2>
      <FormError error={error} messageRef={message} />
      {!existing && session.permissions.includes("laboratory.record") && (
        <form className="data-form" onSubmit={(event) => submit(event, "results")}>
          <fieldset>
            <legend>Confirm sample labels</legend>
            {(attempt.blood_unit?.samples ?? []).map((sample) => (
              <label className="checkbox-row" key={sample.id}>
                <input type="checkbox" checked={samples.includes(sample.sample_reference)} onChange={(event) => setSamples((current) => event.target.checked ? [...current, sample.sample_reference] : current.filter((item) => item !== sample.sample_reference))} />
                {sample.sample_reference}
              </label>
            ))}
          </fieldset>
          {screeningTests.map(([key, label]) => (
            <label key={key} htmlFor={`lab-${key}`}>{label}
              <select id={`lab-${key}`} value={results[key]} onChange={(event) => setResults((current) => ({ ...current, [key]: event.target.value }))}>
                <option value="negative">Negative</option>
                <option value="reactive">Reactive</option>
                <option value="inconclusive">Inconclusive</option>
              </select>
            </label>
          ))}
          <label htmlFor="lab-abo">ABO group
            <select id="lab-abo" name="abo_group"><option>A</option><option>B</option><option>AB</option><option>O</option></select>
          </label>
          <label htmlFor="lab-rh">RhD
            <select id="lab-rh" name="rh_factor"><option value="+">Positive</option><option value="-">Negative</option></select>
          </label>
          <div className="form-actions"><button className="button primary" disabled={busy || samples.length !== (attempt.blood_unit?.samples?.length ?? 0)}>{busy ? "Saving…" : "Record results"}</button></div>
        </form>
      )}
      {existing && (
        <>
          <p>Result status: <strong>{existing.status}</strong></p>
          <p>ABO/RhD: {existing.abo_group}{existing.rh_factor}</p>
          <ul>{screeningTests.map(([key, label]) => <li key={key}>{label}: {existing.results[key]}</li>)}</ul>
          {existing.failure_reason && <p>Follow-up reason: {existing.failure_reason}</p>}
          {existing.status === "Pending" && session.permissions.includes("laboratory.finalize") && (
            <form className="data-form" onSubmit={(event) => submit(event, "finalize")}>
              {needsReason && <><label htmlFor="lab-failure-reason">Failure / follow-up reason</label><input id="lab-failure-reason" name="failure_reason" required maxLength={255} />
                <p className="panel-note">A reactive or inconclusive screen will fail clearance and keep every component unavailable.</p></>}
              <div className="form-actions"><button className="button primary" disabled={busy}>{busy ? "Finalizing…" : "Finalize screening"}</button></div>
            </form>
          )}
        </>
      )}
    </section>
  );
}
