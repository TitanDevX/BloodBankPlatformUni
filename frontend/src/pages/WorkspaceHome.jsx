import { useRef, useState } from "react";
import { Link } from "react-router-dom";
import { api, sessionData } from "../lib/api.js";

export function assignmentName(assignment) {
  const organization =
    assignment.blood_bank?.display_name ||
    assignment.hospital?.display_name ||
    "Network";
  return `${assignment.role.display_name} · ${organization}`;
}

export default function WorkspaceHome({ session, onSession }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const message = useRef(null);
  const selected = session.assignments.find(
    (item) => item.id === session.active_assignment_id,
  );

  async function changeWorkspace(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      const fields = new FormData(event.currentTarget);
      const result = await api("/context", {
        method: "POST",
        body: { assignment_id: Number(fields.get("assignment_id")) },
      });
      onSession(sessionData(result));
    } catch (failure) {
      setError(failure.message);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="workspace-page">
      <p className="eyebrow">Your workspace</p>
      <h1>Hello, {session.user.name}.</h1>
      <p className="page-intro">
        {selected
          ? assignmentName(selected)
          : "Choose an active assignment to continue."}
      </p>
      {session.assignments.length === 0 && (
        <div className="preview-banner">
          <strong>No active assignment</strong>
          <p>
            Your account is signed in, but it currently has no organization
            access. Contact your administrator.
          </p>
        </div>
      )}
      {session.assignments.length > 1 && (
        <form className="workspace-selector" onSubmit={changeWorkspace}>
          <label htmlFor="assignment_id">Workspace</label>
          <select
            id="assignment_id"
            name="assignment_id"
            defaultValue={session.active_assignment_id || ""}
            key={session.active_assignment_id || "none"}
            required
          >
            <option value="" disabled>
              Select a workspace
            </option>
            {session.assignments.map((assignment) => (
              <option key={assignment.id} value={assignment.id}>
                {assignmentName(assignment)}
              </option>
            ))}
          </select>
          <button className="button secondary" disabled={busy}>
            {busy ? "Switching…" : "Use workspace"}
          </button>
        </form>
      )}
      {error && (
        <p className="form-message" role="alert" tabIndex={-1} ref={message}>
          {error}
        </p>
      )}
      <div className="workspace-grid">
        {session.permissions.includes("donors.manage") && (
          <Link className="workspace-card" to="/donors">
            <p className="eyebrow">Reception</p>
            <h2>Donor profiles</h2>
            <p>
              Find or register a donor, confirm identity and start a donation
              visit.
            </p>
            <span className="workspace-link">Find a donor →</span>
          </Link>
        )}
        {session.permissions.includes("attempts.view") && (
          <Link className="workspace-card" to="/attempts">
            <p className="eyebrow">Donation intake</p>
            <h2>Donation queues</h2>
            <p>
              {session.permissions.includes("screening.manage")
                ? "Open a visit, record eligibility and continue into collection. No ticket is required."
                : session.permissions.includes("collection.manage")
                  ? "Open eligible visits, record collection and save bag and sample labels."
                  : session.permissions.includes("processing.manage")
                    ? "Open collected donations, record separation and keep components quarantined until clearance."
                    : session.permissions.includes("laboratory.record") || session.permissions.includes("laboratory.finalize")
                      ? "Open collected donations, link sample labels, record screening and finalize clearance when authorized."
                  : "Review visits at your bank and prepare optional visit tickets."}
            </p>
            <span className="workspace-link">Open queues →</span>
          </Link>
        )}
        {session.permissions.includes("organizations.manage") && (
          <Link className="workspace-card" to="/organizations">
            <p className="eyebrow">Organizations</p>
            <h2>Blood banks & hospitals</h2>
            <p>
              Register organizations and review their contact and location
              details.
            </p>
            <span className="workspace-link">Manage organizations →</span>
          </Link>
        )}
        {session.permissions.includes("staff.view") && (
          <Link className="workspace-card" to="/staff">
            <p className="eyebrow">Staff access</p>
            <h2>Staff accounts</h2>
            <p>Review accounts and assignments within your permitted scope.</p>
            <span className="workspace-link">View staff →</span>
          </Link>
        )}
        {session.permissions.includes("requests.submit") && (
          <Link className="workspace-card" to="/hospital/requests">
            <p className="eyebrow">Hospital care</p>
            <h2>Component requests</h2>
            <p>Find a single blood bank that can meet a request and review your submissions.</p>
            <span className="workspace-link">Start a request →</span>
          </Link>
        )}
        {session.permissions.includes("requests.bank") && (
          <Link className="workspace-card" to="/bank/requests">
            <p className="eyebrow">Inventory</p>
            <h2>Hospital requests</h2>
            <p>Review requests addressed to your bank and record an acceptance or rejection.</p>
            <span className="workspace-link">Review requests →</span>
          </Link>
        )}
      </div>
      {!session.permissions.includes("staff.view") &&
        !session.permissions.includes("organizations.manage") &&
        !session.permissions.includes("attempts.view") &&
        !session.permissions.includes("donors.manage") &&
        !session.permissions.includes("requests.submit") &&
        !session.permissions.includes("requests.bank") &&
        selected && (
          <div className="quiet-callout">
            <h2>Your assignment is active</h2>
            <p>
              No staff tools are available for this assignment. Contact your administrator if you need access.
            </p>
          </div>
        )}
    </section>
  );
}
