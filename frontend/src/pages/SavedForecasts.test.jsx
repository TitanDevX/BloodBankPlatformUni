import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, test, vi } from "vitest";
import { api } from "../lib/api.js";
import SavedForecasts from "./SavedForecasts.jsx";

vi.mock("../lib/api.js", () => ({ api: vi.fn() }));
beforeEach(() => { api.mockClear(); });

test.each([[7, "Weekly"], [30, "Monthly"]])("generates a %i-day run and renders separate persisted plots", async (days, timeframe) => {
  api.mockImplementation(async (path) => {
    if (path.startsWith("/forecasts/history?")) return { data: [] };
    if (path === "/forecasts?page=1") return { data: [], meta: { total: 0, per_page: 25 } };
    if (path === "/forecasts") return { data: { id: 8, status: "queued" } };
    if (path === "/forecasts/runs/8") return { data: { status: "succeeded" } };
    if (path === "/forecasts/8") return { data: {
      id: 8, horizon_days: days, blood_bank: { display_name: "Test Blood Bank" }, model_version: "Test model",
      history: [{ date: "2026-12-04", units_requested: 1 }],
      points: [{ forecast_date: "2026-12-05", component_type: "packed_red_cells",
        abo_group: "O", rh_factor: "+", predicted_units: "2.2500", p10_units: null, p90_units: null }],
    } };
    throw new Error("Unexpected route");
  });
  const user = userEvent.setup();
  render(<SavedForecasts canGenerate />);
  await user.selectOptions(screen.getByLabelText("Timeframe"), String(days));
  await user.click(screen.getByRole("button", { name: "Generate forecast" }));
  expect(api).toHaveBeenCalledWith("/forecasts", {
    method: "POST",
    body: { component_type: "packed_red_cells", abo_group: "O", rh_factor: "+", horizon_days: days },
  });
  expect(await screen.findByRole("img", { name: /predicted demand/i }, { timeout: 3500 })).toBeVisible();
  expect(screen.getByRole("img", { name: /previous demand/i })).toBeVisible();
  expect(screen.getByText(new RegExp(`^${timeframe} `))).toBeVisible();
  expect(screen.getByText(/2.2500 expected units/)).toBeVisible();
});

test("loads previous demand without a saved run and keeps it visible when generation fails", async () => {
  api.mockImplementation(async (path) => {
    if (path.startsWith("/forecasts/history?")) {
      const selection = new URLSearchParams(path.split("?")[1]);
      return { data: [{ date: selection.get("horizon_days") === "30" ? "2026-11-06" : "2026-11-29", units_requested: 4 }] };
    }
    if (path === "/forecasts?page=1") return { data: [], meta: { total: 0, per_page: 25 } };
    throw new Error("Forecast model unavailable.");
  });

  const user = userEvent.setup();
  render(<SavedForecasts canGenerate />);
  expect(await screen.findByRole("img", { name: /previous demand, 2026-11-29/i })).toBeVisible();
  expect(api).not.toHaveBeenCalledWith("/forecasts", expect.anything());
  await user.selectOptions(screen.getByLabelText("Timeframe"), "30");
  expect(await screen.findByRole("img", { name: /previous demand, 2026-11-06/i })).toBeVisible();
  await user.click(screen.getByRole("button", { name: "Generate forecast" }));
  expect(await screen.findByRole("alert")).toHaveTextContent("Forecast model unavailable.");
  expect(screen.getByRole("img", { name: /previous demand, 2026-11-06/i })).toBeVisible();
  expect(screen.queryByRole("img", { name: /predicted demand/i })).toBeNull();
});
