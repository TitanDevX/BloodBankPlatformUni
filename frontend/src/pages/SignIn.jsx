import { useRef, useState } from "react";
import { Navigate, useNavigate } from "react-router-dom";
import { api, sessionData } from "../lib/api.js";

export default function SignIn({ session, onSession }) {
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [accounts, setAccounts] = useState([]);
  const [accountsLoading, setAccountsLoading] = useState(false);
  const [pickerError, setPickerError] = useState("");
  const [pickerOpen, setPickerOpen] = useState(false);
  const [selectedAccount, setSelectedAccount] = useState("");
  const message = useRef(null);
  const navigate = useNavigate();
  if (session) return <Navigate to="/workspace" replace />;

  async function switchAccount() {
    setBusy(true);
    setPickerError("");
    try {
      const body = await api(`/local-accounts/${selectedAccount}`, { method: "POST" });
      onSession(sessionData(body));
      navigate("/workspace");
    } catch (failure) {
      setPickerError(failure.message);
    } finally { setBusy(false); }
  }

  async function toggleAccountPicker() {
    const opening = !pickerOpen;
    setPickerOpen(opening);
    if (!opening || accountsLoading) return;

    setAccountsLoading(true);
    setPickerError("");
    setAccounts([]);
    setSelectedAccount("");
    try {
      const body = await api("/local-accounts");
      setAccounts(Array.isArray(body.data) ? body.data : []);
    } catch (failure) {
      setPickerError(failure.status === 409
        ? failure.message
        : "Local demo accounts are unavailable. Check local setup and try again.");
    } finally {
      setAccountsLoading(false);
    }
  }

  async function submit(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const fields = new FormData(form);
    setError("");
    setBusy(true);
    try {
      const result = await api("/login", {
        method: "POST",
        body: { email: fields.get("email"), password: fields.get("password") },
      });
      form.reset();
      onSession(sessionData(result));
      navigate("/workspace");
    } catch (failure) {
      setError(failure.message);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="signin-layout">
      <div>
        <p className="eyebrow">Staff access</p>
        <h1>Welcome back.</h1>
        <p className="page-intro">
          Sign in with your staff account. Your available work follows your
          current organization assignment.
        </p>
        <div className="quiet-callout">
          <h2>One account, the right workspace</h2>
          <p>
            If you work in more than one role or organization, choose your
            workspace after signing in. Contact your administrator if you need
            access.
          </p>
        </div>
      </div>
      <form className="signin-card" onSubmit={submit}>
        <h2>Staff sign-in</h2>
        <p className="small-note">
          Use the account provided by your administrator.
        </p>
        <label htmlFor="email">Work email</label>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="username"
          required
        />
        <label htmlFor="password">Password</label>
        <input
          id="password"
          name="password"
          type="password"
          autoComplete="current-password"
          required
        />
        <button className="button primary" disabled={busy}>
          {busy ? "Signing in…" : "Sign in"}
          <span aria-hidden="true">→</span>
        </button>
        {error && (
          <p className="form-message" role="alert" tabIndex={-1} ref={message}>
            {error}
          </p>
        )}
        {import.meta.env.DEV && (
          <div className="quiet-callout">
            <button type="button" className="button secondary" aria-expanded={pickerOpen}
              onClick={toggleAccountPicker}>Switch account</button>
            {pickerOpen && <div>
              <p className="small-note">Local demo accounts</p>
              {pickerError && <p className="form-message" role="alert">{pickerError}</p>}
              {!pickerError && accounts.length === 0 && !accountsLoading && <p className="small-note">No local demo accounts are available.</p>}
              <label htmlFor="demo-account">Choose account</label>
              <select id="demo-account" value={selectedAccount} disabled={accountsLoading || accounts.length === 0} onChange={(event) => setSelectedAccount(event.target.value)}>
                <option value="">{accountsLoading ? "Loading accounts…" : "Select an account"}</option>
                {accounts.map((account) => <option key={account.actor} value={account.actor}>{account.name}</option>)}
              </select>
              <button type="button" className="button primary" disabled={busy || accountsLoading || !selectedAccount} onClick={switchAccount}>
                {accountsLoading ? "Loading…" : busy ? "Opening…" : "Open account"}
              </button>
            </div>}
          </div>
        )}
        <p className="small-note">There is no public donor portal.</p>
      </form>
    </section>
  );
}
