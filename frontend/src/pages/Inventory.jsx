import { useEffect, useState } from "react";
import { api } from "../lib/api.js";

export default function Inventory() {
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    let cancelled = false;
    const params = new URLSearchParams(query);
    params.set("page", page);
    api(`/inventory/components?${params}`)
      .then((response) => { if (!cancelled) setResult(response); })
      .catch((failure) => { if (!cancelled) setError(failure.message); });
    return () => { cancelled = true; };
  }, [page, query, refresh]);

  function applyFilters(event) {
    event.preventDefault();
    const params = new URLSearchParams();
    for (const [field, value] of new FormData(event.currentTarget)) {
      if (value.trim()) params.set(field, value.trim());
    }
    setResult(null);
    setError("");
    setPage(1);
    setQuery(params.toString());
    setRefresh((count) => count + 1);
  }

  function changePage(next) {
    setResult(null);
    setError("");
    setPage(next);
  }

  return (
    <section className="workspace-page">
      <h1>Blood inventory</h1>
      <p>View component records for your bank and see which units can currently be allocated.</p>
      <form className="management-panel data-form" onSubmit={applyFilters}>
        <div className="form-row">
          <label>Component
            <select name="component_type">
              <option value="">All components</option>
              <option value="packed_red_cells">Packed red cells</option>
              <option value="platelets">Platelets</option>
              <option value="fresh_frozen_plasma">Fresh frozen plasma</option>
            </select>
          </label>
          <label>Component reference <input name="reference" maxLength={255} /></label>
        </div>
        <div className="form-row">
          <label>ABO group
            <select name="abo_group">
              <option value="">All groups</option>
              {["A", "B", "AB", "O"].map((group) => <option key={group}>{group}</option>)}
            </select>
          </label>
          <label>Rh factor
            <select name="rh_factor">
              <option value="">All Rh factors</option>
              <option value="+">Positive (+)</option>
              <option value="-">Negative (−)</option>
            </select>
          </label>
          <label>Availability
            <select name="availability">
              <option value="">All units</option>
              <option value="available">Available for allocation</option>
              <option value="unavailable">Unavailable for allocation</option>
            </select>
          </label>
        </div>
        <button className="button primary" type="submit">Apply filters</button>
      </form>
      {error && <p role="alert">{error}</p>}
      {!result && !error && <p role="status">Loading inventory…</p>}
      {result && (
        <>
          <p role="status">{result.meta.total} matching component records</p>
          <ul className="record-list">
            {result.data.map((item) => (
              <li className="management-panel" key={item.id}>
                <strong>{item.component_reference}</strong>
                <p>{item.component_type.replaceAll("_", " ")} · {item.abo_group ? `${item.abo_group}${item.rh_factor ?? ""}` : "Blood group pending"} · {Number(item.volume_ml)} mL</p>
                <p>Recorded status {item.status} · {item.allocatable ? "Available for allocation" : "Unavailable for allocation"}</p>
                <p>Expiry <time dateTime={item.expires_at}>{new Date(item.expires_at).toLocaleString()}</time></p>
              </li>
            ))}
          </ul>
          {page > 1 && <button type="button" onClick={() => changePage(page - 1)}>Previous page</button>}
          {page * result.meta.per_page < result.meta.total && <button type="button" onClick={() => changePage(page + 1)}>Next page</button>}
        </>
      )}
    </section>
  );
}
