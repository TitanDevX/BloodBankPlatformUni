"""Roll a one-day estimator forward over consecutive calendar days."""
from collections import deque
from datetime import timedelta
import math


def forecast(history, prediction_date, horizon_days, predict):
    history_days = max(7, horizon_days)
    history = sorted(history, key=lambda day: day["date"])
    expected = [prediction_date - timedelta(days=offset)
                for offset in range(history_days, 0, -1)]
    if [day["date"] for day in history] != expected:
        raise ValueError(f"History must contain the preceding {history_days} calendar days exactly once.")
    lag = deque(history[-7:], maxlen=7)
    points = []
    for offset in range(horizon_days):
        target = prediction_date + timedelta(days=offset)
        value = float(predict(target, list(lag)))
        if not math.isfinite(value):
            raise RuntimeError("The model returned an invalid point.")
        value = max(0.0, value)
        points.append({"date": target, "predicted_units": value})
        lag.append({"date": target, "units_requested": value})
    return points


