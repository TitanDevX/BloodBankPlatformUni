import streamlit as st
import requests
from datetime import date, timedelta

st.set_page_config(page_title="Blood Demand Prediction", page_icon="🩸")

st.title("🩸 Blood Demand Prediction")
st.write("Daily Blood Demand Forecasting using XGBoost")

blood_type = st.selectbox(
    "Blood Type",
    ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"]
)

prediction_date = st.date_input(
    "Prediction Date",
    value=date(2025, 4, 30)
)

st.subheader("Previous 7 Days Demand")

history = []
defaults = [6, 3, 3, 6, 8, 10, 2]

for i in range(7):
    day = prediction_date - timedelta(days=7-i)
    units = st.number_input(
        f"{day.isoformat()}",
        min_value=0,
        value=defaults[i],
        step=1,
        key=f"day_{i}"
    )
    history.append({
        "date": day.isoformat(),
        "units_requested": int(units)
    })

if st.button("Predict Blood Demand"):
    payload = {
        "blood_type": blood_type,
        "prediction_date": prediction_date.isoformat(),
        "history": history
    }

    try:
        response = requests.post(
            "http://127.0.0.1:8000/predict",
            json=payload,
            timeout=30
        )

        if response.status_code == 200:
            result = response.json()
            st.success("Prediction completed successfully!")
            st.metric(
                "Predicted Blood Units",
                result["rounded_units"]
            )
            st.write(
                "Exact Prediction:",
                round(result["predicted_units"], 3)
            )
            st.write("Model:", result["model_name"])
            st.write("Scope:", result["scope"])
        else:
            st.error(f"API Error {response.status_code}")
            st.json(response.json())

    except requests.exceptions.RequestException as e:
        st.error(f"Connection Error: {e}")