import { useEffect, useRef, useState } from "react";
import { Link, useParams } from "react-router-dom";
import QrCode from "../components/QrCode.jsx";
import { qrDrawing } from "../lib/qr.js";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

export default function VisitTicket() {
  const { id } = useParams();
  const [ticket, setTicket] = useState(null);
  const [error, setError] = useState(null);
  const [printError, setPrintError] = useState("");
  const [notice, setNotice] = useState("");
  const [refresh, setRefresh] = useState(0);
  const message = useRef(null);
  useEffect(() => {
    let cancelled = false;
    setTicket(null);
    setError(null);
    api(`/attempts/${id}/ticket`)
      .then((body) => {
        if (cancelled) return;
        try {
          setTicket({ ...body.data, drawing: qrDrawing(body.data.donation_reference) });
        } catch {
          setTicket(body.data);
          setPrintError("The QR code could not be prepared. Use the visit reference or donation queue.");
        }
      })
      .catch((failure) => {
        if (!cancelled) setError(failure);
      });
    return () => {
      cancelled = true;
    };
  }, [id, refresh]);
  function printTicket() {
    setNotice("");
    setPrintError("");
    try {
      window.print();
      setNotice(
        "Print dialog requested. Check the printer for completion. You can continue from the queue if you cancel or printing fails.",
      );
    } catch {
      setPrintError(
        "Printing could not be started. The attempt is unchanged and remains available from the donation queue.",
      );
      requestAnimationFrame(() => message.current?.focus());
    }
  }
  return (
    <section className="workspace-page ticket-page">
      <div className="ticket-controls">
        <p className="eyebrow">Optional visit ticket</p>
        <h1>Donation visit ticket</h1>
        <p className="page-intro">
          Printing changes no visit or eligibility state. Screening is always
          available from the donation queue.
        </p>
        <Link className="text-button" to="/attempts">
          ← Donation queues
        </Link>
      </div>
      <FormError error={error} messageRef={message} />
      {error && (
        <button
          className="button secondary"
          onClick={() => setRefresh((value) => value + 1)}
        >
          Try again
        </button>
      )}
      {!ticket && !error && <p role="status">Preparing ticket…</p>}
      {printError && (
        <p
          className="form-message ticket-controls"
          role="alert"
          tabIndex={-1}
          ref={message}
        >
          {printError}
        </p>
      )}
      {notice && (
        <p className="success-message ticket-controls" role="status">
          {notice}
        </p>
      )}
      {ticket && (
        <>
          <article
            className="visit-ticket"
            aria-label="Printable donation visit ticket"
          >
            <p className="eyebrow">Blood Bank Platform</p>
            <h2>Donation visit</h2>
            <p>{ticket.bank_name}</p>
            <p className="ticket-donor-name">{ticket.donor_name}</p>
            <p>
              Attempt reference: <strong>{ticket.donation_reference}</strong>
            </p>
            {ticket.drawing && <QrCode drawing={ticket.drawing} label={`QR code for ${ticket.donation_reference}`} />}
            <p className="small-note">
              This ticket identifies the visit only. It is not an eligibility or
              collection decision.
            </p>
          </article>
          <div className="form-actions ticket-controls">
            <button
              className="button primary"
              onClick={printTicket}
              disabled={!ticket.drawing}
            >
              Print ticket
            </button>
            <Link className="button secondary" to={`/attempts/${id}`}>
              Back to attempt
            </Link>
          </div>
        </>
      )}
    </section>
  );
}
