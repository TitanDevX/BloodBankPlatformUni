# BloodBankUni External AI Integration

**Proposed design for Graduation 2**  
**First feature** — weekly blood-component demand forecasting for bank staff  
**Integration** — asynchronous HTTPS calls from a backend worker to a separately hosted inference service

## 1. Scope and responsibilities

Start with one advisory feature. For a selected bank and blood-component category, predict the number of units likely to be requested during the next four weeks after the latest finalized reporting week. Show the forecast alongside historical demand on a planning screen. The existing backend remains responsible for identity, bank membership, permissions, the database, and every operational decision. Donation collection, screening, component release, inventory, hospital matching, and request acceptance have no dependency on this feature.

Forecasting is the reference use case chosen for this design. It lets the team implement the full integration using synthetic aggregate data. The provider, model, hosting platform, and backend framework are open decisions. A specialized time-series model can implement the service contract directly. A general-purpose LLM is unnecessary for the reference feature.

| Component | Responsibility |
|---|---|
| Frontend | Request or view a forecast through BloodBankUni. Display status, forecast dates, model output, and historical values. |
| Backend API | Authenticate the caller, authorize bank access, validate inputs, deduplicate equivalent requests, and expose status and results. |
| Backend database | Persist job state, immutable input snapshots, validated results, and audit metadata. |
| Backend worker | Claim jobs, check eligibility to dispatch, call the inference service, validate responses, and record the outcome. |
| External AI service | Accept a versioned forecasting request and return structured predictions. It receives no access to the application database or its internal APIs. |

## 2. Deployment and request flow

Deploy the worker as a separate process from the API, using the same backend codebase and database. Use a database-backed job table at first. Running an external HTTPS call inside the API process would tie up resources and make restart recovery harder.

```mermaid
sequenceDiagram
    participant UI as Bank dashboard
    participant API as Backend API
    participant DB as Backend database
    participant W as AI worker
    participant AI as External AI service
    UI->>API: Request forecast
    API->>DB: Save job and input snapshot
    API-->>UI: 202 with job ID
    W->>DB: Claim pending job
    W->>AI: Send aggregate history over HTTPS
    AI-->>W: Return structured forecast
    W->>DB: Save validated result and job status
    UI->>API: Read job status and result
    API->>DB: Read bank-scoped job
    API-->>UI: Status and available result
```

1. An authorized staff member opens a bank planning screen and selects a component category.
2. The API resolves the bank from the authenticated staff context. It checks permission to request a forecast, then looks for an equivalent active job or an existing valid result. For new work it reads a bounded, revisioned historical dataset and saves the immutable input snapshot and job atomically. The source revision and snapshot must correspond to the same consistent read.
3. The API returns promptly. The worker claims the job and rechecks the feature flag, bank status, and any required actor authorization before dispatch. If external calls are temporarily paused, it reschedules within the job deadline.
4. The worker sends only the snapshot's provider fields. It validates the result and commits it with the terminal job state in one transaction.
5. The frontend polls the backend while the job is active. A manual refresh or reopening the screen can retrieve the same job. A service outage is shown as forecast unavailability while ordinary bank operations continue.

## 3. Data mapping and privacy boundary

The initial forecasting target is **units requested in submitted hospital request lines addressed to the selected bank**, grouped by week and component category. Count each original request line once, including lines the bank later declined, to avoid equating demand with units fulfilled. Exclude drafts and test traffic. Define how explicit corrections and duplicate submissions are represented in the source data before creating the aggregate. If bank routing affects which requests it sees, the forecast measures demand observed by that bank.

| Field | Definition |
|---|---|
| Series | One bank and one controlled component category. The bank identifier stays inside BloodBankUni. |
| Week | ISO date for the Monday starting the week, using the project reporting time zone. Start with `Asia/Damascus`. |
| Historical observation | One nonnegative count per complete week. A confirmed week without requests has count zero. Unavailable source data remains missing. |
| Cutoff | Latest complete week for which the source dataset is finalized. The first predicted week begins seven days after the cutoff. |
| Input window | Initial target of 26 consecutive complete weeks. Treat 26 as a prototype configuration and evaluate whether it provides enough history. |
| Output horizon | Four weekly predictions. Each prediction is a nonnegative numeric estimate in units. |

If the series is incomplete, the backend returns an insufficient-history outcome without dispatching a job. A fully observed series with all zeros is valid input. Use versioned aggregation logic and capture the source-data revision so corrected history can produce a new job.

The provider payload uses an allowlist containing the contract version, a random request identifier, cutoff week, horizon, and weekly counts. Exclude names, contact information, donor and patient IDs, bank and hospital identifiers, individual request records, screening results, images, notes, and attachments. Keep provider request and response bodies out of ordinary logs and traces. Run the prototype with synthetic data. Before a real-data pilot, review whether aggregates can disclose bank activity, whether low-volume groups require suppression, and what the provider does with inputs and outputs, including retention, processing location, and model training. Review whether the approved data boundary changes before adding any new use case. [OWASP guidance on sensitive information disclosure](https://genai.owasp.org/llmrisk/llm022025-sensitive-information-disclosure/)

## 4. Frontend-to-backend API

Use the application's usual authentication and error format. The following paths and permission names are proposals.

| Method and path | Purpose | Response |
|---|---|---|
| `POST /api/v1/ai/demand-forecasts` | Create or reuse a bank-scoped forecast job. Body contains `componentCategory` from the supported enum. | `202` with job metadata for active work. `200` with the existing completed job when reusable. |
| `GET /api/v1/ai/jobs/{jobId}` | Read progress or the validated result. Apply bank scope in the database query and check permission on every call. | `200` with status and optional result. `404` if the ID is absent from the caller's authorized scope. |

A malformed request returns `400`, a missing authenticated session returns `401`, and a caller without the feature permission receives `403`. Return `422` with `INSUFFICIENT_HISTORY` for a valid series request that cannot run, and `503` for new work while the feature is disabled. The user interface can still read authorized historical results when new work is disabled.

Example for a newly accepted request.

```json
{
  "jobId": "8299cbaa-175d-419d-9e12-5d2c294b8b52",
  "status": "QUEUED",
  "pollAfterSeconds": 3
}
```

The completed response includes the forecast cutoff, generation time, model version, and the predicted weeks. Keep raw provider responses and internal error diagnostics out of the API. Poll about every three seconds initially, slow down during longer waits, and stop at a terminal state or when the screen closes. If history has changed since a result was generated, the screen labels it as based on older data and allows the user to request an updated forecast.

## 5. Backend-to-provider contract

Implement one typed interface, such as `DemandForecastProvider.predict(request)`. The worker uses this interface. The HTTPS adapter handles authentication, provider serialization, timeout enforcement, and error translation. If the team later selects a managed provider with a different API, adapt its response to the same internal result type.

The example below assumes the team controls the external service or a small adapter deployed alongside it.

```http
POST /v1/forecasts/demand
Authorization: Bearer <worker-service-credential>
Content-Type: application/json
Idempotency-Key: 8299cbaa-175d-419d-9e12-5d2c294b8b52
```

Illustrative payload abbreviated to two observations. Production requests include the configured history window.

```json
{
  "schemaVersion": 1,
  "requestId": "8299cbaa-175d-419d-9e12-5d2c294b8b52",
  "cutoffWeekStart": "2026-10-26",
  "horizonWeeks": 4,
  "observations": [
    {"weekStart": "2026-10-19", "requestedUnits": 42},
    {"weekStart": "2026-10-26", "requestedUnits": 38}
  ]
}
```

Example successful provider response.

```json
{
  "schemaVersion": 1,
  "requestId": "8299cbaa-175d-419d-9e12-5d2c294b8b52",
  "modelVersion": "demand-forecast-1.0.0",
  "forecasts": [
    {"weekStart": "2026-11-02", "predictedUnits": 39.5},
    {"weekStart": "2026-11-09", "predictedUnits": 40.1},
    {"weekStart": "2026-11-16", "predictedUnits": 40.0},
    {"weekStart": "2026-11-23", "predictedUnits": 39.8}
  ]
}
```

Enforce a response body size limit and check JSON structure, supported schema version, echoed request ID, allowed model version, exact horizon, and ordered unique week dates. Reject missing, negative, or nonfinite estimates. Store the numeric estimates as received after validation and round only for display. Return no fabricated forecast when validation fails. The model returns structured data only. It receives no credentials to update records, call application tools, or execute its output. [OWASP guidance on limiting model permissions](https://genai.owasp.org/llmrisk/llm062025-excessive-agency/)

## 6. Persistence and concurrency

| Field group | Suggested contents |
|---|---|
| Identity and authorization | `id`, `bank_id`, `requested_by`, `component_category` |
| Input provenance | `cutoff_week`, `source_revision`, `aggregation_version`, `schema_version`, `model_config_revision`, `input_snapshot` |
| Deduplication | `dedup_key`, derived from bank, component category, cutoff, source revision, aggregation version, horizon, and model configuration |
| Execution | `status`, `attempt_count`, `next_attempt_at`, `deadline_at`, `lease_until`, `claim_token`, `error_code` |
| Output and timing | `result`, `provider_model_version`, `created_at`, `completed_at` |

- Enforce deduplication with a database uniqueness constraint on an active-job registry or an equivalent mechanism supported by the chosen database. On a race, return the winning job. A successful result can be reused while its dedup key still matches. Terminal failures can be rerun on explicit request within rate and cost limits. Each new execution gets a new job ID.
- Claim due jobs with a transaction or atomic conditional update. Commit the claim and a fresh claim token before the HTTPS call. Keep database locks outside network waits.
- On completion, update only a running job with the same claim token and a valid lease. Commit the output and state in the same write transaction. An expired worker loses permission to publish.
- A recovery sweep moves expired claims to RETRY_WAIT if the deadline and attempt budget allow it, or marks them failed. The worker records a dispatch attempt before making the call so worker crashes cannot create unlimited attempts.
- Use the same provider idempotency key across attempts for one job. If the provider supports it, it should atomically deduplicate and return a previous result for the same key and body. Without provider support, a timed-out call can be processed or billed twice. The backend still publishes at most one result per job.
- Index the queue by status and next attempt time, and index bank-scoped history by bank and creation time. Keep snapshots, results, and audit metadata under explicit retention settings, with access scoped to authorized bank staff or operational roles as applicable.

### Job states

| State | Meaning | Next state |
|---|---|---|
| `QUEUED` | Accepted and eligible to run when due. | `RUNNING`, `FAILED` |
| `RUNNING` | A worker owns a time-limited claim. | `SUCCEEDED`, `RETRY_WAIT`, `FAILED` |
| `RETRY_WAIT` | A recoverable failure or pause delayed execution. | `RUNNING`, `FAILED` |
| `SUCCEEDED` | A validated forecast is available. | Terminal |
| `FAILED` | Invalid input, invalid output, revoked authorization, exhausted retries, or an expired job. | Terminal |

## 7. Failure handling and operational controls

Start with a two-second connect timeout, a 15-second total timeout per request, up to three dispatch attempts, and a five-minute overall job deadline. These are development defaults. Set the worker lease longer than the per-attempt timeout plus time to commit the result, and revisit all values after measuring the service. Retry with bounded exponential backoff and jitter. For `429`, honor a valid `Retry-After` if the delay fits the remaining job deadline.

| Failure | Backend action |
|---|---|
| Connection failure, timeout, `429`, or recoverable `5xx` | Schedule a retry within the attempt and time limits. Apply global and bank-level concurrency limits. |
| Provider `401` or `403` | Stop retrying this job and alert operations about authentication or provider access. |
| Provider `400` or `422` | Record an input or contract error and stop. |
| Unexpected status, malformed response, or unsupported model | Fail the job with a contract error. Review the adapter or deployment before retrying. |
| Sustained provider outage or exhausted quota | Pause dispatch through a feature flag or circuit breaker. Stop expired work and show the latest eligible saved forecast, labeled with its dates, when available. |
| Worker restart after sending a request | Recover the lease and reuse the job ID and provider idempotency key. |

Keep the HTTPS base URL in trusted deployment configuration. Use a dedicated credential for the worker, store it in deployment secrets, and rotate it independently of application authentication. Use separate environments and quotas for development and any pilot. Reject redirects to other hosts and keep egress limited to the configured provider where practical.

Record job IDs, provider request IDs, model and contract versions, durations, attempt counts, and normalized outcomes. Monitor oldest queued job age, success rate, timeouts, invalid responses, rate limiting, and usage or cost when available. Set concurrency and spending limits before enabling staff access. Use a synthetic service probe for connectivity checks.

## 8. Implementation and acceptance

1. **Define the dataset.** Agree on what constitutes a submitted request line, which corrections change past counts, what counts as complete history, and which component categories are supported. Verify the aggregation against synthetic fixtures.
2. **Build the workflow with a fake provider.** Implement the API, queue, worker, typed DTOs, and dashboard. Configure the fake to return valid predictions, delays, throttling, and invalid responses.
3. **Connect the external service.** Implement its HTTPS adapter, provider authentication, schema validation, deduplication, metrics, and feature flag. Run a contract test against the deployed service using synthetic aggregates.
4. **Evaluate model quality.** Compare the model against a last-observed-week baseline and a recent moving average using rolling time-based splits. Use the same horizon and cutoff for all models. Report mean absolute error in units by category and overall, signed error to reveal systematic over- or underprediction, and how many series could be forecast. Agree on a minimum result before piloting.
5. **Pilot and roll back.** Start with a limited staff group. Confirm permissions, approved data fields, operating costs, and usefulness. Roll back through the feature flag or the configured model revision. Preserve historical result provenance for review.

| Acceptance check | Expected result |
|---|---|
| Authorized staff requests a supported series | The API acknowledges quickly and the UI later displays four validated predictions with their cutoff and model version. |
| Staff from another bank queries a job by ID | The API returns `404` and reveals no status or result. |
| Two staff members submit the same request concurrently | Both receive the same active job ID. |
| An old worker responds after its lease has expired | Only the current valid claim can publish a result. |
| Provider slows down, rate limits, or goes offline | Retries stay bounded. Core BloodBankUni workflows remain available. |
| Provider returns invalid JSON or incorrect dates | The job fails and no forecast is displayed. |
| Source data is corrected after generation | A new source revision creates a distinct job. The earlier result retains its original provenance. |
| Outbound payload and logs are inspected | The request contains only allowed aggregate fields. Logs omit bodies, personal identifiers, and credentials. |
| Model output is displayed | It appears as a planning estimate. It triggers no inventory changes, donor contact, or request decisions. |

Before implementation, confirm the first AI use case, historical-data definition, backend stack, provider and deployment model, expected load, and evaluation criteria. Any later feature that needs individual records or images should define its own contract, review process, and data boundary.
