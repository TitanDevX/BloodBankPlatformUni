import { useRef, useState } from "react";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

const profiles = {
  packed_red_cells: [
    ["red_cells_35d", "35 days · no additive solution"],
    ["red_cells_sagm_42d", "42 days · SAGM additive solution"],
  ],
  platelets: [["platelets_5d", "5 days · standard platelet bag"]],
  fresh_frozen_plasma: [["fresh_frozen_plasma_1y", "1 year · frozen plasma"]],
};

function newComponent() {
  return { component_reference: "", component_type: "packed_red_cells", volume_ml: "", expiry_profile: "red_cells_35d", processing_decision: "accepted" };
}

export default function ProcessingControls({ attempt, onSaved }) {
  const [outcome, setOutcome] = useState("successful");
  const [components, setComponents] = useState([newComponent()]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const message = useRef(null);

  function changeComponent(index, key, value) {
    setComponents((current) => current.map((item, itemIndex) => {
      if (itemIndex !== index) return item;
      const next = { ...item, [key]: value };
      if (key === "component_type") next.expiry_profile = profiles[value][0][0];
      return next;
    }));
  }

  async function submit(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setBusy(true);
    setError(null);
    try {
      const body = {
        bag_reference: fields.get("bag_reference").trim(),
        outcome,
        ...(outcome === "successful" ? { components } : { failure_reason: fields.get("failure_reason").trim() }),
      };
      const result = await api(`/attempts/${attempt.id}/processing`, { method: "POST", body });
      onSaved(result.data.attempt, outcome === "successful" ? "Components recorded in quarantine until laboratory clearance." : "Unsuccessful separation recorded. No components were created.");
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="management-panel" aria-labelledby="processing-title">
      <h2 id="processing-title">Separate blood components</h2>
      <FormError error={error} messageRef={message} />
      <form className="data-form" onSubmit={submit}>
        <label htmlFor="processing-bag">Confirm bag label</label>
        <input id="processing-bag" name="bag_reference" required maxLength={255} />
        <label htmlFor="separation-outcome">Separation outcome</label>
        <select id="separation-outcome" value={outcome} onChange={(event) => setOutcome(event.target.value)}>
          <option value="successful">Successful</option>
          <option value="unsuccessful">Unsuccessful</option>
        </select>
        {outcome === "successful" ? (
          <>
            {components.map((component, index) => (
              <fieldset className="management-panel" key={index}>
                <legend>Component {index + 1}</legend>
                <label htmlFor={`component-reference-${index}`}>Component label</label>
                <input id={`component-reference-${index}`} value={component.component_reference} onChange={(event) => changeComponent(index, "component_reference", event.target.value)} required maxLength={255} />
                <label htmlFor={`component-type-${index}`}>Component type</label>
                <select id={`component-type-${index}`} value={component.component_type} onChange={(event) => changeComponent(index, "component_type", event.target.value)}>
                  <option value="packed_red_cells">Packed red cells</option>
                  <option value="platelets">Platelets</option>
                  <option value="fresh_frozen_plasma">Fresh frozen plasma</option>
                </select>
                <label htmlFor={`component-volume-${index}`}>Measured volume (mL)</label>
                <input id={`component-volume-${index}`} type="number" min="0.0001" max="99999999.9999" step="0.0001" value={component.volume_ml} onChange={(event) => changeComponent(index, "volume_ml", event.target.value)} required />
                {profiles[component.component_type].length > 1 && (
                  <>
                    <label htmlFor={`expiry-profile-${index}`}>Red cell storage profile</label>
                    <select id={`expiry-profile-${index}`} value={component.expiry_profile} onChange={(event) => changeComponent(index, "expiry_profile", event.target.value)}>
                      {profiles[component.component_type].map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </select>
                  </>
                )}
                <label htmlFor={`processing-decision-${index}`}>Component decision</label>
                <select id={`processing-decision-${index}`} value={component.processing_decision} onChange={(event) => changeComponent(index, "processing_decision", event.target.value)}>
                  <option value="accepted">Accepted</option>
                  <option value="rejected">Rejected</option>
                </select>
                {components.length > 1 && <button className="text-button" type="button" onClick={() => setComponents((current) => current.filter((_, i) => i !== index))}>Remove component</button>}
              </fieldset>
            ))}
            <button className="button secondary" type="button" onClick={() => setComponents((current) => [...current, newComponent()])}>Add another component</button>
            <p className="panel-note">Record the measured volume. Expiry is calculated from collection date using the selected storage profile.</p>
          </>
        ) : (
          <>
            <label htmlFor="separation-failure">Reason</label>
            <input id="separation-failure" name="failure_reason" required maxLength={255} />
          </>
        )}
        <div className="form-actions"><button className="button primary" disabled={busy}>{busy ? "Saving…" : "Save separation"}</button></div>
      </form>
    </section>
  );
}
