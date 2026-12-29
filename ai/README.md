# Demand forecasting service

`app.py` extends the supplied FastAPI service on `POST /predict`. The shipped XGBoost pipeline and original metadata are in `model/`. The original API, example payload, standalone dashboard, notebook and one-day evaluation are in `reference/`. They are reference material and are outside the running application.

## Setup

For a fresh setup, use Python 3.11, matching the model's training version. On macOS with Homebrew, install it and XGBoost's OpenMP runtime with `brew install python@3.11 libomp`. Run the following from the repository root.

```sh
python3.11 -m venv ai/.venv
ai/.venv/bin/python -m pip install -r ai/requirements.txt
./scripts/run-model.sh --check
./start.command
```

The launcher starts the service at `127.0.0.1:8900` and shares a private bearer token with Laravel. For standalone testing, set `FORECAST_SERVICE_TOKEN` in the shell and run `bash scripts/run-model.sh`. `GET /health` is available after the model loads. Both endpoints require the bearer token. Deployment outside loopback requires HTTPS and an approved model and data policy.

If an existing Python 3.12 environment fails with `No module named 'distutils'`, update it with `ai/.venv/bin/python -m pip install joblib==1.5.3`. If XGBoost reports that `libomp.dylib` is missing, install `libomp` with Homebrew or supply a compatible OpenMP runtime in `ai/.venv/lib/`. The launcher verifies that the artifact loads before it runs migrations or starts the services. If the pinned scikit-learn dependency is missing in an existing Python 3.12 environment, use the Python 3.11 setup above.

## Try a forecast with sample data

With `LOCAL_ACCOUNT_SWITCHER=true`, the launcher seeds 30 completed days of sample hospital demand for all three components and all eight blood types in Local Demo Bank. The demo can run without manually setting coverage dates. In the Bank Administrator workspace, open **Saved forecasts**, select **Weekly (7 days)** or **Monthly (30 days)**, and generate. The saved result shows separate plots for previous and predicted demand. To refresh missing demo days while running, execute `php backend/artisan demo:seed-data` from the project root.

## Enable the local prototype for another bank

Leave generation off until you can attest that a local bank's submitted request log is complete for the entire input window. In `backend/.env`, set:

```dotenv
FORECAST_PROTOTYPE_ENABLED=true
FORECAST_COMPLETE_BANK=YOUR_BANK_PUBLIC_ID
FORECAST_COMPLETE_FROM=YYYY-MM-DD
FORECAST_COMPLETE_THROUGH=YYYY-MM-DD
```

Use the selected bank's actual public ID and inclusive covered dates. A 7-day horizon needs the previous 7 complete calendar days. A 30-day horizon needs the previous 30. The date range must reach yesterday in `Asia/Damascus`. Restart the project after editing these settings. Advance the end date only when the newly closed day is verified. Days without orders become zero only inside the attested window. The current partial day is excluded. The first estimate is for the current full reporting day.

## From MySQL to the chart

1. A Blood Bank Administrator selects a component, ABO/Rh group, and horizon. Laravel checks their current bank and the attested dates. It aggregates all submitted quantities addressed to that bank for the selected series, including requests later rejected. The submission timestamps are stored in UTC and grouped by Damascus date.
2. Laravel saves the aggregate snapshot and queues inference. The worker sends `blood_type`, `prediction_date`, `horizon_days` and dated `history` records with `units_requested` to `POST /predict`. No patient, donor, hospital, or bank identifiers are sent.
3. The first inference uses the most recent seven observations. The supplied model uses the previous day, the same day a week ago, the seven-day rolling mean, weekday and month. Later days use earlier predictions as their actual observations run out. The 30-day payload preserves the full observed month for audit and charting, while the model's rolling lookback remains seven days. The original one-day request shape still works when `horizon_days` is omitted.
4. FastAPI returns the model checksum, series, start date, horizon and ordered daily `points`. Laravel verifies the model and all requested dates and values, then saves the result atomically in `forecast_runs` and `demand_forecasts`. React reads the saved result from Laravel and plots observed and predicted units. Requests and inventory are unaffected by inference.

The supplied artifact was trained on pooled demand by blood type and tested one day ahead using actual prior observations. Applying it recursively to one bank and component for 7 or 30 days is experimental. The chart provides point estimates without prediction intervals. DEC-10 still governs forecast qualification and production use.

## Checks

From `ai/`:

```sh
python3 -m unittest test_forecast_horizon
TEST_FORECAST_URL=http://127.0.0.1:8900 .venv/bin/python -m unittest test_model_api
```

For the second command, the model server must already be running with the same `FORECAST_SERVICE_TOKEN` exported in the test shell. The legacy `server.py` and `test_server.py` are used only by the foundation stub checks.
