import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

export default function Organizations() {
  const [kind, setKind] = useState("blood-banks");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const [refresh, setRefresh] = useState(0);
  const message = useRef(null);
  const isBank = kind === "blood-banks";

  useEffect(() => {
    let cancelled = false;
    setResult(null);
    setError(null);
    api(`/${kind}?page=${page}`)
      .then((body) => {
        if (!cancelled) setResult(body);
      })
      .catch((failure) => {
        if (!cancelled) setError(failure);
      });
    return () => {
      cancelled = true;
    };
  }, [kind, page, refresh]);

  function switchList(nextKind) {
    setKind(nextKind);
    setPage(1);
    setNotice("");
  }

  async function register(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const fields = new FormData(form);
    setBusy(true);
    setError(null);
    setNotice("");
    try {
      await api(`/${kind}`, {
        method: "POST",
        body: {
          display_name: fields.get("display_name"),
          address: fields.get("address"),
          latitude: Number(fields.get("latitude")),
          longitude: Number(fields.get("longitude")),
          contact_phone: fields.get("contact_phone") || null,
          contact_email: fields.get("contact_email") || null,
        },
      });
      form.reset();
      setPage(1);
      setRefresh((value) => value + 1);
      setNotice(
        isBank
          ? "Blood bank registered. No staff account was created."
          : "Hospital registered. Registration does not grant staff access.",
      );
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="workspace-page">
      <p className="eyebrow">Network administration</p>
      <h1>Blood banks & hospitals</h1>
      <p className="page-intro">
        Register an organization, then manage its staff separately.
      </p>
      <div className="page-tabs" aria-label="Organization type">
        <button
          className={`button ${isBank ? "primary" : "secondary"}`}
          onClick={() => switchList("blood-banks")}
          aria-pressed={isBank}
        >
          Blood banks
        </button>
        <button
          className={`button ${!isBank ? "primary" : "secondary"}`}
          onClick={() => switchList("hospitals")}
          aria-pressed={!isBank}
        >
          Hospitals
        </button>
      </div>
      <FormError error={error} messageRef={message} />
      {notice && (
        <p className="success-message" role="status">
          {notice}
        </p>
      )}
      <div className="management-grid">
        <div className="management-panel">
          <h2>{isBank ? "Blood banks" : "Hospitals"}</h2>
          {!result && !error && (
            <p role="status" className="panel-note">
              Loading organizations…
            </p>
          )}
          {!result && error && (
            <button
              className="button secondary"
              onClick={() => setRefresh((value) => value + 1)}
            >
              Try again
            </button>
          )}
          {result?.data.length === 0 && (
            <p className="panel-note">No organizations registered yet.</p>
          )}
          <div className="record-list">
            {result?.data.map((organization) => (
              <article className="record-card" key={organization.id}>
                <h3>{organization.display_name}</h3>
                <p>{organization.address}</p>
                <p className="small-note">
                  {organization.latitude}, {organization.longitude}
                </p>
                {organization.contact_email && (
                  <p className="small-note">{organization.contact_email}</p>
                )}
                {organization.contact_phone && (
                  <p className="small-note">{organization.contact_phone}</p>
                )}
              </article>
            ))}
          </div>
          {result && (
            <div className="pagination">
              <button
                className="button secondary"
                disabled={page <= 1}
                onClick={() => setPage(page - 1)}
              >
                Previous
              </button>
              <span>Page {page}</span>
              <button
                className="button secondary"
                disabled={page * result.meta.per_page >= result.meta.total}
                onClick={() => setPage(page + 1)}
              >
                Next
              </button>
            </div>
          )}
        </div>
        <form
          className="management-panel data-form"
          onSubmit={register}
          key={kind}
        >
          <h2>{isBank ? "Register blood bank" : "Register hospital"}</h2>
          <label htmlFor="display_name">
            {isBank ? "Bank name" : "Hospital name"}
          </label>
          <input
            id="display_name"
            name="display_name"
            required
            maxLength={255}
          />
          <label htmlFor="address">Address</label>
          <input id="address" name="address" required maxLength={255} />
          <div className="form-row">
            <div>
              <label htmlFor="latitude">Latitude</label>
              <input
                id="latitude"
                name="latitude"
                type="number"
                step="any"
                min="-90"
                max="90"
                required
              />
            </div>
            <div>
              <label htmlFor="longitude">Longitude</label>
              <input
                id="longitude"
                name="longitude"
                type="number"
                step="any"
                min="-180"
                max="180"
                required
              />
            </div>
          </div>
          <label htmlFor="contact_phone">Contact phone (optional)</label>
          <input
            id="contact_phone"
            name="contact_phone"
            type="tel"
            maxLength={255}
          />
          <label htmlFor="contact_email">Contact email (optional)</label>
          <input
            id="contact_email"
            name="contact_email"
            type="email"
            maxLength={255}
          />
          <div className="form-actions">
            <button className="button primary" disabled={busy}>
              {busy
                ? "Registering…"
                : isBank
                  ? "Register blood bank"
                  : "Register hospital"}
            </button>
            <button className="button secondary" type="reset" disabled={busy}>
              Clear form
            </button>
          </div>
        </form>
      </div>
    </section>
  );
}
