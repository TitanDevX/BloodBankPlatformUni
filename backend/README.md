# Laravel foundation

## Phase 3 schema and synthetic data

The owner-approved current low-level ERD/Markdown dictionary is translated into one reversible domain migration: 16 entities and all189 source fields, plus indexes/constraints. Existing session/cache/queue migrations remain separate. Models expose record relationships and typed JSON/date/decimal casts; they do not implement workflow APIs or authorize roles. `SyntheticDomainSeeder` and two independent leaf factories provide synthetic test data only.

Run only against the dedicated disposable test database:

```sh
php artisan migrate:fresh --env=testing --force
php artisan db:seed --env=testing --force
php artisan test --filter=Schema
```

Seeding is local/testing only and transactional; stable IDs/relationships and references are preserved on repeat runs without overwriting existing rows. Passwords are salted hashes of a synthetic fixture-only value, so hash bytes differ on fresh creation. Full fixture loading requires an empty isolated schema; existing records sharing fixture IDs must not be interpreted as newly validated fixtures. No real identity or patient data is used. The catalog value `synthetic-component` is deliberately test-only and does not approve DEC-05 component terminology. Forecast fixtures have synthetic provenance and do not establish numerical readiness. Role records/assignments are test data, not API permission grants.

Mechanical storage choices: bigint unsigned identities/FKs; strings VARCHAR255; decimals DECIMAL(12,4), except coordinates DECIMAL(10,7); DATETIME(6) for source instants with UTC application conventions; no automatic extra timestamps beyond source fields. Precision/length are storage choices, not approved clinical bounds or expiry policy. FK deletes/updates restrict by default to retain audit history. Schema rollback temporarily disables FK checks only while removing these domain tables and reenables them in finally; this destructive operation belongs only in a disposable environment.

Database controls include reference/one-record uniqueness, role-scope organization compatibility, component-to-unit donation consistency, request decision audit shape/addressed-bank consistency, forecast key uniqueness/provenance-nullability and ordered optional quantiles. Row constraints do not implement complete allocation totals, current-time stock release, scoped actor authorization, immutable result publication or clinical validation; later service transactions must enforce those. Sample identifiers and separate disposer/recorder identities remain DEC-11 follow-up additive migrations. The older `blood-bank-erd-constraints.sql` uses obsolete entity names and was not executed.

NFR-03-I/05-M/T apply to structural integrity, real MySQL negative/race tests, rollback/fresh installation and fixture repeatability; NFR-02-S applies to synthetic identities/hashed passwords. Full access, performance, UI accessibility, operational restore and numerical qualification remain later work. All five overall NFRs remain Unverified until their approvals and evidence gates are satisfied.

## Run with MAMP

Use [the root startup guide](../README.md) and `./start.command` from the repository root. Set the private `backend/.env` to the MAMP MySQL database. The default driver is MySQL, and the launcher applies migrations without resetting data. The queue worker uses the same MySQL database and the dedicated `forecasts` queue. Manual service commands from this directory:

```sh
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work database --queue=forecasts --sleep=1 --tries=1 --timeout=25
```

## Forecast API

- `POST /api/v1/forecasts` checks the current bank assignment, CSRF, history coverage and the selected series. The submitted fields are `component_type`, `abo_group`, `rh_factor`, and `horizon_days` (7 or 30). The response contains the run ID and status. An equivalent saved snapshot returns the existing result.
- `GET /api/v1/forecasts/runs/{id}` returns generation status for the submitting staff member in their current bank.
- `GET /api/v1/forecasts` and `GET /api/v1/forecasts/{id}` list/read completed results scoped to the current bank. Reading saved results works independently of the AI service.
- `GET /api/v1/forecast/health` checks model-service health through Laravel. Service credentials stay server-side.

Laravel saves the work item, dated aggregate input and queue job in one transaction on the default MySQL connection. Use the same connection for the `database` queue and keep its retry interval greater than 25 seconds. The worker rechecks scope, validates provider provenance and dates, then commits the run and its points together. Forecasting only reads hospital requests. See [AI setup and data contract](../ai/README.md).

## Verify

```sh
php artisan test --filter=Forecast
vendor/bin/pint --test
composer validate --strict
composer check-platform-reqs
```

Use a dedicated MySQL test database for feature tests.
