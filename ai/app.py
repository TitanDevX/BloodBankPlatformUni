"""Authenticated adapter around the supplied daily demand model."""
from contextlib import asynccontextmanager
from datetime import date
from hashlib import sha256
from pathlib import Path
from typing import Annotated, Literal
import json
import os
import secrets

import joblib
from fastapi import Depends, FastAPI, Header, HTTPException, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from pydantic import BaseModel, ConfigDict, Field
from sklearn.preprocessing import FunctionTransformer

from feature_builder import make_prediction_features
from forecast_horizon import forecast

MODEL = Path(__file__).resolve().parent / "model"


def load_model():
    metadata = json.loads((MODEL / "metadata.json").read_text())
    artifact = MODEL / "blood_demand_model.joblib"
    if sha256(artifact.read_bytes()).hexdigest() != metadata["model_sha256"]:
        raise RuntimeError("The forecast artifact checksum does not match metadata.")
    model = joblib.load(artifact)
    preprocessor = model.named_steps["preprocessor"]
    preprocessor.transformers_ = [
        (name, FunctionTransformer(validate=False) if isinstance(transformer, str)
         and transformer == "passthrough" else transformer, columns)
        for name, transformer, columns in preprocessor.transformers_
    ]
    return model, metadata


@asynccontextmanager
async def lifespan(app):
    app.state.model, app.state.metadata = load_model()
    yield


def authenticate(authorization: Annotated[str, Header()] = ""):
    token = os.environ.get("FORECAST_SERVICE_TOKEN", "")
    if not token:
        raise HTTPException(503, "Forecast service authentication is unconfigured.")
    if not secrets.compare_digest(authorization.encode(), ("Bearer " + token).encode()):
        raise HTTPException(401, "Service authentication required.")


app = FastAPI(title="Daily Blood Demand Prototype", lifespan=lifespan,
              dependencies=[Depends(authenticate)], docs_url=None, redoc_url=None, openapi_url=None)


@app.exception_handler(RequestValidationError)
async def invalid_request(_request: Request, _error: RequestValidationError):
    return JSONResponse({"detail": "Invalid forecast request."}, status_code=422)


class DailyDemand(BaseModel):
    model_config = ConfigDict(extra="forbid")
    date: date
    units_requested: int = Field(ge=0, strict=True)


class PredictionRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")
    blood_type: str
    prediction_date: date
    horizon_days: Literal[1, 7, 30] = 1
    history: list[DailyDemand] = Field(min_length=7, max_length=30)


@app.get("/health")
def health():
    return {"data": {"service": "forecast-model", "status": "ok", "schema_version": "foundation-v1"}}


@app.post("/predict")
def predict(request: PredictionRequest):
    metadata = app.state.metadata
    if request.blood_type not in metadata["blood_types"]:
        raise HTTPException(422, "Unsupported blood type.")

    def next_day(target, history):
        row = make_prediction_features(request.blood_type, target, history, allow_fractional=True)
        return app.state.model.predict(row)[0]

    try:
        points = forecast([day.model_dump() for day in request.history], request.prediction_date,
                          request.horizon_days, next_day)
    except (ValueError, OverflowError) as error:
        raise HTTPException(422, "History must contain consecutive complete calendar days.") from error
    except RuntimeError as error:
        raise HTTPException(503, "The model could not produce a forecast.") from error

    result = {"blood_type": request.blood_type, "prediction_date": request.prediction_date,
              "model_name": metadata["selected_model"], "scope": metadata["scope"]}
    if request.horizon_days == 1:
        value = points[0]["predicted_units"]
        return {**result, "predicted_units": value, "rounded_units": int(value + 0.5)}
    return {**result, "horizon_days": request.horizon_days, "model_checksum": metadata["model_sha256"],
            "points": points}
