import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import { api } from "../lib/api.js";
import CollectionControls from "./CollectionControls.jsx";

vi.mock("../lib/api.js", async (original) => ({
  ...(await original()),
  api: vi.fn(),
}));

afterEach(() => vi.clearAllMocks());

describe("collection controls", () => {
  it("shows the approved successful volume range", () => {
    render(<CollectionControls attempt={{ id: 20, status: "Collecting", assessment: { weight_kg: "70.0000" } }} onSaved={vi.fn()} />);

    expect(screen.getByText("Successful collection: 405–495 mL for donors weighing at least 50 kg.")).toBeTruthy();
    expect(screen.getByLabelText("Collected volume (mL)")).toHaveAttribute("min", "405");
    expect(screen.getByLabelText("Collected volume (mL)")).toHaveAttribute("max", "495");
  });

  it("confirms and saves the donor, bag and sample labels before collection starts", async () => {
    const user = userEvent.setup();
    const onSaved = vi.fn();
    const updated = { id: 21, status: "Collecting" };
    api.mockResolvedValue({ data: { attempt: updated } });
    render(<CollectionControls attempt={{ id: 21, status: "Eligible" }} onSaved={onSaved} />);

    await user.type(screen.getByLabelText("Donor reference"), "DONOR-21");
    await user.type(screen.getByLabelText("Bag label"), "BAG-21");
    await user.type(screen.getByLabelText("Sample labels"), "SAMPLE-21\nSAMPLE-22");
    await user.click(screen.getByLabelText("I confirmed the donor, bag and sample labels match."));
    await user.click(screen.getByRole("button", { name: "Start collection" }));

    await waitFor(() => expect(api).toHaveBeenCalledWith("/attempts/21/collection/start", {
      method: "POST",
      body: { donor_reference: "DONOR-21", bag_reference: "BAG-21", samples: ["SAMPLE-21", "SAMPLE-22"], labels_confirmed: true },
    }));
    expect(onSaved).toHaveBeenCalledWith(updated, "Collection started. The bag and sample labels are recorded.");
  });

  it("accepts keyboard scanners and requires fresh confirmation after editing a label", async () => {
    const user = userEvent.setup();
    api.mockResolvedValue({ data: { attempt: { id: 21, status: "Collecting" } } });
    render(<CollectionControls attempt={{ id: 21, status: "Eligible" }} onSaved={vi.fn()} />);

    await user.type(screen.getByLabelText("Donor reference"), "DONOR-21");
    const bag = screen.getByLabelText("Bag label");
    const samples = screen.getByLabelText("Sample labels");
    const confirmation = screen.getByLabelText("I confirmed the donor, bag and sample labels match.");
    const start = screen.getByRole("button", { name: "Start collection" });
    await user.type(bag, "BAG-21{Enter}");
    expect(samples).toHaveFocus();
    await user.keyboard("SAMPLE-21{Enter}SAMPLE-22{Enter}");
    expect(samples).toHaveValue("SAMPLE-21\nSAMPLE-22\n");

    await user.click(confirmation);
    await user.type(bag, "{Enter}");
    expect(api).not.toHaveBeenCalled();
    await user.keyboard("SAMPLE-23{Enter}");
    expect(confirmation).not.toBeChecked();
    await user.click(start);
    expect(api).not.toHaveBeenCalled();

    await user.click(confirmation);
    await user.click(start);
    expect(api).toHaveBeenCalledExactlyOnceWith("/attempts/21/collection/start", {
      method: "POST",
      body: { donor_reference: "DONOR-21", bag_reference: "BAG-21", samples: ["SAMPLE-21", "SAMPLE-22", "SAMPLE-23"], labels_confirmed: true },
    });
  });

  it("requires a failure reason and submits an unsuccessful collection outcome", async () => {
    const user = userEvent.setup();
    const onSaved = vi.fn();
    const updated = { id: 22, status: "Collection Failed" };
    api.mockResolvedValue({ data: { attempt: updated } });
    render(<CollectionControls attempt={{
      id: 22, status: "Collecting", blood_unit: { bag_reference: "BAG-22", samples: [{ sample_reference: "SAMPLE-22" }] },
    }} onSaved={onSaved} />);

    await user.selectOptions(screen.getByLabelText("Outcome"), "unsuccessful");
    await user.type(screen.getByLabelText("Collected volume (mL)"), "0");
    await user.type(screen.getByLabelText("Reason"), "Synthetic collection issue");
    await user.click(screen.getByRole("button", { name: "Save collection outcome" }));

    await waitFor(() => expect(api).toHaveBeenCalledWith("/attempts/22/collection/finish", {
      method: "POST",
      body: { outcome: "unsuccessful", volume_ml: "0", failure_reason: "Synthetic collection issue" },
    }));
    expect(onSaved).toHaveBeenCalledWith(updated, "Unsuccessful collection recorded. No stock was created.");
  });
});
