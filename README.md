# Blood Bank Platform

The platform includes access, donor intake, collection and laboratory release, hospital requests, expiry/disposal and saved forecast retrieval. Qualification remains open. Forecast generation depends on trustworthy complete history and the external model service.

## Start with MAMP

One-time setup on macOS:

1. Start MAMP and check its MySQL port. The project's default is `8889`.
2. Create the `blood_bank_foundation` database in MAMP's phpMyAdmin and grant your local application user access. If you're moving a populated database from the old project-local MySQL instance, export it there and import it into MAMP before continuing. A new empty schema starts with no accounts or request history.
3. Copy `backend/.env.example` to `backend/.env` if you do not already have it. Set `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, the MAMP port, and your database name, user and password. Leave `DB_SOCKET` unset for TCP. Keep your existing `APP_KEY` when moving an existing installation.
4. Install project dependencies from the repository root:

   ```sh
   composer --working-dir=backend install
   npm --prefix frontend ci
   python3.11 -m venv ai/.venv
   ai/.venv/bin/python -m pip install -r ai/requirements.txt
   ```

Use PHP 8.3+ with `pdo_mysql` and `pcntl`, Node 22.12+ and Python 3.11. The [AI README](ai/README.md) includes the macOS XGBoost runtime prerequisite.

Double-click **start.command** in Finder or run:

```sh
./start.command
```

The launcher runs pending MySQL migrations, starts Laravel, the forecast queue worker, FastAPI and React, and uses loopback addresses. Open the frontend URL printed in the terminal. Press **Ctrl+C** in the launcher terminal to stop the project. MAMP keeps running. The defaults are frontend `5173`, backend `8000`, and AI `8900`. The launcher automatically tries through `5183` if the default frontend port is busy. Set `FRONTEND_PORT`, `BACKEND_PORT`, or `FORECAST_PORT` to choose a specific port.

For a fresh local installation, create a Network Administrator with `php backend/artisan access:bootstrap --email=YOUR_EMAIL --name="YOUR_NAME"` and enter a private password at the prompt. Create a Blood Bank Administrator assignment for the bank that will use forecasts.

## Local demo accounts

With `LOCAL_ACCOUNT_SWITCHER=true` in `backend/.env`, the launcher seeds the demo roles, donors, donations, released inventory, and the previous 30 complete days of sample hospital requests for Local Demo Bank. Restart the launcher to populate or refresh the rolling history. While the app is running, you can refresh just the demo data with:

```sh
php backend/artisan demo:seed-data
```

Sign in with **Switch account → Bank Administrator**, or copy the credentials from [LocalDemoAccountsSeeder.php](backend/database/seeders/LocalDemoAccountsSeeder.php). Demo access is limited to loopback. Keep the fixed-ID synthetic domain fixtures on a separate disposable database.

## Demand forecasts

In the Blood Bank Administrator workspace, open **Saved forecasts**, choose a component, ABO/Rh group and **7 days** or **30 days**. The previous-demand chart loads automatically for the selected component, blood type and timeframe. Generate a forecast to add predicted demand to the saved result. Local Demo Bank can generate forecasts as soon as the sample history is present. For another bank, enable the prototype and attest its date coverage as described in the [AI README](ai/README.md). Saved forecasts can be opened when generation is disabled or the model is offline. The supplied model supports experimental planning estimates. Its original evaluation covered one-day predictions on pooled demand.

## Phase5 donor intake

Use Network Administrator staff management to create Receptionist or Donor Screener accounts at a bank, then sign in with those accounts. Bank administrators inherit these capabilities within their assigned bank. Reception manages donor profiles/attempts; screening records manual eligibility/deferral. Queues work without a ticket. Browser print invocation is not physical printer acceptance.

For an existing local installation run `php backend/artisan migrate --force` for exact-national-ID matching. See [Phase5 evidence](impl_docs/phase-5/EVIDENCE_INDEX.md) and [checkpoint](impl_docs/phase-5/RESUME_CHECKPOINT.md). See the [Phase 6 checkpoint](impl_docs/phase-6/RESUME_CHECKPOINT.md) for collection and release.

## Phase7 hospital requests

Hospital Staff can search for one exact-match bank with enough eligible stock, submit a request to that bank, and view their hospital's request status. Bank Inventory Staff and Bank Administrators can review only their bank's addressed requests, then accept or reject them. Acceptance allocates exact whole component records atomically; it does not record delivery. The match search does not reserve stock. Start the same local services above and use the Hospital Requests or Bank Requests workspace. See [Phase7 progress](impl_docs/phase-7/PROGRESS.md), [evidence](impl_docs/phase-7/EVIDENCE_INDEX.md), and [decision register](impl_docs/phase-1/DECISION_REGISTER.md). Original TC-036–042 and NFR acceptance remain pending.

## Verification

The existing foundation smoke tests still use the legacy transport stub. In a separate test environment, start that service with `bash scripts/run-ai.sh` and use the dedicated disposable MySQL test database. For the live model checks, use the commands in the [AI README](ai/README.md).

```sh
python3 scripts/wait-foundation.py
bash scripts/check-foundation.sh
python3 scripts/run-access-checks.py
```

The first script runs Composer/platform/format/all PHPUnit, frontend lint/component/build, Python transport, HTTP smoke and foundation browser checks. The access runner then starts its own API8004/frontend5174, tests the access workflows with realCSRF, and stops only its own processes. It resets only the dedicated test database; do not run other tests against that database concurrently. Never point tests at operational data. Ports8004/5174 must be free. Each access run retains a timestamped evidence directory. For an explicitly disposable test-database reset only: `php backend/artisan migrate:fresh --env=testing --force`.

The [Postman collection](tests/postman/foundation.postman_collection.json) and [environment](tests/postman/local.postman_environment.json) cover foundation health/denial paths. Import them in Postman; no real credentials are included. The [GitHub Actions workflow](.github/workflows/foundation.yml) repeats installation/migration/build/tests against a disposable MySQL service when pushed; local evidence does not establish a remote workflow run.

The isolated provisioning helpers for the legacy test setup are `scripts/start-local-mysql.sh` and `scripts/configure-local.py`. Use a free MySQL port if the MAMP application server is also running.

## Scope and records

[Phase4 progress](impl_docs/phase-4/PROGRESS.md), [access API](impl_docs/phase-4/API_CONTRACT.md), [independent tests](impl_docs/phase-4/TEST_DESIGN.md), [evidence](impl_docs/phase-4/EVIDENCE_INDEX.md) and [review](impl_docs/phase-4/REVIEW.md). Frontend uses explicit page components and ordinary state/forms, with no dynamic form engine. All five overall NFRs remain Unverified; Phase4 permission approval does not approve quality thresholds or later clinical policies.

[Phase3 status/evidence](impl_docs/phase-3/EVIDENCE_INDEX.md) records schema checks, failures/retests and independent review. Inspect local table/fixture counts without exposing personal fields using `php scripts/inspect-schema.php`. For the test schema use `APP_ENV=testing DB_DATABASE=blood_bank_foundation_test php scripts/inspect-schema.php`. Phase3 added no business data screens; Phase4 now provides organization and staff administration screens. DEC-11 sample/disposal-actor choices remain open for later additive migrations, as authorized by the owner.

[Phase2 evidence/status](impl_docs/phase-2/EVIDENCE_INDEX.md), [ownership/API contract](impl_docs/phase-2/CONTRACT_AND_PROGRESS.md), [independent test design](impl_docs/phase-2/TEST_DESIGN.md), and [open owner decisions](impl_docs/phase-1/DECISION_REGISTER.md). All NFRs remain Unverified: approved workload/budgets, security policies, recovery objectives, browser/accessibility/acceptance scope and business permission decisions are outstanding. Passing foundation checks establish only the tested controls.

## Demonstration and qualification

See the [handover guide](impl_docs/phase-11/HANDOVER.md), [qualification register](impl_docs/phase-10/QUALIFICATION.md) and [forecasting checkpoint](impl_docs/phase-9/RESUME_CHECKPOINT.md).
