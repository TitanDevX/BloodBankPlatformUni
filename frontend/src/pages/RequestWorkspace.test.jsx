import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import RequestWorkspace from "./RequestWorkspace.jsx";

const requestRecord = {
  id: 51,
  request_reference: "REQ-SYNTHETIC-51",
  status: "Pending",
  patient_reference: "LOCAL-PAT-51",
  component_type: "packed_red_cells",
  abo_group: "O",
  rh_factor: "+",
  quantity_units: 2,
  needed_by_at: "2026-11-12T10:00:00Z",
  urgency: "urgent",
  delivery_location: "Synthetic ward",
  requester_contact: "Ward desk",
  submitted_at: "2026-11-08T08:00:00Z",
  rejection_reason: null,
  rejection_source: null,
};

function json(data, status = 200) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

describe("request workspaces", () => {
  beforeEach(() => {
    global.fetch = vi.fn(async (url, options = {}) => {
      if (String(url).endsWith("/csrf-cookie")) return new Response(null, { status: 204 });
      if (String(url).endsWith("/requests") && options.method === "GET") return json({ data: [], meta: {} });
      if (String(url).endsWith("/request-matches")) return json({ data: {
        state: "matched",
        match: { blood_bank: { public_id: "BANK-SYN-1", display_name: "Synthetic Bank" }, distance_km: 4.1 },
        warnings: [],
      } });
      if (String(url).endsWith("/requests") && options.method === "POST") return json({ data: { request: requestRecord, replayed: false } }, 201);
      if (String(url).endsWith("/requests/51/accept")) return json({ data: { request: { ...requestRecord, status: "Accepted" } } });
      return json({ data: [] });
    });
  });

  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
  });

  it("searches first and submits an idempotent hospital request to the displayed bank", async () => {
    render(<RequestWorkspace />);
    await screen.findByText("No requests to show.");
    fireEvent.click(screen.getByRole("button", { name: "Find a blood bank" }));
    await screen.findByText("Synthetic Bank");
    expect(global.fetch.mock.calls.some(([url, options]) => String(url).endsWith("/requests") && options.method === "POST")).toBe(false);

    fireEvent.change(screen.getByLabelText("Hospital-local patient reference"), { target: { value: "LOCAL-PAT-51" } });
    fireEvent.change(screen.getByLabelText("Needed by"), { target: { value: "2026-11-12T13:00" } });
    fireEvent.change(screen.getByLabelText("Requester contact"), { target: { value: "Ward desk" } });
    fireEvent.change(screen.getByLabelText("Delivery location"), { target: { value: "Synthetic ward" } });
    fireEvent.click(screen.getByRole("button", { name: "Submit request" }));

    await waitFor(() => expect(global.fetch.mock.calls.some(([url, options]) => String(url).endsWith("/requests") && options.method === "POST")).toBe(true));
    expect(await screen.findByText("Request REQ-SYNTHETIC-51 submitted. Status: Pending.")).toBeVisible();
    const submitCall = global.fetch.mock.calls.find(([url, options]) => String(url).endsWith("/requests") && options.method === "POST");
    expect(submitCall[1].headers["Idempotency-Key"]).toBeTruthy();
    expect(JSON.parse(submitCall[1].body)).toMatchObject({
      patient_reference: "LOCAL-PAT-51",
      component_type: "packed_red_cells",
      addressed_bank_public_id: "BANK-SYN-1",
      quantity_units: 1,
    });
  });

  it("shows a reserved unit's expiry time and remaining time to hospital staff", async () => {
    const expiresAt = "2099-11-12T10:00:00Z";
    global.fetch.mockImplementation(async () => json({ data: [{
      ...requestRecord,
      status: "Accepted",
      reserved_components: [{ component_reference: "UNIT-51", expires_at: expiresAt }],
    }], meta: {} }));
    render(<RequestWorkspace />);
    const list = await screen.findByRole("list", { name: "Reserved component expiry times" });
    expect(list).toHaveTextContent(/UNIT-51.*Expires at.*remaining/);
    expect(list.querySelector("time")).toHaveAttribute("datetime", expiresAt);
  });

  it("opens incoming requests and loads rejected and accepted histories separately", async () => {
    global.fetch.mockImplementation(async (url) => {
      const status = new URL(url, "http://localhost").searchParams.get("status");
      return json({ data: [{ ...requestRecord, status, patient_reference: `PATIENT-${status}` }], meta: {} });
    });
    render(<RequestWorkspace bank />);
    expect(await screen.findByText("PATIENT-Pending")).toBeInTheDocument();
    expect(screen.queryByText("PATIENT-Accepted")).not.toBeInTheDocument();

    for (const status of ["Rejected", "Accepted"]) {
      fireEvent.click(screen.getByRole("button", { name: `Previously ${status.toLowerCase()} requests` }));
      expect(await screen.findByText(`PATIENT-${status}`)).toBeInTheDocument();
      expect(screen.queryByText("PATIENT-Pending")).not.toBeInTheDocument();
      expect(screen.queryByRole("button", { name: "Accept full request" })).not.toBeInTheDocument();
    }
  });

  it("allows the addressed bank to accept a pending request", async () => {
    global.fetch.mockImplementation(async (url) => {
      if (String(url).endsWith("/csrf-cookie")) return new Response(null, { status: 204 });
      if (String(url).endsWith("/requests/51/accept")) return json({ data: { request: { ...requestRecord, status: "Accepted" } } });
      if (String(url).includes("/requests?status=Pending")) return json({ data: [requestRecord], meta: {} });
      return json({ data: [] });
    });
    render(<RequestWorkspace bank />);
    await screen.findByText("LOCAL-PAT-51");
    fireEvent.click(screen.getByRole("button", { name: "Accept full request" }));
    await waitFor(() => expect(global.fetch.mock.calls.some(([url, options]) => String(url).endsWith("/requests/51/accept") && options.method === "POST")).toBe(true));
  });
});
