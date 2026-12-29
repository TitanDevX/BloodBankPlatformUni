import { useRef, useState } from "react";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

export default function EligibilityForm({ attempt, onSaved, onCancel }) {
  const [decision, setDecision] = useState("Eligible");
  const [deferralType, setDeferralType] = useState("temporary");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const message = useRef(null);
  async function save(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setBusy(true);
    setError(null);
    try {
      const aboGroup = fields.get("abo_group");
      const rhFactor = fields.get("rh_factor");
      const answers = { notes: fields.get("notes") || "" };
      if (aboGroup) answers.abo_group = aboGroup;
      if (rhFactor) answers.rh_factor = rhFactor;
      const body = {
        answers,
        weight_kg: Number(fields.get("weight_kg")),
        hemoglobin_g_dl: Number(fields.get("hemoglobin_g_dl")),
        systolic_bp_mmhg: Number(fields.get("systolic_bp_mmhg")),
        diastolic_bp_mmhg: Number(fields.get("diastolic_bp_mmhg")),
        pulse_bpm: Number(fields.get("pulse_bpm")),
        temperature_c: Number(fields.get("temperature_c")),
        final_decision: decision,
      };
      if (decision === "Deferred") {
        body.deferral_type = deferralType;
        body.deferral_reason = fields.get("deferral_reason");
        if (deferralType === "temporary")
          body.deferral_until = fields.get("deferral_until");
      }
      const response = await api(`/attempts/${attempt.id}/assessment`, {
        method: "POST",
        body,
      });
      onSaved(response.data.attempt);
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }
  return (
    <section className="management-panel" aria-labelledby="assessment-heading">
      <h2 id="assessment-heading">Record eligibility decision</h2>
      <p className="panel-note">
        Record the screener’s decision. The application checks the form
        structure; it does not calculate clinical eligibility or apply medical
        cutoffs.
      </p>
      <FormError error={error} messageRef={message} />
      <form className="data-form" onSubmit={save}>
        <div className="form-row">
          <div>
            <label htmlFor="weight_kg">Weight (kg)</label>
            <input
              id="weight_kg"
              name="weight_kg"
              type="number"
              step="any"
              min="0.0001"
              required
            />
          </div>
          <div>
            <label htmlFor="hemoglobin_g_dl">Hemoglobin (g/dL)</label>
            <input
              id="hemoglobin_g_dl"
              name="hemoglobin_g_dl"
              type="number"
              step="any"
              min="0.0001"
              required
            />
          </div>
        </div>
        <div className="form-row">
          <div>
            <label htmlFor="systolic_bp_mmhg">
              Systolic blood pressure (mmHg)
            </label>
            <input
              id="systolic_bp_mmhg"
              name="systolic_bp_mmhg"
              type="number"
              step="1"
              min="1"
              required
            />
          </div>
          <div>
            <label htmlFor="diastolic_bp_mmhg">
              Diastolic blood pressure (mmHg)
            </label>
            <input
              id="diastolic_bp_mmhg"
              name="diastolic_bp_mmhg"
              type="number"
              step="1"
              min="1"
              required
            />
          </div>
        </div>
        <div className="form-row">
          <div>
            <label htmlFor="pulse_bpm">Pulse (beats/min)</label>
            <input
              id="pulse_bpm"
              name="pulse_bpm"
              type="number"
              step="1"
              min="1"
              required
            />
          </div>
          <div>
            <label htmlFor="temperature_c">Temperature (°C)</label>
            <input
              id="temperature_c"
              name="temperature_c"
              type="number"
              step="any"
              min="0.0001"
              required
            />
          </div>
        </div>
        <fieldset aria-describedby="screening-typing-note">
          <legend>Screening blood type (optional)</legend>
          <p id="screening-typing-note" className="panel-note">
            Leave either field blank if unknown. The laboratory verifies blood type separately.
          </p>
          <div className="form-row">
            <div>
              <label htmlFor="assessment-abo-group">ABO blood group</label>
              <select id="assessment-abo-group" name="abo_group">
                <option value="">Unknown</option>
                <option>A</option>
                <option>B</option>
                <option>AB</option>
                <option>O</option>
              </select>
            </div>
            <div>
              <label htmlFor="assessment-rhd">RhD</label>
              <select id="assessment-rhd" name="rh_factor">
                <option value="">Unknown</option>
                <option value="+">Positive</option>
                <option value="-">Negative</option>
              </select>
            </div>
          </div>
        </fieldset>
        <label htmlFor="assessment_notes">Assessment notes</label>
        <textarea
          id="assessment_notes"
          name="notes"
          maxLength={10000}
          rows={4}
        />
        <label htmlFor="final_decision">Decision</label>
        <select
          id="final_decision"
          name="final_decision"
          value={decision}
          onChange={(event) => setDecision(event.target.value)}
        >
          <option>Eligible</option>
          <option>Deferred</option>
        </select>
        {decision === "Deferred" && (
          <>
            <label htmlFor="deferral_type">Deferral type</label>
            <select
              id="deferral_type"
              value={deferralType}
              onChange={(event) => setDeferralType(event.target.value)}
            >
              <option value="temporary">Temporary</option>
              <option value="permanent">Permanent</option>
            </select>
            <label htmlFor="deferral_reason">Deferral reason</label>
            <textarea
              id="deferral_reason"
              name="deferral_reason"
              rows={3}
              maxLength={255}
              required
            />
            {deferralType === "temporary" && (
              <>
                <label htmlFor="deferral_until">Deferral until</label>
                <input
                  id="deferral_until"
                  name="deferral_until"
                  type="date"
                  required
                />
                <p className="panel-note">Choose a future end date.</p>
              </>
            )}
          </>
        )}
        <p className="panel-note">
          Once saved, this assessment cannot be changed in this workflow.
        </p>
        <div className="form-actions">
          <button className="button primary" disabled={busy}>
            {busy ? "Saving…" : "Save eligibility decision"}
          </button>
          <button
            className="button secondary"
            type="button"
            disabled={busy}
            onClick={onCancel}
          >
            Cancel
          </button>
        </div>
      </form>
    </section>
  );
}
