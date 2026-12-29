# Blood Bank Platform frontend

React with straightforward page components, local state and a small HTTP helper. The app includes staff and organization screens, Phase5 donor intake, and Phase7 hospital request search/submission and bank request decisions. No form engine, state framework or client-side permission authority is introduced.

## Run

Start the full stack with [the root launcher](../README.md). To run the frontend separately with Laravel already running, use:

```sh
npm ci
npm run dev
```

Open http://127.0.0.1:5173. The Vite `/api` proxy uses Laravel8000; `API_PROXY_TARGET` can override it. No frontend database credentials or service token is needed. A built deployment needs history routing to index.html and the same-origin API proxy; Vite preview alone does not supply the API proxy.

## Demand forecast screen

Blood Bank Administrators can generate a 7-day or 30-day forecast for a component and ABO/Rh combination in **Saved forecasts**. The browser submits the selection to Laravel and polls for the saved result. The chart shows historical requested units and persisted daily estimates, with exact values in the accompanying lists. Historical reads remain available when the AI service is offline. See [forecast setup and data requirements](../ai/README.md).

## Code map

- `src/App.jsx`: public overview/previews, application navigation, session refresh and protected page gates.
- `src/pages/SignIn.jsx`: labeled login form, server denial, password reset after success.
- `src/pages/WorkspaceHome.jsx`: current assignment and explicit workspace choice.
- `src/pages/Organizations.jsx`: organization list and an explicit bank/hospital registration form.
- `src/pages/Staff.jsx`: scoped list, plain create/update forms and assignment-removal confirmation. Unchanged role assignments are not replaced during a name/email edit.
- `src/pages/FormError.jsx`: readable server field messages and error focus target.
- `src/pages/Donors.jsx` and `DonorForm.jsx`: shared identity/contact lookup and explicit forms, human identity confirmation and bank-scoped visit history. Same-ID profile reuse never skips identity confirmation.
- `src/pages/AttemptQueue.jsx` and `AttemptDetails.jsx`: bank queues, reference lookup and task detail; intake pages remount when the current assignment changes so data from the previous workspace is discarded.
- `src/pages/EligibilityForm.jsx`: explicit assessment fields and manual screener decision; no automatic clinical cutoffs. Deferral requires a reason; temporary/permanent date rules are checked by the server.
- `src/pages/VisitTicket.jsx`: scoped ticket fetch and deterministic Code128 SVG; browser printing does not mutate attempt state or establish physical print completion. Errors leave queue/reference fallback available.
- `src/pages/RequestWorkspace.jsx`: one plain request page with a search-first hospital form, hospital status list and bank worklist accept/reject actions; the server remains the authority for scope and matching.
- `src/lib/api.js`: relative JSON requests, HttpOnly session-cookie transport, CSRF bootstrap/header and safe transport failures. Passwords and sessions are never saved in localStorage/sessionStorage.

Navigation uses capabilities returned by the server. Laravel rechecks actual roles/current assignments on every request; hiding a link is not authorization. Workspace previews remain public descriptions without operational data. Revoked assignments stop working on the server immediately; sessions refresh on browser focus and after writes/context changes.

## Checks

```sh
npm run check
npm audit
```

Component checks mock HTTP and are not integration evidence. The independent browser/API suites own real-stack coverage and the original access/intake cases. Phase5 component checks cover human identity confirmation, multiple-match handling, exact-ID reuse, generic cross-bank conflict privacy, contact-only editing, no-ticket queue access, role-specific screening controls, eligibility/deferral payloads, actual barcode rendering and honest print/failure feedback. The initial Phase5 test-hook mistake (a returned mock treated as cleanup) is retained in frontend-check-initial.log; the corrected final check is frontend-check-confirmation.log. No HTTP mock result is presented as API/system execution.

Existing React19.3.1, Router7.18.5, Vite8.3.6 and Vitest5.1.0 versions are retained. Phase5 pins JsBarcode3.12.3 and updates the lockfile. [The official JsBarcode documentation](https://github.com/lindell/JsBarcode) defines the SVG/CODE128 API used here; no remote barcode service or donor data upload is involved. Verified Node26.10.0/npm11.19.1. Raw package lookup/install and component/build logs are under impl_docs/phase-5/evidence/frontend-*. Initial restricted registry/audit lookups failed with ENOTFOUND; normal network retries succeeded, final audit reports zero known vulnerabilities (not comprehensive security acceptance). A first formatting command used the repository-relative log path from the frontend working directory and exited before formatting; the corrected command used `../impl_docs/phase-5/evidence/` and succeeded. Failures were not application passes.

## Optional ticket behavior

Open a bank-scoped attempt, choose Prepare ticket, then Print ticket. The SVG encodes only that attempt's reference, with a readable reference printed alongside. A print dialog request is reported as a request, never as physical success. Browser APIs cannot reliably confirm paper output or a user cancelling the dialog; the page explicitly directs staff to check the printer. Simulated print exceptions are labeled in tests. Actual printer/scanner acceptance remains pending equipment and owner acceptance; the screening queue always works without either.

## NFR controls and limits

01-U loading/error/retry/responsive controls are implemented; approved browser/device/network budgets and measured qualification remain DEC07.01-P is a backend operation workload;01-F is not applicable because this phase adds no forecast jobs/reads.02-A/S use server capabilities/current assignment, no credential persistence and real session/CSRF transport; full security qualification remains unverified.03-I duplicate-submit prevention and cancellation UX accompany backend atomic writes; domain release/allocation/disposal/publication transactions are later scope.03-R backup/restore is backend/operations qualification, not proven by UI checks.04-A/U labels, native input validation, focusable errors, keyboard navigation and responsive forms have scoped assertions; full WCAG/manual screen-reader/representative-user/device acceptance still needs approved scope.05-M/T use readable separate pages, the lockfile, lint/build/component tests and independent integration/review.

All five overall NFRs remain Unverified. Scoped Phase4 access and Phase5 intake rules are owner-approved; no NFR target, clinical cutoff or later collection/laboratory/disposal workflow is approved by these frontend checks.
