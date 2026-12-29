import { useEffect, useRef, useState } from "react";
import { Link, useLocation, useParams } from "react-router-dom";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";
import EligibilityForm from "./EligibilityForm.jsx";
import CollectionControls from "./CollectionControls.jsx";
import ProcessingControls from "./ProcessingControls.jsx";
import LaboratoryControls from "./LaboratoryControls.jsx";

export default function AttemptDetails({ session }) {
  const { id } = useParams();
  const location = useLocation();
  const [attempt, setAttempt] = useState(null);
  const [error, setError] = useState(null);
  const [refresh, setRefresh] = useState(0);
  const [assessing, setAssessing] = useState(false);
  const [notice, setNotice] = useState(
    location.state?.existing
      ? "This donor already has an active visit at your bank. The existing attempt is unchanged."
      : location.state?.created
        ? "Donation attempt registered and added to the screening queue."
        : "",
  );
  const message = useRef(null);
  useEffect(() => {
    let cancelled = false;
    setAttempt(null);
    setError(null);
    api(`/attempts/${id}`)
      .then((body) => {
        if (!cancelled) setAttempt(body.data.attempt);
      })
      .catch((failure) => {
        if (!cancelled) setError(failure);
      });
    return () => {
      cancelled = true;
    };
  }, [id, refresh]);
  function saved(nextAttempt, message = "Eligibility decision saved. The queue now reflects this decision.") {
    setAttempt(nextAttempt);
    setAssessing(false);
    setNotice(message);
  }
  const { abo_group: screeningAbo, rh_factor: screeningRhD } = attempt?.assessment?.answers ?? {};
  return (
    <section className="workspace-page">
      <p className="eyebrow">Donation intake</p>
      <h1>Donation attempt</h1>
      <Link className="text-button" to="/attempts">
        ← Donation queues
      </Link>
      <FormError error={error} messageRef={message} />
      {error && (
        <button
          className="button secondary"
          onClick={() => setRefresh((value) => value + 1)}
        >
          Try again
        </button>
      )}
      {!attempt && !error && <p role="status">Loading attempt…</p>}
      {notice && (
        <p className="success-message" role="status">
          {notice}
        </p>
      )}
      {attempt && (
        <>
          <div className="management-panel">
            <h2>{attempt.donor.full_name}</h2>
            <dl className="donor-details">
              <dt>Attempt reference</dt>
              <dd>{attempt.donation_reference}</dd>
              <dt>Donor reference</dt>
              <dd>{attempt.donor.donor_reference}</dd>
              <dt>Date of birth</dt>
              <dd>{attempt.donor.date_of_birth}</dd>
              <dt>Status</dt>
              <dd>{attempt.status}</dd>
            </dl>
            <div className="form-actions">
              <Link
                className="button secondary"
                to={`/attempts/${attempt.id}/ticket`}
              >
                Prepare ticket
              </Link>
              {session.permissions.includes("screening.manage") &&
                attempt.status === "Eligible" &&
                attempt.assessment?.final_decision === "Eligible" && (
                  <Link className="button secondary" to={`/attempts/${attempt.id}/collection/labels`}>
                    Print collection labels
                  </Link>
                )}
              {session.permissions.includes("screening.manage") &&
                attempt.status === "Pending" &&
                !assessing && (
                  <button
                    className="button primary"
                    onClick={() => setAssessing(true)}
                  >
                    Record eligibility decision
                  </button>
                )}
            </div>
            <p className="panel-note">The queue can be used without a ticket.</p>
          </div>
          {assessing && (
            <EligibilityForm
              attempt={attempt}
              onSaved={saved}
              onCancel={() => setAssessing(false)}
            />
          )}
          {session.permissions.includes("collection.manage") &&
            (attempt.status === "Eligible" || attempt.status === "Collecting" || attempt.blood_unit) && (
              <CollectionControls attempt={attempt} onSaved={saved} />
            )}
          {session.permissions.includes("processing.manage") &&
            attempt.blood_unit?.collection_status === "Successful" &&
            !attempt.blood_unit.separation_outcome && (
              <ProcessingControls attempt={attempt} onSaved={saved} />
            )}
          {(session.permissions.includes("laboratory.record") || session.permissions.includes("laboratory.finalize")) &&
            attempt.blood_unit?.collection_status === "Successful" && (
              <LaboratoryControls attempt={attempt} session={session} onSaved={saved} />
            )}
          {attempt.assessment && (
            <section className="management-panel">
              <h2>Recorded eligibility decision</h2>
              <p>
                <strong>{attempt.assessment.final_decision}</strong>
              </p>
              {attempt.assessment.deferral_reason && (
                <p>Reason: {attempt.assessment.deferral_reason}</p>
              )}
              {attempt.assessment.deferral_until && (
                <p>Deferred until: {attempt.assessment.deferral_until}</p>
              )}
              {["A", "B", "AB", "O"].includes(screeningAbo) && <p>Screening ABO: {screeningAbo}</p>}
              {(screeningRhD === "+" || screeningRhD === "-") && (
                <p>Screening RhD: {screeningRhD === "+" ? "Positive" : "Negative"}</p>
              )}
              <p className="panel-note">
                This is the stored screener decision, separate from any future
                laboratory screening.
              </p>
            </section>
          )}
        </>
      )}
    </section>
  );
}
