from datetime import date, timedelta
import unittest

from forecast_horizon import forecast


class HorizonTest(unittest.TestCase):
    def setUp(self):
        self.target = date(2026, 12, 1)

    def history(self, days):
        return [{"date": self.target - timedelta(days=offset), "units_requested": 4}
                for offset in range(days, 0, -1)]

    def test_both_horizons_advance_and_reuse_fractional_predictions(self):
        for days in (1, 7, 30):
            with self.subTest(days=days):
                def predict(_date, previous):
                    self.assertEqual(len(previous), 7)
                    return previous[-1]["units_requested"] + 0.25
                points = forecast(self.history(max(days, 7)), self.target, days, predict)
                self.assertEqual([point["date"] for point in points],
                                 [self.target + timedelta(days=offset) for offset in range(days)])
                self.assertEqual(points[-1]["predicted_units"], 4 + days / 4)

    def test_incomplete_or_duplicate_history_and_invalid_prediction(self):
        history = self.history(30)
        with self.assertRaises(ValueError):
            forecast(history[1:], self.target, 30, lambda *_: 1)
        with self.assertRaises(ValueError):
            forecast([history[1], *history[1:]], self.target, 30, lambda *_: 1)
        with self.assertRaises(RuntimeError):
            forecast(history, self.target, 30, lambda *_: float("nan"))
