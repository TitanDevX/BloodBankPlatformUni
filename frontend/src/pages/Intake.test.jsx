import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { api, ApiError } from "../lib/api.js";
import Donors from "./Donors.jsx";
import DonorForm from "./DonorForm.jsx";
import AttemptQueue from "./AttemptQueue.jsx";
import AttemptDetails from "./AttemptDetails.jsx";
import EligibilityForm from "./EligibilityForm.jsx";
import VisitTicket from "./VisitTicket.jsx";
import CollectionLabelSheet from "./CollectionLabelSheet.jsx";

vi.mock("../lib/api.js", async (original) => ({
  ...(await original()),
  api: vi.fn(),
}));
const donor = {
  id: 12,
  donor_reference: "DONOR-12",
  full_name: "Test Donor",
  date_of_birth: "1990-03-10",
  national_id: "ID-12",
  phone: "+963 1234567",
  address: "Test address",
};
const attempt = {
  id: 42,
  donation_reference: "VISIT-42",
  status: "Pending",
  donor,
  assessment: null,
};
const page = (data) => ({
  data,
  meta: { page: 1, per_page: 20, total: data.length },
});
function renderPage(component, path = "/") {
  return render(
    <MemoryRouter initialEntries={[path]}>{component}</MemoryRouter>,
  );
}
beforeEach(() => {
  api.mockReset();
});
afterEach(() => vi.restoreAllMocks());

describe("donor intake components (mock HTTP, not integration)", () => {
  it("requires human confirmation and does not create an attempt from a search or profile read", async () => {
    api.mockImplementation(async (path) =>
      path.startsWith("/donors?")
        ? page([donor])
        : { data: { donor, attempts: [] } },
    );
    renderPage(<Donors />);
    const user = userEvent.setup();
    await user.type(screen.getByLabelText("Search donor profiles"), "Test");
    await user.click(
      screen.getByRole("button", { name: "Search", exact: true }),
    );
    await user.click(
      await screen.findByRole("button", { name: "View donor Test Donor" }),
    );
    const create = await screen.findByRole("button", {
      name: "Register donation attempt",
    });
    expect(create).toBeDisabled();
    expect(api.mock.calls.every(([, options]) => !options?.method)).toBe(true);
    await user.click(
      screen.getByLabelText("I have confirmed this donor’s identity"),
    );
    expect(create).toBeEnabled();
  });

  it("shows multiple matches without selecting or merging one", async () => {
    api.mockResolvedValue(
      page([
        donor,
        {
          ...donor,
          id: 13,
          donor_reference: "DONOR-13",
          full_name: "Test Donor Two",
        },
      ]),
    );
    renderPage(<Donors />);
    const user = userEvent.setup();
    await user.type(screen.getByLabelText("Search donor profiles"), "Test");
    await user.click(
      screen.getByRole("button", { name: "Search", exact: true }),
    );
    expect(await screen.findByText(/Several profiles match/)).toBeVisible();
    expect(
      screen.queryByRole("button", { name: "Register donation attempt" }),
    ).not.toBeInTheDocument();
    expect(api).toHaveBeenCalledTimes(1);
  });

  it("distinguishes failed search from no matches", async () => {
    api.mockRejectedValue(new ApiError("Donor search is unavailable.", 503));
    renderPage(<Donors />);
    const user = userEvent.setup();
    await user.type(screen.getByLabelText("Search donor profiles"), "Test");
    await user.click(
      screen.getByRole("button", { name: "Search", exact: true }),
    );
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Donor search is unavailable.",
    );
    expect(
      screen.queryByText("No matching donor profiles."),
    ).not.toBeInTheDocument();
    await waitFor(() => expect(screen.getByRole("alert")).toHaveFocus());
  });

  it("explains exact-ID reuse and still requires identity confirmation", async () => {
    api.mockImplementation(async (path, options) =>
      options?.method === "POST"
        ? { data: { donor, existing: true } }
        : { data: { donor, attempts: [] } },
    );
    renderPage(<Donors />);
    const user = userEvent.setup();
    await user.click(screen.getByRole("button", { name: "Register donor" }));
    await user.type(screen.getByLabelText("Full name"), "Test Donor");
    await user.type(screen.getByLabelText("Date of birth"), "1990-03-10");
    await user.type(screen.getByLabelText("National ID"), "ID-12");
    await user.type(screen.getByLabelText("Phone"), "+963 1234567");
    await user.type(screen.getByLabelText("Address"), "Test address");
    await user.click(screen.getByRole("button", { name: "Save donor" }));
    expect(await screen.findByRole("status")).toHaveTextContent(
      "An existing profile was found.",
    );
    expect(
      await screen.findByRole("button", { name: "Register donation attempt" }),
    ).toBeDisabled();
  });

  it("requires national ID and address before submitting a new donor", async () => {
    api.mockResolvedValue({ data: { donor } });
    renderPage(<DonorForm onSaved={vi.fn()} onCancel={vi.fn()} />);
    const user = userEvent.setup();
    const nationalId = screen.getByLabelText("National ID");
    const address = screen.getByLabelText("Address");
    const save = screen.getByRole("button", { name: "Save donor" });
    expect(nationalId).toBeRequired();
    expect(address).toBeRequired();
    await user.type(screen.getByLabelText("Full name"), donor.full_name);
    await user.type(screen.getByLabelText("Date of birth"), donor.date_of_birth);
    await user.type(screen.getByLabelText("Phone"), donor.phone);
    await user.click(save);
    expect(api).not.toHaveBeenCalled();
    await user.type(nationalId, "0");
    await user.click(save);
    expect(api).not.toHaveBeenCalled();
    await user.type(address, donor.address);
    await user.click(save);
    expect(api).toHaveBeenCalledExactlyOnceWith("/donors", {
      method: "POST",
      body: expect.objectContaining({ national_id: "0", address: donor.address }),
    });
  });

  it("edits identity/contact when historical national ID and address are absent and cancel causes no request", async () => {
    const saved = vi.fn();
    const cancelled = vi.fn();
    api.mockResolvedValue({ data: { donor } });
    renderPage(
      <DonorForm donor={{ ...donor, national_id: null, address: null }} onSaved={saved} onCancel={cancelled} />,
    );
    const user = userEvent.setup();
    await user.clear(screen.getByLabelText("Phone"));
    await user.type(screen.getByLabelText("Phone"), "+963 7654321");
    await user.click(screen.getByRole("button", { name: "Save donor" }));
    expect(api).toHaveBeenCalledWith("/donors/12", {
      method: "PATCH",
      body: {
        full_name: donor.full_name,
        date_of_birth: donor.date_of_birth,
        national_id: null,
        phone: "+963 7654321",
        address: null,
      },
    });
    await user.click(screen.getByRole("button", { name: "Cancel" }));
    expect(cancelled).toHaveBeenCalledOnce();
    expect(api).toHaveBeenCalledOnce();
  });

  it("does not reveal an attempt identity after a generic cross-bank conflict", async () => {
    api.mockImplementation(async (path, options) => {
      if (options?.method === "POST")
        throw new ApiError("An active donation attempt already exists.", 409);
      return path.startsWith("/donors?")
        ? page([donor])
        : { data: { donor, attempts: [] } };
    });
    renderPage(<Donors />);
    const user = userEvent.setup();
    await user.type(screen.getByLabelText("Search donor profiles"), "Test");
    await user.click(
      screen.getByRole("button", { name: "Search", exact: true }),
    );
    await user.click(
      await screen.findByRole("button", { name: "View donor Test Donor" }),
    );
    await user.click(
      await screen.findByLabelText("I have confirmed this donor’s identity"),
    );
    await user.click(
      screen.getByRole("button", { name: "Register donation attempt" }),
    );
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "An active donation attempt already exists.",
    );
    expect(screen.queryByText("VISIT-42")).not.toBeInTheDocument();
  });

  it("makes the screening queue usable without any printed ticket", async () => {
    api.mockResolvedValue(page([attempt]));
    renderPage(<AttemptQueue session={{ permissions: ["screening.manage"] }} />);
    expect(
      await screen.findByRole("link", { name: "Open attempt VISIT-42" }),
    ).toHaveAttribute("href", "/attempts/42");
    expect(
      screen.getByText(/A printed ticket or scanner is never required/),
    ).toBeVisible();
    expect(api).toHaveBeenCalledWith("/attempts?queue=screening&page=1");
  });

  it("does not offer screening controls to reception staff", async () => {
    api.mockResolvedValue({ data: { attempt } });
    renderPage(
      <Routes>
        <Route
          path="/attempts/:id"
          element={
            <AttemptDetails session={{ permissions: ["attempts.view"] }} />
          }
        />
      </Routes>,
      "/attempts/42",
    );
    expect(
      await screen.findByRole("link", { name: "Prepare ticket" }),
    ).toBeVisible();
    expect(
      screen.queryByRole("button", { name: "Record eligibility decision" }),
    ).not.toBeInTheDocument();
  });

  it("confirms a newly created attempt after successful registration, not merely opening a detail", async () => {
    api.mockImplementation(async (path, options) => {
      if (options?.method === "POST")
        return { data: { attempt, existing: false } };
      if (path === "/attempts/42") return { data: { attempt } };
      return path.startsWith("/donors?")
        ? page([donor])
        : { data: { donor, attempts: [] } };
    });
    renderPage(
      <Routes>
        <Route path="/" element={<Donors />} />
        <Route
          path="/attempts/:id"
          element={
            <AttemptDetails session={{ permissions: ["attempts.view"] }} />
          }
        />
      </Routes>,
    );
    const user = userEvent.setup();
    await user.type(screen.getByLabelText("Search donor profiles"), "Test");
    await user.click(
      screen.getByRole("button", { name: "Search", exact: true }),
    );
    await user.click(
      await screen.findByRole("button", { name: "View donor Test Donor" }),
    );
    await user.click(
      await screen.findByLabelText("I have confirmed this donor’s identity"),
    );
    await user.click(
      screen.getByRole("button", { name: "Register donation attempt" }),
    );
    expect(await screen.findByRole("status")).toHaveTextContent(
      "Donation attempt registered and added to the screening queue.",
    );
  });

  it("does not claim registration when an existing attempt is opened directly", async () => {
    api.mockResolvedValue({ data: { attempt } });
    renderPage(
      <Routes>
        <Route
          path="/attempts/:id"
          element={
            <AttemptDetails session={{ permissions: ["attempts.view"] }} />
          }
        />
      </Routes>,
      "/attempts/42",
    );
    await screen.findByRole("link", { name: "Prepare ticket" });
    expect(
      screen.queryByText(
        "Donation attempt registered and added to the screening queue.",
      ),
    ).not.toBeInTheDocument();
  });
});

async function fillAssessment(user) {
  await user.type(screen.getByLabelText("Weight (kg)"), "70");
  await user.type(screen.getByLabelText("Hemoglobin (g/dL)"), "13.5");
  await user.type(
    screen.getByLabelText("Systolic blood pressure (mmHg)"),
    "120",
  );
  await user.type(
    screen.getByLabelText("Diastolic blood pressure (mmHg)"),
    "80",
  );
  await user.type(screen.getByLabelText("Pulse (beats/min)"), "72");
  await user.type(screen.getByLabelText("Temperature (°C)"), "37");
}
describe("manual screening and optional ticket (mock HTTP)", () => {
  it("saves the screening ABO and RhD and shows them in the assessment", async () => {
    api.mockResolvedValueOnce({ data: { attempt } }).mockResolvedValueOnce({
      data: { attempt: {
        ...attempt,
        status: "Eligible",
        assessment: { final_decision: "Eligible", answers: { abo_group: "AB", rh_factor: "-" } },
      } },
    });
    renderPage(
      <Routes>
        <Route path="/attempts/:id" element={<AttemptDetails session={{ permissions: ["screening.manage"] }} />} />
      </Routes>,
      "/attempts/42",
    );
    const user = userEvent.setup();
    await user.click(await screen.findByRole("button", { name: "Record eligibility decision" }));
    await fillAssessment(user);
    await user.selectOptions(screen.getByLabelText("ABO blood group"), "AB");
    await user.selectOptions(screen.getByLabelText("RhD"), "-");
    await user.click(screen.getByRole("button", { name: "Save eligibility decision" }));

    expect(api).toHaveBeenLastCalledWith("/attempts/42/assessment", {
      method: "POST",
      body: expect.objectContaining({ answers: { notes: "", abo_group: "AB", rh_factor: "-" } }),
    });
    expect(await screen.findByText("Screening ABO: AB")).toBeVisible();
    expect(screen.getByText("Screening RhD: Negative")).toBeVisible();
    expect(screen.getByRole("link", { name: "Print collection labels" }))
      .toHaveAttribute("href", "/attempts/42/collection/labels");
  });

  it("keeps historical answers readable when typing keys contain an older free-form value", async () => {
    api.mockResolvedValue({
      data: { attempt: {
        ...attempt,
        status: "Eligible",
        assessment: { final_decision: "Eligible", answers: { abo_group: { note: "Unknown" }, rh_factor: "Unknown" } },
      } },
    });
    renderPage(
      <Routes>
        <Route path="/attempts/:id" element={<AttemptDetails session={{ permissions: ["screening.manage"] }} />} />
      </Routes>,
      "/attempts/42",
    );

    expect(await screen.findByRole("heading", { name: "Recorded eligibility decision" })).toBeVisible();
    expect(screen.queryByText(/Screening ABO|Screening RhD/)).not.toBeInTheDocument();
  });

  it("submits the manual decision without inventing clinical cutoffs", async () => {
    api.mockResolvedValue({
      data: { attempt: { ...attempt, status: "Eligible" } },
    });
    const saved = vi.fn();
    renderPage(
      <EligibilityForm attempt={attempt} onSaved={saved} onCancel={() => {}} />,
    );
    const user = userEvent.setup();
    await fillAssessment(user);
    await user.click(
      screen.getByRole("button", { name: "Save eligibility decision" }),
    );
    expect(api).toHaveBeenCalledWith(
      "/attempts/42/assessment",
      expect.objectContaining({
        method: "POST",
        body: expect.objectContaining({
          final_decision: "Eligible",
          weight_kg: 70,
          answers: { notes: "" },
        }),
      }),
    );
    expect(api.mock.calls[0][1].body).not.toHaveProperty("deferral_type");
    expect(saved).toHaveBeenCalledWith(
      expect.objectContaining({ status: "Eligible" }),
    );
  });

  it("requires a deferral reason and removes the date for permanent deferral", async () => {
    api.mockResolvedValue({ data: { attempt } });
    renderPage(
      <EligibilityForm
        attempt={attempt}
        onSaved={() => {}}
        onCancel={() => {}}
      />,
    );
    const user = userEvent.setup();
    await fillAssessment(user);
    await user.selectOptions(screen.getByLabelText("Decision"), "Deferred");
    await user.selectOptions(
      screen.getByLabelText("Deferral type"),
      "permanent",
    );
    expect(screen.queryByLabelText("Deferral until")).not.toBeInTheDocument();
    await user.click(
      screen.getByRole("button", { name: "Save eligibility decision" }),
    );
    expect(api).not.toHaveBeenCalled();
    await user.type(
      screen.getByLabelText("Deferral reason"),
      "Manually recorded reason",
    );
    await user.click(
      screen.getByRole("button", { name: "Save eligibility decision" }),
    );
    expect(api.mock.calls[0][1].body).toEqual(
      expect.objectContaining({
        final_decision: "Deferred",
        deferral_type: "permanent",
        deferral_reason: "Manually recorded reason",
      }),
    );
    expect(api.mock.calls[0][1].body).not.toHaveProperty("deferral_until");
  });

  it("renders a QR code for the same visit and reports print failure without writes", async () => {
    api.mockResolvedValue({
      data: {
        attempt_id: 42,
        donation_reference: "VISIT-42",
        bank_name: "Test Bank",
        donor_name: "Test Donor",
      },
    });
    vi.spyOn(window, "print").mockImplementation(() => {
      throw new Error("Simulated unavailable printer");
    });
    renderPage(
      <Routes>
        <Route path="/attempts/:id/ticket" element={<VisitTicket />} />
      </Routes>,
      "/attempts/42/ticket",
    );
    const image = await screen.findByRole("img", {
      name: "QR code for VISIT-42",
    });
    expect(image.querySelector("path").getAttribute("d").length).toBeGreaterThan(100);
    expect(screen.getByText("VISIT-42", { exact: true })).toBeVisible();
    await userEvent.click(screen.getByRole("button", { name: "Print ticket" }));
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Printing could not be started",
    );
    expect(
      screen.getByRole("link", { name: "← Donation queues" }),
    ).toHaveAttribute("href", "/attempts");
    expect(screen.getByRole("button", { name: "Print ticket" })).toBeEnabled();
    expect(api).toHaveBeenCalledOnce();
    expect(api).toHaveBeenCalledWith("/attempts/42/ticket");
  });

  it("does not claim physical print completion when the browser dialog is invoked", async () => {
    api.mockResolvedValue({
      data: {
        attempt_id: 42,
        donation_reference: "VISIT-42",
        bank_name: "Test Bank",
        donor_name: "Test Donor",
      },
    });
    vi.spyOn(window, "print").mockImplementation(() => {});
    renderPage(
      <Routes>
        <Route path="/attempts/:id/ticket" element={<VisitTicket />} />
      </Routes>,
      "/attempts/42/ticket",
    );
    await screen.findByRole("img");
    await userEvent.click(screen.getByRole("button", { name: "Print ticket" }));
    expect(await screen.findByRole("status")).toHaveTextContent(
      "Print dialog requested. Check the printer for completion.",
    );
  });
});

describe("collection QR label sheet (mock HTTP)", () => {
  it("uses the chosen sample count and prints the current read-only preview", async () => {
    const labels = (count) => ({
      data: {
        donation_reference: "VISIT-42",
        bag_reference: "BBP1:42:B",
        sample_references: Array.from({ length: count }, (_, index) => `BBP1:42:S0${index + 1}`),
      },
    });
    api.mockResolvedValueOnce(labels(4)).mockResolvedValueOnce(labels(2));
    const print = vi.spyOn(window, "print").mockImplementation(() => {});
    renderPage(
      <Routes>
        <Route path="/attempts/:id/collection/labels" element={<CollectionLabelSheet />} />
      </Routes>,
      "/attempts/42/collection/labels",
    );
    expect(await screen.findByRole("img", { name: "QR code for BBP1:42:S04" })).toBeVisible();
    const user = userEvent.setup();
    const count = screen.getByLabelText("Number of sample labels");
    await user.clear(count);
    await user.type(count, "2");
    expect(screen.getByRole("button", { name: "Print labels" })).toBeDisabled();
    await user.click(screen.getByRole("button", { name: "Prepare labels" }));
    expect(await screen.findByRole("img", { name: "QR code for BBP1:42:B" })).toBeVisible();
    expect(screen.getAllByRole("img")).toHaveLength(3);
    expect(screen.getByText("BBP1:42:S02", { exact: true })).toBeVisible();
    await user.click(screen.getByRole("button", { name: "Print labels" }));
    expect(print).toHaveBeenCalledOnce();
    expect(screen.getByRole("status")).toHaveTextContent("Print dialog requested");
    expect(api.mock.calls).toEqual([
      ["/attempts/42/collection/labels?sample_count=4"],
      ["/attempts/42/collection/labels?sample_count=2"],
    ]);
  });
});
