import { useCallback, useEffect, useState } from "react";
import { api } from "../lib/api.js";

function DisposalForm({ item, onSaved }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function submit(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      await api(`/inventory/components/${item.id}/disposal`, {
        method: "POST",
        body: {
          physical_disposal_confirmed: fields.has("confirmed"),
          disposed_at: new Date(fields.get("disposed_at")).toISOString(),
        },
      });
      onSaved(item.component_reference);
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <details>
      <summary>Record disposal for {item.component_reference}</summary>
      <form onSubmit={submit}>
        <label><input type="checkbox" name="confirmed" required /> I verified the component identity and physically disposed of it</label>
        <label>Actual disposal date and time <input type="datetime-local" name="disposed_at" step="1" required /></label>
        {error && <p role="alert">{error}</p>}
        <button type="submit" disabled={busy}>Save disposal</button>
      </form>
    </details>
  );
}

export default function ExpiryNotices() {
  const [kind, setKind] = useState("expired");
  const [confirmation, setConfirmation] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    setResult(null);
    setError("");
    try {
      setResult(await api(`/inventory/expiry-notices?page=${page}&kind=${kind}`));
    } catch (failure) {
      setError(failure.message);
    }
  }, [kind, page]);

  useEffect(() => { load(); }, [load]);

  return (
    <section className="workspace-page">
      <h1>Expiry notices and disposal</h1>
      <p>These components are past expiry and unavailable for allocation. A notice does not record physical disposal.</p>
      <label>Show components
        <select value={kind} onChange={(event) => { setKind(event.target.value); setPage(1); setConfirmation(""); }}>
          <option value="expired">Expired</option>
          <option value="rejected">Rejected</option>
        </select>
      </label>
      {confirmation && <p role="status">{confirmation}</p>}
      <button type="button" className="text-button" onClick={load} disabled={!result && !error}>Refresh notices</button>
      {error && <p role="alert">{error}</p>}
      {!error && !result && <p role="status">Loading expiry notices…</p>}
      {result && (
        <>
          {result.meta.total === 0 && <p role="status">No {kind} components to show.</p>}
          <ul className="record-list">
            {result.data.map((item) => (
              <li className="management-panel" key={item.id}>
                <strong>{item.component_reference}</strong>
                <p>{item.blood_bank.display_name}</p>
                {item.expires_at && <p>Expiry date and time <time dateTime={item.expires_at}>{new Date(item.expires_at).toLocaleString()}</time></p>}
                <DisposalForm item={item} onSaved={(reference) => {
                  setConfirmation(`Physical disposal recorded for ${reference}.`);
                  load();
                }} />
              </li>
            ))}
          </ul>
          {page > 1 && <button type="button" onClick={() => setPage(page - 1)}>Previous page</button>}
          {page * result.meta.per_page < result.meta.total && <button type="button" onClick={() => setPage(page + 1)}>Next page</button>}
        </>
      )}
    </section>
  );
}
