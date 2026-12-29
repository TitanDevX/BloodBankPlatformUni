import { useRef, useState } from "react";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

export default function DonorForm({ donor, onSaved, onCancel }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const message = useRef(null);

  async function save(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setBusy(true);
    setError(null);
    try {
      const response = await api(donor ? `/donors/${donor.id}` : "/donors", {
        method: donor ? "PATCH" : "POST",
        body: {
          full_name: fields.get("full_name"),
          date_of_birth: fields.get("date_of_birth"),
          national_id: fields.get("national_id") || null,
          phone: fields.get("phone"),
          address: fields.get("address") || null,
        },
      });
      onSaved(response.data);
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="management-panel" aria-labelledby="donor-form-heading">
      <h2 id="donor-form-heading">
        {donor ? "Edit donor profile" : "Register donor"}
      </h2>
      <p className="panel-note">
        Confirm the person’s identity before saving. Similar names are not
        automatically merged.
      </p>
      <FormError error={error} messageRef={message} />
      <form className="data-form" onSubmit={save}>
        <label htmlFor="donor_full_name">Full name</label>
        <input
          id="donor_full_name"
          name="full_name"
          defaultValue={donor?.full_name || ""}
          maxLength={255}
          required
        />
        <label htmlFor="donor_birth_date">Date of birth</label>
        <input
          id="donor_birth_date"
          name="date_of_birth"
          type="date"
          defaultValue={donor?.date_of_birth || ""}
          required
        />
        <label htmlFor="donor_national_id">National ID{donor && " (optional)"}</label>
        <input
          id="donor_national_id"
          name="national_id"
          defaultValue={donor?.national_id || ""}
          maxLength={255}
          required={!donor}
        />
        <label htmlFor="donor_phone">Phone</label>
        <input
          id="donor_phone"
          name="phone"
          type="tel"
          defaultValue={donor?.phone || ""}
          maxLength={255}
          required
        />
        <label htmlFor="donor_address">Address{donor && " (optional)"}</label>
        <input
          id="donor_address"
          name="address"
          defaultValue={donor?.address || ""}
          maxLength={255}
          required={!donor}
        />
        <div className="form-actions">
          <button className="button primary" disabled={busy}>
            {busy ? "Saving…" : "Save donor"}
          </button>
          <button
            className="button secondary"
            type="button"
            onClick={onCancel}
            disabled={busy}
          >
            Cancel
          </button>
        </div>
      </form>
    </section>
  );
}
