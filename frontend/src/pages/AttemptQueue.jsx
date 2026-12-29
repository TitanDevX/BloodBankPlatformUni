import { useEffect, useRef, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

export default function AttemptQueue({ session }) {
  const [queue, setQueue] = useState(() =>
    session?.permissions.includes("screening.manage") ? "screening"
      : session?.permissions.includes("collection.manage") ? "collection"
        : session?.permissions.includes("processing.manage") ? "processing" : "laboratory",
  );
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [error, setError] = useState(null);
  const [refresh, setRefresh] = useState(0);
  const [lookingUp, setLookingUp] = useState(false);
  const message = useRef(null);
  const navigate = useNavigate();
  useEffect(() => {
    let cancelled = false;
    setResult(null);
    setError(null);
    api(`/attempts?queue=${queue}&page=${page}`)
      .then((body) => {
        if (!cancelled) setResult(body);
      })
      .catch((failure) => {
        if (!cancelled) setError(failure);
      });
    return () => {
      cancelled = true;
    };
  }, [queue, page, refresh]);
  async function lookup(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setLookingUp(true);
    setError(null);
    try {
      const body = await api(
        `/attempts/reference/${encodeURIComponent(fields.get("reference").trim())}`,
      );
      navigate(`/attempts/${body.data.attempt.id}`);
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setLookingUp(false);
    }
  }
  function changeQueue(value) {
    setQueue(value);
    setPage(1);
  }
  return (
    <section className="workspace-page">
      <p className="eyebrow">Donation intake</p>
      <h1>Donation queues</h1>
      <p className="page-intro">
        Open visits at your bank directly from the queue. A printed ticket or
        scanner is never required.
      </p>
      <div className="page-tabs" aria-label="Donation queue">
        {session?.permissions.includes("screening.manage") && <button className={`button ${queue === "screening" ? "primary" : "secondary"}`} onClick={() => changeQueue("screening")}>Screening queue</button>}
        {session?.permissions.includes("collection.manage") && <button className={`button ${queue === "collection" ? "primary" : "secondary"}`} onClick={() => changeQueue("collection")}>Collection queue</button>}
        {session?.permissions.includes("processing.manage") && <button className={`button ${queue === "processing" ? "primary" : "secondary"}`} onClick={() => changeQueue("processing")}>Processing queue</button>}
        {(session?.permissions.includes("laboratory.record") || session?.permissions.includes("laboratory.finalize")) && <button className={`button ${queue === "laboratory" ? "primary" : "secondary"}`} onClick={() => changeQueue("laboratory")}>Laboratory queue</button>}
      </div>
      <FormError error={error} messageRef={message} />
      <form className="data-form reference-lookup" onSubmit={lookup}>
        <label htmlFor="attempt_reference">Attempt reference</label>
        <input
          id="attempt_reference"
          name="reference"
          maxLength={255}
          required
          placeholder="Scan or type the visit reference"
        />
        <div className="form-actions">
          <button className="button secondary" disabled={lookingUp}>
            {lookingUp ? "Finding…" : "Find attempt"}
          </button>
        </div>
      </form>
      {!result && !error && <p role="status">Loading queue…</p>}
      {error && (
        <button
          className="button secondary"
          onClick={() => setRefresh((value) => value + 1)}
        >
          Reload queue
        </button>
      )}
      {result && (
        <>
          <h2 className="queue-title">
            {queue === "screening"
              ? "Awaiting screening"
              : queue === "collection" ? "Eligible for collection"
                : queue === "processing" ? "Ready for separation" : "Ready for laboratory screening"}
          </h2>
          {result.data.length === 0 ? (
            <p className="empty-message">No visits in this queue.</p>
          ) : (
            <div className="record-list">
              {result.data.map((attempt) => (
                <article className="record-card" key={attempt.id}>
                  <h3>{attempt.donor.full_name}</h3>
                  <p>
                    {attempt.donation_reference} · {attempt.status}
                  </p>
                  <p>Date of birth: {attempt.donor.date_of_birth}</p>
                  <Link
                    className="button secondary"
                    to={`/attempts/${attempt.id}`}
                  >
                    Open attempt{" "}
                    <span className="sr-only">
                      {attempt.donation_reference}
                    </span>
                  </Link>
                </article>
              ))}
            </div>
          )}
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
        </>
      )}
    </section>
  );
}
