import { useRef, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";
import DonorForm from "./DonorForm.jsx";

export default function Donors() {
  const [query, setQuery] = useState("");
  const [result, setResult] = useState(null);
  const [selected, setSelected] = useState(null);
  const [form, setForm] = useState(null);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const [confirmed, setConfirmed] = useState(false);
  const message = useRef(null);
  const navigate = useNavigate();

  function showError(failure) {
    setError(failure);
    requestAnimationFrame(() => message.current?.focus());
  }
  async function search(event, page = 1) {
    event?.preventDefault();
    setBusy(true);
    setError(null);
    setNotice("");
    setSelected(null);
    setForm(null);
    try {
      setResult(
        await api(`/donors?q=${encodeURIComponent(query)}&page=${page}`),
      );
    } catch (failure) {
      setResult(null);
      showError(failure);
    } finally {
      setBusy(false);
    }
  }
  async function viewDonor(id) {
    setBusy(true);
    setError(null);
    setConfirmed(false);
    try {
      setSelected((await api(`/donors/${id}`)).data);
    } catch (failure) {
      showError(failure);
    } finally {
      setBusy(false);
    }
  }
  async function saved(data) {
    const donor = data.donor || data;
    setForm(null);
    setNotice(
      data.existing
        ? "An existing profile was found. Confirm the donor’s identity before continuing."
        : "Donor profile saved.",
    );
    await viewDonor(donor.id);
  }
  async function registerAttempt() {
    if (!confirmed) return;
    setBusy(true);
    setError(null);
    try {
      const response = await api(`/donors/${selected.donor.id}/attempts`, {
        method: "POST",
      });
      navigate(`/attempts/${response.data.attempt.id}`, {
        state: {
          existing: response.data.existing,
          created: response.data.existing === false,
        },
      });
    } catch (failure) {
      showError(failure);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="workspace-page">
      <p className="eyebrow">Reception</p>
      <div className="management-heading">
        <h1>Donor profiles</h1>
        <Link className="button secondary" to="/attempts">
          Donation queues
        </Link>
      </div>
      <p className="page-intro">
        Find and confirm the donor before registering a visit. Identity and
        contact details are shared; visit history is limited to your bank.
      </p>
      <FormError error={error} messageRef={message} />
      {notice && (
        <p className="success-message" role="status">
          {notice}
        </p>
      )}
      <form className="donor-search data-form" onSubmit={search}>
        <label htmlFor="donor_search">Search donor profiles</label>
        <input
          id="donor_search"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          minLength={2}
          maxLength={255}
          required
          placeholder="Donor reference, national ID, name or phone"
        />
        <div className="form-actions">
          <button className="button primary" disabled={busy}>
            {busy ? "Searching…" : "Search"}
          </button>
          <button
            type="button"
            className="button secondary"
            onClick={() => {
              setForm("new");
              setSelected(null);
              setError(null);
              setNotice("");
            }}
          >
            Register donor
          </button>
        </div>
      </form>
      {busy && <p role="status">Loading donor details…</p>}
      {form && (
        <DonorForm
          key={form === "new" ? "new" : selected.donor.id}
          donor={form === "edit" ? selected.donor : null}
          onSaved={saved}
          onCancel={() => setForm(null)}
        />
      )}
      {!form && selected && (
        <section
          className="management-panel"
          aria-labelledby="selected-donor-heading"
        >
          <div className="management-heading">
            <h2 id="selected-donor-heading">{selected.donor.full_name}</h2>
            <button
              className="button secondary"
              onClick={() => setForm("edit")}
            >
              Edit donor profile
            </button>
          </div>
          <dl className="donor-details">
            <dt>Donor reference</dt>
            <dd>{selected.donor.donor_reference}</dd>
            <dt>Date of birth</dt>
            <dd>{selected.donor.date_of_birth}</dd>
            <dt>National ID</dt>
            <dd>{selected.donor.national_id || "Not provided"}</dd>
            <dt>Phone</dt>
            <dd>{selected.donor.phone}</dd>
            <dt>Address</dt>
            <dd>{selected.donor.address || "Not provided"}</dd>
          </dl>
          <label className="checkbox-label">
            <input
              type="checkbox"
              checked={confirmed}
              onChange={(event) => setConfirmed(event.target.checked)}
            />
            I have confirmed this donor’s identity
          </label>
          <div className="form-actions">
            <button
              className="button primary"
              onClick={registerAttempt}
              disabled={busy || !confirmed}
            >
              Register donation attempt
            </button>
          </div>
          <h3>Visit history at your bank</h3>
          {selected.attempts.length === 0 ? (
            <p className="panel-note">No previous visits at your bank.</p>
          ) : (
            <ul className="attempt-history">
              {selected.attempts.map((attempt) => (
                <li key={attempt.id}>
                  <Link to={`/attempts/${attempt.id}`}>
                    {attempt.donation_reference}
                  </Link>{" "}
                  · {attempt.status}
                </li>
              ))}
            </ul>
          )}
        </section>
      )}
      {!form && !selected && result && (
        <section aria-label="Donor search results">
          {result.data.length === 0 ? (
            <p className="empty-message">No matching donor profiles.</p>
          ) : (
            <>
              <p className="panel-note">
                {result.data.length > 1
                  ? "Several profiles match. Check the identity details and choose the correct donor."
                  : "Check the identity details before continuing."}
              </p>
              <div className="record-list">
                {result.data.map((donor) => (
                  <article className="record-card" key={donor.id}>
                    <h2>{donor.full_name}</h2>
                    <p>
                      {donor.donor_reference} · {donor.date_of_birth}
                    </p>
                    <p>{donor.phone}</p>
                    <button
                      className="button secondary"
                      onClick={() => viewDonor(donor.id)}
                    >
                      View donor{" "}
                      <span className="sr-only">{donor.full_name}</span>
                    </button>
                  </article>
                ))}
              </div>
            </>
          )}
          <div className="pagination">
            <button
              className="button secondary"
              disabled={busy || result.meta.page <= 1}
              onClick={() => search(null, result.meta.page - 1)}
            >
              Previous
            </button>
            <span>Page {result.meta.page}</span>
            <button
              className="button secondary"
              disabled={
                busy ||
                result.meta.page * result.meta.per_page >= result.meta.total
              }
              onClick={() => search(null, result.meta.page + 1)}
            >
              Next
            </button>
          </div>
        </section>
      )}
    </section>
  );
}
