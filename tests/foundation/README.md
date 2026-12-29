# Independent foundation checks

These are Phase 2 infrastructure checks, separate from the original 50 system cases. No fixture contains real donor/patient information. No test grants roles, submits clinical records or mutates stock. All five NFRs remain Unverified pending their applicable approved targets and broader qualification.

Start the three new applications using the Phase 2 setup instructions, then run from the repository root:

```sh
python3 tests/foundation/http_smoke.py
npm --prefix tests/foundation ci
cd tests/foundation
npx playwright install chromium
npm test
```

Set `FRONTEND_URL` for a nondefault browser base URL. The HTTP script accepts `--api`, `--frontend` and `--forecast`; defaults are 8000, 5173 and 8900 on `127.0.0.1`. It emits JSON observations and nonzero exit status on failure. Save stdout under a new evidence run ID. The browser runner has zero automatic retries, retains failure screenshots/traces and produces an HTML report. Preserve failed reports before another run, or set unique Playwright output/reporter directories for each run.

Failure isolation uses a **separate Laravel instance/configuration**: an unreachable forecast URL for `--scenario forecast-down` or an invalid database endpoint for `--scenario database-down`. Select its URL using `--api`. The script never stops shared services or changes credentials. It verifies a safe 503 and that the unrelated dependency path remains available. These fault scenarios are deliberately injected; report them as such.

Browser tests 01/04/05/06 use real HTTP. Tests 02 and the initial part of 03 simulate transport delay/failure through browser interception; they establish UI loading/error behavior, not real service-outage handling. Recovery in 03 uses the real backend. Keyboard assertions are a limited automated focus check, not WCAG certification or screen-reader acceptance.

Version guidance: official [Playwright installation](https://playwright.dev/docs/intro) and [assertions](https://playwright.dev/docs/test-assertions) were consulted. Browser/profile approval is still DEC-07/09. A single local Chromium run does not prove cross-browser or production performance.
