import { useCallback, useEffect, useRef, useState } from "react";
import {
  Link,
  Navigate,
  NavLink,
  Route,
  Routes,
  useLocation,
} from "react-router-dom";
import { api, sessionData } from "./lib/api.js";
import SignIn from "./pages/SignIn.jsx";
import WorkspaceHome from "./pages/WorkspaceHome.jsx";
import Organizations from "./pages/Organizations.jsx";
import Staff from "./pages/Staff.jsx";
import Donors from "./pages/Donors.jsx";
import AttemptQueue from "./pages/AttemptQueue.jsx";
import AttemptDetails from "./pages/AttemptDetails.jsx";
import VisitTicket from "./pages/VisitTicket.jsx";
import CollectionLabelSheet from "./pages/CollectionLabelSheet.jsx";
import RequestWorkspace from "./pages/RequestWorkspace.jsx";
import ExpiryNotices from "./pages/ExpiryNotices.jsx";
import SavedForecasts from "./pages/SavedForecasts.jsx";
import Inventory from "./pages/Inventory.jsx";

function Brand() {
  return (
    <Link className="brand" to="/" aria-label="Blood Bank Platform home">
      <span className="brand-icon" aria-hidden="true">
        ✚
      </span>
      <span>
        Blood Bank<span className="brand-secondary">Platform</span>
      </span>
    </Link>
  );
}

function NotFound() {
  return (
    <section className="workspace-page">
      <p className="eyebrow">Page not found</p>
      <h1>Let’s get you back.</h1>
      <p className="page-intro">
        Check the address or return to the home page.
      </p>
      <Link className="button primary" to="/">
        Return home
      </Link>
    </section>
  );
}

function ProtectedPage({
  session,
  sessionError,
  onRetry,
  permission,
  children,
}) {
  if (sessionError)
    return (
      <section className="workspace-page">
        <h1>Connection unavailable</h1>
        <p className="page-intro">
          We could not check your current access. Please try again.
        </p>
        <button className="button secondary" onClick={onRetry}>
          Try again
        </button>
      </section>
    );
  if (session === undefined)
    return (
      <p className="workspace-page" role="status">
        Checking your session…
      </p>
    );
  if (!session) return <Navigate to="/sign-in" replace />;
  if (permission && !session.permissions.includes(permission))
    return (
      <section className="workspace-page">
        <h1>Access not available</h1>
        <p className="page-intro">
          This action is not available in your current workspace.
        </p>
        <Link className="button secondary" to="/workspace">
          Your workspace
        </Link>
      </section>
    );
  return children;
}

export default function App() {
  const [session, setSession] = useState(undefined);
  const [sessionError, setSessionError] = useState(false);
  const [logoutError, setLogoutError] = useState("");
  const [loggingOut, setLoggingOut] = useState(false);
  const refreshSession = useCallback(async () => {
    try {
      const result = await api("/session");
      setSession(sessionData(result));
      setSessionError(false);
    } catch (failure) {
      if (failure.status === 401) {
        setSession(null);
        setSessionError(false);
      } else setSessionError(true);
    }
  }, []);
  useEffect(() => {
    refreshSession();
    window.addEventListener("focus", refreshSession);
    return () => window.removeEventListener("focus", refreshSession);
  }, [refreshSession]);
  async function logout() {
    setLoggingOut(true);
    setLogoutError("");
    try {
      await api("/logout", { method: "POST" });
      setSession(null);
    } catch (failure) {
      setLogoutError(failure.message);
    } finally {
      setLoggingOut(false);
    }
  }
  function signedIn(nextSession) {
    setSession(nextSession);
    setSessionError(false);
  }
  const location = useLocation();
  const previousPath = useRef(location.pathname);
  useEffect(() => {
    const pageTitles = {
      "/": "Blood Bank Platform",
      "/sign-in": "Staff sign-in",
      "/workspace": "Your workspace",
      "/staff": "Staff accounts",
      "/organizations": "Organizations",
      "/donors": "Donor profiles",
      "/attempts": "Donation queues",
      "/hospital/requests": "Hospital requests",
      "/bank/requests": "Hospital requests",
      "/bank/inventory": "Inventory",
      "/bank/expiry-notices": "Expiry notices",
      "/bank/forecasts": "Saved forecasts",
    };
    document.title = `${pageTitles[location.pathname] || "Staff portal"} · Blood Bank Platform`;
    if (previousPath.current !== location.pathname)
      document.getElementById("main")?.focus();
    previousPath.current = location.pathname;
  }, [location.pathname]);
  return (
    <>
      <a className="skip-link" href="#main">
        Skip to content
      </a>
      <header className="site-header">
        <div className="header-inner">
          <Brand />
          {session ? (
            <button className="button secondary" onClick={logout} disabled={loggingOut}>
              {loggingOut ? "Signing out…" : "Sign out"}
            </button>
          ) : (
            <NavLink className="signin-link" to="/sign-in">Staff sign-in</NavLink>
          )}
        </div>
      </header>
      <div className={session ? "staff-layout" : undefined}>
        {session && (
          <nav className="staff-sidebar" aria-label="Staff navigation">
            {session.permissions.includes("organizations.manage") && (
              <NavLink to="/organizations">Organizations</NavLink>
            )}
            {session.permissions.includes("staff.view") && (
              <NavLink to="/staff">Staff</NavLink>
            )}
            {session.permissions.includes("donors.manage") && (
              <NavLink to="/donors">Donors</NavLink>
            )}
            {session.permissions.includes("attempts.view") && (
              <NavLink to="/attempts">Donation queues</NavLink>
            )}
            {session.permissions.includes("requests.submit") && (
              <NavLink to="/hospital/requests">Requests</NavLink>
            )}
            {session.permissions.includes("forecasts.view") && (
              <NavLink to="/bank/forecasts">Saved forecasts</NavLink>
            )}
            {session.permissions.includes("inventory.view") && (
              <NavLink to="/bank/inventory">Inventory</NavLink>
            )}
            {session.permissions.includes("inventory.expiry.view") && (
              <NavLink to="/bank/expiry-notices">Expiry notices</NavLink>
            )}
            {session.permissions.includes("requests.bank") && (
              <NavLink to="/bank/requests">Hospital requests</NavLink>
            )}
          </nav>
        )}
      <main id="main" tabIndex={-1}>
        {logoutError && (
          <p className="form-message" role="alert">
            {logoutError}
          </p>
        )}
        <Routes>
          <Route
            path="/donors"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="donors.manage"
              >
                <Donors key={session?.active_assignment_id} />
              </ProtectedPage>
            }
          />
          <Route
            path="/attempts"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="attempts.view"
              >
                <AttemptQueue key={session?.active_assignment_id} session={session} />
              </ProtectedPage>
            }
          />
          <Route
            path="/attempts/:id"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="attempts.view"
              >
                <AttemptDetails
                  key={`${session?.active_assignment_id}-${location.pathname}`}
                  session={session}
                />
              </ProtectedPage>
            }
          />
          <Route
            path="/attempts/:id/ticket"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="tickets.view"
              >
                <VisitTicket
                  key={`${session?.active_assignment_id}-${location.pathname}`}
                />
              </ProtectedPage>
            }
          />
          <Route
            path="/attempts/:id/collection/labels"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="screening.manage"
              >
                <CollectionLabelSheet key={`${session?.active_assignment_id}-${location.pathname}`} />
              </ProtectedPage>
            }
          />
          <Route path="/" element={<Navigate replace to={session ? "/workspace" : "/sign-in"} />} />
          <Route
            path="/sign-in"
            element={<SignIn session={session} onSession={signedIn} />}
          />
          <Route
            path="/workspace"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
              >
                <WorkspaceHome session={session} onSession={signedIn} />
              </ProtectedPage>
            }
          />
          <Route
            path="/organizations"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="organizations.manage"
              >
                <Organizations />
              </ProtectedPage>
            }
          />
          <Route
            path="/staff"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="staff.view"
              >
                <Staff session={session} onRefreshSession={refreshSession} />
              </ProtectedPage>
            }
          />
          <Route
            path="/hospital/requests"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="requests.submit"
              >
                <RequestWorkspace key={session?.active_assignment_id} />
              </ProtectedPage>
            }
          />
          <Route
            path="/bank/requests"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="requests.bank"
              >
                <RequestWorkspace bank key={session?.active_assignment_id} />
              </ProtectedPage>
            }
          />
          <Route
            path="/bank/expiry-notices"
            element={
              <ProtectedPage
                session={session}
                sessionError={sessionError}
                onRetry={refreshSession}
                permission="inventory.expiry.view"
              >
                <ExpiryNotices key={session?.active_assignment_id} />
              </ProtectedPage>
            }
          />
          <Route
            path="/bank/forecasts"
            element={
              <ProtectedPage session={session} sessionError={sessionError} onRetry={refreshSession} permission="forecasts.view">
                <SavedForecasts key={session?.active_assignment_id} canGenerate={session?.permissions?.includes("forecasts.generate")} />
              </ProtectedPage>
            }
          />
          <Route
            path="/bank/inventory"
            element={
              <ProtectedPage session={session} sessionError={sessionError} onRetry={refreshSession} permission="inventory.view">
                <Inventory key={session?.active_assignment_id} />
              </ProtectedPage>
            }
          />
          <Route path="*" element={<NotFound />} />
        </Routes>
      </main>
      </div>
      <footer className="site-footer">
        <Brand />
        <p>Built around people. Connected through care.</p>
      </footer>
    </>
  );
}
