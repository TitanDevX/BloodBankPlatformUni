"""Live artifact contract test. Start the model service before running."""
from datetime import date, timedelta
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen
import csv
import json
import os
import unittest


@unittest.skipUnless(os.environ.get("TEST_FORECAST_URL"), "requires a live supplied model")
class ModelApiTest(unittest.TestCase):
    def post(self, payload, token=""):
        request = Request(os.environ["TEST_FORECAST_URL"] + "/predict",
                          data=json.dumps(payload).encode(),
                          headers={"Authorization": "Bearer " + token, "Content-Type": "application/json"})
        with urlopen(request, timeout=15) as result:
            return json.load(result)

    def test_one_day_and_recursive_horizons(self):
        token = os.environ["FORECAST_SERVICE_TOKEN"]
        payload = json.loads((Path(__file__).parent / "reference/example_request.json").read_text())
        with self.assertRaises(HTTPError) as denied:
            self.post(payload)
        self.assertEqual(denied.exception.code, 401)
        original = self.post(payload, token)
        self.assertGreaterEqual(original["predicted_units"], 0)
        start = date.fromisoformat(payload["prediction_date"])
        for days in (7, 30):
            history = [{"date": (start - timedelta(days=offset)).isoformat(), "units_requested": 0}
                       for offset in range(days, 7, -1)] + payload["history"]
            response = self.post({**payload, "history": history, "horizon_days": days}, token)
            self.assertEqual(response["points"][0]["predicted_units"], original["predicted_units"])
            self.assertEqual([point["date"] for point in response["points"]],
                             [(start + timedelta(days=offset)).isoformat() for offset in range(days)])

    def test_artifact_reproduces_held_out_one_day_predictions(self):
        token = os.environ["FORECAST_SERVICE_TOKEN"]
        path = Path(__file__).parent / "reference/evaluation/test_predictions.csv"
        with path.open(newline="") as file:
            rows = list(csv.DictReader(file))
        for blood_type in sorted({row["blood_type"] for row in rows}):
            history = sorted((row for row in rows if row["blood_type"] == blood_type),
                             key=lambda row: row["date"])
            target = history[-1]
            response = self.post({
                "blood_type": blood_type,
                "prediction_date": target["date"],
                "history": [{"date": row["date"], "units_requested": int(row["units_requested"])}
                            for row in history[-8:-1]],
            }, token)
            self.assertAlmostEqual(response["predicted_units"], float(target["predicted_units"]), places=5)
