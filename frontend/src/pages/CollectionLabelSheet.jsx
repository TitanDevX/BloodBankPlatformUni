import { useEffect, useRef, useState } from "react";
import { Link, useParams } from "react-router-dom";
import QrCode from "../components/QrCode.jsx";
import { api } from "../lib/api.js";
import { qrDrawing } from "../lib/qr.js";
import FormError from "./FormError.jsx";

export default function CollectionLabelSheet() {
  const { id } = useParams();
  const [sampleCount, setSampleCount] = useState("4");
  const [previewCount, setPreviewCount] = useState("4");
  const [refresh, setRefresh] = useState(0);
  const [sheet, setSheet] = useState(null);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState("");
  const message = useRef(null);

  useEffect(() => {
    let cancelled = false;
    api(`/attempts/${id}/collection/labels?sample_count=${previewCount}`)
      .then(({ data }) => {
        if (cancelled) return;
        const labels = [
          { name: "Blood bag", reference: data.bag_reference },
          ...data.sample_references.map((reference, index) => ({ name: `Sample ${index + 1}`, reference })),
        ];
        setSheet({
          donationReference: data.donation_reference,
          labels: labels.map((label) => ({ ...label, drawing: qrDrawing(label.reference) })),
        });
      })
      .catch((failure) => {
        if (!cancelled) setError(failure);
      });
    return () => { cancelled = true; };
  }, [id, previewCount, refresh]);

  function prepare(event) {
    event.preventDefault();
    setSheet(null);
    setError(null);
    setNotice("");
    setPreviewCount(sampleCount);
    setRefresh((value) => value + 1);
  }

  function printLabels() {
    setError(null);
    setNotice("");
    try {
      window.print();
      setNotice("Print dialog requested. Check the printer for completion.");
    } catch {
      setError(new Error("Printing could not be started. You can try printing the same labels again."));
      requestAnimationFrame(() => message.current?.focus());
    }
  }

  const inputChanged = Number(sampleCount) !== Number(previewCount);

  return (
    <section className="workspace-page ticket-page">
      <div className="ticket-controls">
        <h1>Collection labels</h1>
        <Link className="text-button" to={`/attempts/${id}`}>← Back to attempt</Link>
        <form className="data-form collection-label-options" onSubmit={prepare}>
          <label htmlFor="sample-count">Number of sample labels</label>
          <input id="sample-count" type="number" min="1" max="99" required value={sampleCount} onChange={(event) => setSampleCount(event.target.value)} />
          <div className="form-actions">
            <button type="submit" className="button secondary">Prepare labels</button>
            <button type="button" className="button primary" disabled={!sheet || inputChanged} onClick={printLabels}>Print labels</button>
          </div>
        </form>
        <FormError error={error} messageRef={message} />
        {notice && <p className="success-message" role="status">{notice}</p>}
        {!sheet && !error && <p role="status">Preparing labels…</p>}
      </div>
      {sheet && !inputChanged && (
        <div className="collection-label-sheet" aria-label="Printable collection labels">
          {sheet.labels.map(({ name, reference, drawing }) => (
            <article className="collection-print-label" key={reference}>
              <QrCode drawing={drawing} label={`QR code for ${reference}`} />
              <div>
                <h2>{name}</h2>
                <p>{sheet.donationReference}</p>
                <p><strong>{reference}</strong></p>
              </div>
            </article>
          ))}
        </div>
      )}
    </section>
  );
}
