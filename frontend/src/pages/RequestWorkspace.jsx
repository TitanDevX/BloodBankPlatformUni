import { useCallback, useEffect, useRef, useState } from "react";
import { api } from "../lib/api.js";

const requestSections = {
  Pending: "Incoming requests",
  Rejected: "Previously rejected requests",
  Accepted: "Previously accepted requests",
};

const emptyCriteria = {
  component_type: "packed_red_cells",
  abo_group: "O",
  rh_factor: "+",
  quantity_units: 1,
};

const componentNames = {
  packed_red_cells: "Packed red cells",
  platelets: "Platelets",
  fresh_frozen_plasma: "Fresh frozen plasma",
};

function Field({ label, children }) {
  return (
    <label>
      {label}
      {children}
    </label>
  );
}

function ReservedComponents({ components }) {
  const [now, setNow] = useState(Date.now);

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);

  return (
    <ul aria-label="Reserved component expiry times">
      {components.map((component) => {
        const expiry = new Date(component.expires_at);
        const seconds = Math.max(0, Math.ceil((expiry.getTime() - now) / 1000));
        const hours = Math.floor(seconds / 3600);
        const minutes = Math.floor(seconds / 60) % 60;
        return (
          <li key={component.component_reference}>
            {component.component_reference} · Expires at{" "}
            <time dateTime={component.expires_at}>{expiry.toLocaleString()}</time>
            {" "}({hours}h {minutes}m {seconds % 60}s remaining)
          </li>
        );
      })}
    </ul>
  );
}

function RequestCard({ item, bank, onDecision }) {
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function decide(action) {
    setBusy(true);
    setError("");
    try {
      await api(`/requests/${item.id}/${action}`, {
        method: "POST",
        body: action === "reject" ? { reason } : undefined,
      });
      onDecision();
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <article className="record-card request-card">
      <div className="request-card-heading">
        <div>
          <p className="eyebrow">{item.request_reference}</p>
          <h2>{item.status}</h2>
        </div>
        <span className={`request-status ${item.status.toLowerCase()}`}>
          {item.status}
        </span>
      </div>
      <dl className="request-details">
        {item.hospital_name && <><dt>Hospital</dt><dd>{item.hospital_name}</dd></>}
        <dt>Patient reference</dt>
        <dd>{item.patient_reference}</dd>
        <dt>Requested</dt>
        <dd>
          {item.quantity_units} × {componentNames[item.component_type]} · {item.abo_group}{item.rh_factor}
        </dd>
        <dt>Needed by</dt>
        <dd>{new Date(item.needed_by_at).toLocaleString()}</dd>
        <dt>Urgency</dt>
        <dd>{item.urgency}</dd>
        <dt>Delivery location</dt>
        <dd>{item.delivery_location}</dd>
        <dt>Contact</dt>
        <dd>{item.requester_contact}</dd>
      </dl>
      {item.rejection_reason && (
        <p className="panel-note">Decision reason: {item.rejection_reason}</p>
      )}
      {bank && item.status === "Pending" && (
        <div className="request-actions">
          {error && <p className="form-message" role="alert">{error}</p>}
          <button className="button primary" disabled={busy} onClick={() => decide("accept")}>
            {busy ? "Saving…" : "Accept full request"}
          </button>
          <Field label="Reason for rejection">
            <input value={reason} onChange={(event) => setReason(event.target.value)} maxLength={255} />
          </Field>
          <button className="button secondary" disabled={busy || !reason.trim()} onClick={() => decide("reject")}>
            Reject request
          </button>
        </div>
      )}
      {!bank && item.reserved_components?.length > 0 && <ReservedComponents components={item.reserved_components} />}
      {item.status === "Accepted" && <p className="panel-note">Accepted for allocation. Delivery is not recorded here.</p>}
    </article>
  );
}

export default function RequestWorkspace({ bank = false }) {
  const [criteria, setCriteria] = useState(emptyCriteria);
  const [extra, setExtra] = useState({
    patient_reference: "",
    needed_by_at: "",
    urgency: "urgent",
    delivery_location: "",
    requester_contact: "",
  });
  const [match, setMatch] = useState(null);
  const [warnings, setWarnings] = useState([]);
  const [requests, setRequests] = useState([]);
  const [status, setStatus] = useState("Pending");
  const [page, setPage] = useState(1);
  const [hasNextPage, setHasNextPage] = useState(false);
  const [refresh, setRefresh] = useState(0);
  const latestLoad = useRef(0);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const submission = useRef({ body: "", key: "" });

  const loadRequests = useCallback(async () => {
    const load = ++latestLoad.current;
    setLoading(true);
    try {
      const path = bank ? `/requests?status=${status}&page=${page}` : "/requests";
      const result = await api(path);
      if (load !== latestLoad.current) return;
      if (bank && page > 1 && result.data.length === 0) {
        setPage(page - 1);
        return;
      }
      setHasNextPage(page * result.meta?.per_page < result.meta?.total);
      setRequests(result.data || []);
      setError("");
    } catch (failure) {
      if (load === latestLoad.current) {
        setRequests([]);
        setHasNextPage(false);
        setError(failure.message);
      }
    } finally {
      if (load === latestLoad.current) setLoading(false);
    }
  }, [bank, status, page]);

  useEffect(() => {
    loadRequests();
  }, [loadRequests, refresh]);

  function update(setter, key, value, invalidateMatch = true) {
    setter((current) => ({ ...current, [key]: value }));
    if (invalidateMatch) {
      setMatch(null);
      setWarnings([]);
    }
    setError("");
  }

  async function search(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setMatch(null);
    try {
      const result = await api("/request-matches", { method: "POST", body: criteria });
      setMatch(result.data);
      setWarnings(result.data.warnings || []);
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  }

  async function submit(event) {
    event.preventDefault();
    if (match?.state !== "matched") return;
    setBusy(true);
    setError("");
    setConfirmation("");
    const when = new Date(extra.needed_by_at);
    const body = {
      ...criteria,
      ...extra,
      needed_by_at: when.toISOString(),
      addressed_bank_public_id: match.match.blood_bank.public_id,
    };
    const signature = JSON.stringify(body);
    if (submission.current.body !== signature) {
      submission.current = { body: signature, key: crypto.randomUUID() };
    }
    try {
      const result = await api("/requests", {
        method: "POST",
        body,
        headers: { "Idempotency-Key": submission.current.key },
      });
      const saved = result.data.request;
      setConfirmation(`Request ${saved.request_reference} submitted. Status: ${saved.status}.`);
      submission.current = { body: "", key: "" };
      setMatch(null);
      setExtra({ patient_reference: "", needed_by_at: "", urgency: "urgent", delivery_location: "", requester_contact: "" });
      await loadRequests();
    } catch (failure) {
      setError(failure.message);
      if (failure.status === 409) setMatch(null);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="workspace-page request-workspace">
      <p className="eyebrow">{bank ? "Blood bank requests" : "Hospital care"}</p>
      <h1>{bank ? "Hospital requests" : "Request blood components"}</h1>
      <p className="page-intro">
        {bank
          ? "Review requests addressed to your bank. Acceptance allocates the full quantity; delivery is tracked separately."
          : "Find one blood bank that can meet the full request. Searching does not reserve stock."}
      </p>

      {error && <p className="form-message" role="alert">{error}</p>}

      {confirmation && <p className="quiet-callout" role="status">{confirmation}</p>}

      {!bank && (
        <form className="management-panel data-form request-form" onSubmit={match?.state === "matched" ? submit : search}>
          <h2>Request details</h2>
          <div className="form-row">
            <Field label="Component">
              <select value={criteria.component_type} onChange={(event) => update(setCriteria, "component_type", event.target.value)}>
                {Object.entries(componentNames).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </Field>
            <Field label="Quantity (component units)">
              <input type="number" min="1" step="1" required value={criteria.quantity_units} onChange={(event) => update(setCriteria, "quantity_units", Number(event.target.value))} />
            </Field>
          </div>
          <div className="form-row">
            <Field label="ABO group">
              <select value={criteria.abo_group} onChange={(event) => update(setCriteria, "abo_group", event.target.value)}>
                {["A", "B", "AB", "O"].map((value) => <option key={value}>{value}</option>)}
              </select>
            </Field>
            <Field label="Rh factor">
              <select value={criteria.rh_factor} onChange={(event) => update(setCriteria, "rh_factor", event.target.value)}>
                <option value="+">Positive (+)</option><option value="-">Negative (−)</option>
              </select>
            </Field>
          </div>
          {match?.state !== "matched" && (
            <button className="button primary" disabled={busy}>{busy ? "Searching…" : "Find a blood bank"}</button>
          )}
          {match?.state === "no_match" && <p className="quiet-callout" role="status">No single bank can meet the full request. Change the details or try again later.</p>}
          {match?.state === "indeterminate" && <p className="quiet-callout" role="status">We could not determine a match because the hospital location is unavailable. Contact your administrator.</p>}
          {warnings.map((warning) => <p className="panel-note" key={warning} role="status">{warning}</p>)}
          {match?.state === "matched" && (
            <div className="match-panel" role="status">
              <h3>Nearest qualifying blood bank</h3>
              <p><strong>{match.match.blood_bank.display_name}</strong> · approximately {match.match.distance_km} km</p>
              <p className="panel-note">This result uses the current stock view. It will be checked again when you submit.</p>
              <div className="form-row">
                <Field label="Hospital-local patient reference">
                  <input required maxLength="100" value={extra.patient_reference} onChange={(event) => update(setExtra, "patient_reference", event.target.value, false)} />
                </Field>
                <Field label="Needed by">
                  <input type="datetime-local" required value={extra.needed_by_at} onChange={(event) => update(setExtra, "needed_by_at", event.target.value, false)} />
                </Field>
              </div>
              <div className="form-row">
                <Field label="Urgency"><input required maxLength="100" value={extra.urgency} onChange={(event) => update(setExtra, "urgency", event.target.value, false)} /></Field>
                <Field label="Requester contact"><input required maxLength="255" value={extra.requester_contact} onChange={(event) => update(setExtra, "requester_contact", event.target.value, false)} /></Field>
              </div>
              <Field label="Delivery location"><input required maxLength="255" value={extra.delivery_location} onChange={(event) => update(setExtra, "delivery_location", event.target.value, false)} /></Field>
              <div className="form-actions">
                <button className="button primary" disabled={busy}>{busy ? "Submitting…" : "Submit request"}</button>
                <button type="button" className="button secondary" disabled={busy} onClick={() => { setMatch(null); setWarnings([]); }}>Search again</button>
              </div>
            </div>
          )}
        </form>
      )}

      {bank && (
        <div className="form-actions" role="group" aria-label="Request sections">
          {Object.entries(requestSections).map(([value, label]) => (
            <button key={value} type="button" className={`button ${status === value ? "primary" : "secondary"}`}
              aria-pressed={status === value} onClick={() => {
                if (status === value) return;
                latestLoad.current++;
                setLoading(true);
                setStatus(value);
                setPage(1);
              }}>
              {label}
            </button>
          ))}
        </div>
      )}
      <section className="request-list" aria-labelledby="requests-title">
        <div className="section-heading"><h2 id="requests-title">{bank ? requestSections[status] : "Your submitted requests"}</h2><button className="text-button" onClick={loadRequests} disabled={loading}>Refresh</button></div>
        {loading ? <p role="status">Loading requests…</p> : requests.length === 0 ? <p className="panel-note">No requests to show.</p> : (
          <div className="record-list">
            {requests.map((item) => <RequestCard key={item.id} item={item} bank={bank} onDecision={() => setRefresh((count) => count + 1)} />)}
          </div>
        )}
        {bank && !loading && (
          <div className="form-actions">
            {page > 1 && <button type="button" className="button secondary" onClick={() => setPage(page - 1)}>Previous page</button>}
            {hasNextPage && <button type="button" className="button secondary" onClick={() => setPage(page + 1)}>Next page</button>}
          </div>
        )}
      </section>
    </section>
  );
}
