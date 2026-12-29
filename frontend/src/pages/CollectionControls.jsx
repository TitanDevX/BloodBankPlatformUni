import { useRef, useState } from "react";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

function focusOnEnter(event, nextField) {
  if (event.key === "Enter" && !event.nativeEvent.isComposing) {
    event.preventDefault();
    nextField.current?.focus();
  }
}

export default function CollectionControls({ attempt, onSaved }) {
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);
  const [outcome, setOutcome] = useState("successful");
  const [labelsConfirmed, setLabelsConfirmed] = useState(false);
  const message = useRef(null);
  const bagField = useRef(null);
  const sampleField = useRef(null);
  const weightKg = Number(attempt.assessment?.weight_kg ?? 0);
  const minimumVolume = weightKg >= 50 ? "405" : "315";
  const maximumVolume = weightKg >= 50 ? "495" : "385";

  function clearLabelConfirmation() {
    setLabelsConfirmed(false);
  }

  async function start(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setBusy(true);
    setError(null);
    try {
      const response = await api(`/attempts/${attempt.id}/collection/start`, {
        method: "POST",
        body: {
          donor_reference: fields.get("donor_reference").trim(),
          bag_reference: fields.get("bag_reference").trim(),
          samples: fields
            .get("samples")
            .split(/\r?\n/)
            .map((sample) => sample.trim())
            .filter(Boolean),
          labels_confirmed: fields.get("labels_confirmed") === "on",
        },
      });
      onSaved(response.data.attempt, "Collection started. The bag and sample labels are recorded.");
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  async function finish(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setBusy(true);
    setError(null);
    try {
      const response = await api(`/attempts/${attempt.id}/collection/finish`, {
        method: "POST",
        body: {
          outcome,
          volume_ml: fields.get("volume_ml"),
          ...(outcome === "unsuccessful"
            ? { failure_reason: fields.get("failure_reason").trim() }
            : {}),
        },
      });
      onSaved(
        response.data.attempt,
        outcome === "successful"
          ? "Collection recorded and placed in quarantine. It is not available as stock."
          : "Unsuccessful collection recorded. No stock was created.",
      );
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="management-panel" aria-labelledby="collection-title">
      <h2 id="collection-title">Blood collection</h2>
      <FormError error={error} messageRef={message} />
      {attempt.status === "Eligible" && (
        <form className="data-form" onSubmit={start}>
          <p>Compare the donor, bag and sample labels before starting.</p>
          <label htmlFor="collection-donor-reference">Donor reference</label>
          <input
            id="collection-donor-reference"
            name="donor_reference"
            required
            maxLength={255}
            autoComplete="off"
            onChange={clearLabelConfirmation}
            onKeyDown={(event) => focusOnEnter(event, bagField)}
          />
          <label htmlFor="collection-bag-reference">Bag label</label>
          <input
            id="collection-bag-reference"
            name="bag_reference"
            ref={bagField}
            required
            maxLength={255}
            autoComplete="off"
            placeholder="Scan or type the bag label"
            onChange={clearLabelConfirmation}
            onKeyDown={(event) => focusOnEnter(event, sampleField)}
          />
          <label htmlFor="collection-samples">Sample labels</label>
          <textarea
            id="collection-samples"
            name="samples"
            ref={sampleField}
            required
            rows={3}
            aria-describedby="collection-scan-help"
            onChange={clearLabelConfirmation}
          />
          <p id="collection-scan-help" className="panel-note">
            Use a scanner set to send Enter after each scan, or type one sample label per line.
          </p>
          <label className="checkbox-row">
            <input
              name="labels_confirmed"
              type="checkbox"
              checked={labelsConfirmed}
              onChange={(event) => setLabelsConfirmed(event.target.checked)}
              required
            />
            I confirmed the donor, bag and sample labels match.
          </label>
          <div className="form-actions">
            <button className="button primary" disabled={busy}>
              {busy ? "Starting…" : "Start collection"}
            </button>
          </div>
        </form>
      )}
      {attempt.status === "Collecting" && (
        <form className="data-form" onSubmit={finish}>
          <p>Bag: {attempt.blood_unit?.bag_reference}</p>
          <p>
            Samples: {attempt.blood_unit?.samples
              ?.map((sample) => sample.sample_reference)
              .join(", ")}
          </p>
          <label htmlFor="collection-outcome">Outcome</label>
          <select
            id="collection-outcome"
            value={outcome}
            onChange={(event) => setOutcome(event.target.value)}
          >
            <option value="successful">Successful collection</option>
            <option value="unsuccessful">Unsuccessful collection</option>
          </select>
          <label htmlFor="collection-volume">Collected volume (mL)</label>
          {outcome === "successful" && (
            <p>
              {weightKg >= 50
                ? "Successful collection: 405–495 mL for donors weighing at least 50 kg."
                : weightKg >= 45
                  ? "Successful collection: 315–385 mL for donors weighing 45 to under 50 kg."
                  : "No whole-blood collection volume is configured below 45 kg."}
            </p>
          )}
          <input
            id="collection-volume"
            name="volume_ml"
            type="number"
            min={outcome === "successful" ? minimumVolume : "0"}
            max={outcome === "successful" ? maximumVolume : "99999999.9999"}
            step="0.0001"
            required
          />
          {outcome === "unsuccessful" && (
            <>
              <label htmlFor="collection-failure-reason">Reason</label>
              <input
                id="collection-failure-reason"
                name="failure_reason"
                required
                maxLength={255}
              />
            </>
          )}
          <div className="form-actions">
            <button className="button primary" disabled={busy}>
              {busy ? "Saving…" : "Save collection outcome"}
            </button>
          </div>
        </form>
      )}
      {attempt.blood_unit?.collection_status === "Successful" && (
        <p>Successful collection · {attempt.blood_unit.volume_ml} mL · Quarantined</p>
      )}
      {attempt.blood_unit?.collection_status === "Unsuccessful" && (
        <p>Unsuccessful collection · {attempt.blood_unit.collection_fail_reason}</p>
      )}
    </section>
  );
}
