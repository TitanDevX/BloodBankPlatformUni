import json
import joblib
from pathlib import Path
from sklearn.preprocessing import FunctionTransformer
from feature_builder import make_prediction_features

base = Path(__file__).resolve().parent

model = joblib.load(base / "blood_demand_model.joblib")


preprocessor = model.named_steps["preprocessor"]

preprocessor.transformers_ = [
    (
        name,
        FunctionTransformer(validate=False) if transformer == "passthrough" else transformer,
        columns
    )
    for name, transformer, columns in preprocessor.transformers_
]

request = json.loads(
    (base / "example_request.json").read_text(encoding="utf-8")
)

features = make_prediction_features(
    request["blood_type"],
    request["prediction_date"],
    request["history"]
)

prediction = model.predict(features)

print("Prediction:", prediction[0])