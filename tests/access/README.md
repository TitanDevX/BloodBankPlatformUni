# Access verification

These tests use only the dedicated `blood_bank_foundation_test` MySQL schema. The CLI fixture bridge refuses other connections. It resets/seeds that disposable schema and creates explicit test-only accounts; it is never an application HTTP endpoint or an operational bootstrap mechanism.

The API must run with **APP_ENV=local**, **DB_DATABASE=blood_bank_foundation_test**, and artisan serve **--no-reload** so real CSRF enforcement applies. Do not use `APP_ENV=testing` for browser transport acceptance: Laravel deliberately bypasses CSRF for that environment. Keep fixture.php in testing mode for its database safety guard. Four PHP workers require --no-reload; two distinct network-administrator sessions are used for concurrent last-admin mutation checks.

After dependencies and local database are configured, the coordinator's `scripts/run-access-checks.py` starts isolated servers and runs the suite. If starting servers manually, use API port8004 and frontend5174 with API_PROXY_TARGET8004. Then:

```sh
npm --prefix tests/access ci
npm --prefix tests/access test
```

`ACCESS_FRONTEND_URL` changes the browser target. `ACCESS_EVIDENCE_DIR` changes JSON/HTML report destination (use an absolute path, or a path relative to tests/access). No retries are configured; keep every failed report before another run. `record-results.py REPORT OUTPUT --run RUN_ID` creates a 50-case execution register by reading observed JSON outcomes and original expectations without altering the workbook. It cannot turn an unexecuted test into Passed.

TC-006 uses the original case's explicitly simulated retrieval failure. TC-008 supplies an incompatible role at the client-request boundary and TC-014 substitutes a foreign assignment ID; both hit the real server and display its actual denial in the UI. These are disclosed adversarial input equivalents, not simulated successful backend responses. Native required-field validation covers the missing-name/address browser paths, with independent API422 assertions as well.

The supplemental tests cover real CSRF denial, removal followed by contact update without authority reinstatement, mobile overflow and concurrent DELETE/deactivation/role-replacement guards. Scoped correctness is separate from unapproved NFR targets, final system qualification and original cases outside Phase4.
