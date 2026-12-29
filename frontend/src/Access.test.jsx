import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter } from "react-router-dom";
import { afterEach, describe, expect, it, vi } from "vitest";
import App from "./App.jsx";

const networkRole = {
  id: 1,
  code: "network_administrator",
  display_name: "Network Administrator",
  scope: "system",
};
const receptionRole = {
  id: 2,
  code: "receptionist",
  display_name: "Receptionist",
  scope: "bank",
};
const bank = { id: 3, display_name: "Test Bank" };
const network = {
  user: { id: 1, name: "Network Manager", email: "manager@example.test" },
  assignments: [
    { id: 10, role: networkRole, blood_bank: null, hospital: null },
  ],
  active_assignment_id: 10,
  permissions: [
    "organizations.manage",
    "staff.view",
    "staff.create",
    "staff.update",
    "staff.remove",
  ],
};
const staff = {
  id: 8,
  name: "Test Receptionist",
  email: "reception@example.test",
  active: true,
  assignments: [
    {
      id: 20,
      role: receptionRole,
      blood_bank: bank,
      hospital: null,
      removed_at: null,
    },
  ],
};
const paged = (data) => ({
  data,
  meta: { page: 1, per_page: 20, total: data.length },
});
const response = (body, status = 200) => ({
  ok: status < 400,
  status,
  json: async () => body,
});

function renderApp(path, session = network, extra = {}) {
  const fetch = vi.fn(async (url, options = {}) => {
    const key = `${options.method || "GET"} ${url}`;
    if (extra[key]) return extra[key](options);
    if (url.endsWith("csrf-cookie")) return { status: 204 };
    if (url === "/api/v1/session")
      return session
        ? response({ data: session })
        : response({ error: { message: "Sign in required." } }, 401);
    if (url.startsWith("/api/v1/blood-banks")) return response(paged([bank]));
    if (url.startsWith("/api/v1/hospitals")) return response(paged([]));
    if (url.startsWith("/api/v1/staff")) return response(paged([staff]));
    if (url === "/api/v1/roles") return response({ data: [receptionRole] });
    throw new Error(`Unexpected mock request: ${key}`);
  });
  vi.stubGlobal("fetch", fetch);
  render(
    <MemoryRouter initialEntries={[path]}>
      <App />
    </MemoryRouter>,
  );
  return fetch;
}

afterEach(() => vi.unstubAllGlobals());

describe("access pages (mock HTTP, not integration)", () => {
  it("puts bank inventory in the sidebar and sends the chosen filters", async () => {
    const session = { ...network, permissions: ["inventory.view", "requests.bank"] };
    const fetch = renderApp("/bank/inventory", session, {
      "GET /api/v1/inventory/components?page=1": () => response(paged([])),
      "GET /api/v1/inventory/components?abo_group=AB&page=1": () => response(paged([])),
    });
    const sidebar = await screen.findByRole("navigation", { name: "Staff navigation" });
    expect(within(sidebar).getByRole("link", { name: "Inventory" })).toHaveAttribute("aria-current", "page");
    expect(within(sidebar).queryByRole("link", { name: /overview|workspaces|your workspace/i })).not.toBeInTheDocument();
    expect(within(screen.getByRole("banner")).getByRole("button", { name: "Sign out" })).toBeInTheDocument();

    const user = userEvent.setup();
    await user.selectOptions(await screen.findByLabelText("ABO group"), "AB");
    await user.click(screen.getByRole("button", { name: "Apply filters" }));
    await waitFor(() => expect(fetch.mock.calls.some(([url]) =>
      url === "/api/v1/inventory/components?abo_group=AB&page=1",
    )).toBe(true));
  });

  it("redirects unauthenticated staff access to the real sign-in form", async () => {
    renderApp("/staff", null);
    expect(
      await screen.findByRole("button", { name: "Sign in" }),
    ).toBeInTheDocument();
  });

  it("uses the server session after sign-in and stores no password or token", async () => {
    const user = userEvent.setup();
    const fetch = renderApp("/sign-in", null, {
      "POST /api/v1/login": async () => response({ data: network }),
    });
    await user.type(
      screen.getByLabelText("Work email"),
      "manager@example.test",
    );
    await user.type(screen.getByLabelText("Password"), "private-example");
    await user.click(screen.getByRole("button", { name: "Sign in" }));
    expect(
      await screen.findByRole("heading", { name: "Hello, Network Manager." }),
    ).toBeInTheDocument();
    const request = fetch.mock.calls.find(([url]) => url.endsWith("/login"));
    expect(JSON.parse(request[1].body)).toEqual({
      email: "manager@example.test",
      password: "private-example",
    });
    expect(request[1].credentials).toBe("same-origin");
    expect(localStorage.length).toBe(0);
    expect(sessionStorage.length).toBe(0);
  });

  it("requires an explicit assignment choice and accepts only server-returned permissions", async () => {
    const user = userEvent.setup();
    const noContext = {
      ...network,
      active_assignment_id: null,
      permissions: [],
      assignments: [
        ...network.assignments,
        { id: 11, role: receptionRole, blood_bank: bank, hospital: null },
      ],
    };
    const fetch = renderApp("/workspace", noContext, {
      "POST /api/v1/context": async () =>
        response({
          data: { ...noContext, active_assignment_id: 11, permissions: [] },
        }),
    });
    await screen.findByLabelText("Workspace");
    await user.selectOptions(screen.getByLabelText("Workspace"), "11");
    await user.click(screen.getByRole("button", { name: "Use workspace" }));
    await screen.findByRole("heading", { name: "Your assignment is active" });
    expect(
      JSON.parse(
        fetch.mock.calls.find(([url]) => url.endsWith("/context"))[1].body,
      ),
    ).toEqual({ assignment_id: 11 });
    expect(
      screen.queryByRole("link", { name: "Staff" }),
    ).not.toBeInTheDocument();
  });

  it("registers an organization through the API and shows its distinct success meaning", async () => {
    const user = userEvent.setup();
    const fetch = renderApp("/organizations", network, {
      "POST /api/v1/blood-banks": async () =>
        response({ data: { id: 5 } }, 201),
    });
    await screen.findByText("Test Bank");
    await user.type(screen.getByLabelText("Bank name"), "New Bank");
    await user.type(screen.getByLabelText("Address"), "Example Street");
    await user.type(screen.getByLabelText("Latitude"), "33.5");
    await user.type(screen.getByLabelText("Longitude"), "36.3");
    await user.click(
      screen.getByRole("button", { name: "Register blood bank" }),
    );
    expect(await screen.findByRole("status")).toHaveTextContent(
      "No staff account was created",
    );
    expect(
      JSON.parse(
        fetch.mock.calls.find(
          ([url, options]) =>
            url.endsWith("/blood-banks") && options.method === "POST",
        )[1].body,
      ),
    ).toMatchObject({
      display_name: "New Bank",
      latitude: 33.5,
      longitude: 36.3,
    });
  });

  it("shows field errors and keeps entered organization values after a rejected write", async () => {
    const user = userEvent.setup();
    renderApp("/organizations", network, {
      "POST /api/v1/blood-banks": async () =>
        response(
          {
            error: {
              message: "Please correct the indicated fields.",
              fields: { display_name: ["This name is already registered."] },
            },
          },
          422,
        ),
    });
    await user.type(await screen.findByLabelText("Bank name"), "Existing Bank");
    await user.type(screen.getByLabelText("Address"), "Example Street");
    await user.type(screen.getByLabelText("Latitude"), "33");
    await user.type(screen.getByLabelText("Longitude"), "36");
    await user.click(
      screen.getByRole("button", { name: "Register blood bank" }),
    );
    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent("This name is already registered");
    expect(screen.getByLabelText("Bank name")).toHaveValue("Existing Bank");
    await waitFor(() => expect(alert).toHaveFocus());
  });

  it("keeps a staff retrieval failure distinct from an empty list", async () => {
    renderApp("/staff", network, {
      "GET /api/v1/staff?page=1": async () =>
        response(
          { error: { message: "Staff accounts could not be loaded." } },
          503,
        ),
    });
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "could not be loaded",
    );
    expect(
      screen.queryByText("No staff accounts in this scope."),
    ).not.toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Try again" }),
    ).toBeInTheDocument();
  });

  it("cancels assignment removal without sending a mutation", async () => {
    const user = userEvent.setup();
    const fetch = renderApp("/staff");
    await user.click(
      await screen.findByRole("button", {
        name: /Remove assignment for Test Receptionist/,
      }),
    );
    const confirmation = screen.getByRole("region", {
      name: "Confirm assignment removal",
    });
    await user.click(
      within(confirmation).getByRole("button", { name: "Keep assignment" }),
    );
    expect(
      fetch.mock.calls.some(([, options]) => options.method === "DELETE"),
    ).toBe(false);
  });

  it("does not expose network update controls to a bank manager", async () => {
    const manager = {
      ...network,
      permissions: ["staff.view", "staff.create", "staff.remove"],
      assignments: [
        {
          id: 10,
          role: { ...receptionRole, display_name: "Blood Bank Administrator" },
          blood_bank: bank,
          hospital: null,
        },
      ],
    };
    renderApp("/staff", manager);
    await screen.findByText("Test Receptionist");
    expect(
      screen.queryByRole("button", { name: "Update Test Receptionist" }),
    ).not.toBeInTheDocument();
    expect(
      screen.queryByRole("link", { name: "Organizations" }),
    ).not.toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Add staff" }),
    ).toBeInTheDocument();
  });

  it("updates account details after assignment removal without restoring access", async () => {
    const user = userEvent.setup();
    const formerStaff = {
      ...staff,
      assignments: [
        { ...staff.assignments[0], removed_at: "2026-11-07T00:00:00Z" },
      ],
    };
    const fetch = renderApp("/staff", network, {
      "GET /api/v1/staff?page=1": async () => response(paged([formerStaff])),
      "PATCH /api/v1/staff/8": async () => response({ data: formerStaff }),
    });
    await user.click(
      await screen.findByRole("button", { name: "Update Test Receptionist" }),
    );
    await user.clear(screen.getByLabelText("Full name"));
    await user.type(screen.getByLabelText("Full name"), "Updated Receptionist");
    await user.click(screen.getByRole("button", { name: "Save changes" }));
    await screen.findByText("Staff account updated.");
    const request = fetch.mock.calls.find(
      ([url, options]) =>
        url === "/api/v1/staff/8" && options.method === "PATCH",
    );
    expect(JSON.parse(request[1].body)).toEqual({
      name: "Updated Receptionist",
      email: "reception@example.test",
      active: true,
    });
    expect(
      screen.getByText("Removed · retained in history"),
    ).toBeInTheDocument();
  });

  it("offers bank HRM removal only for specialist assignments, not protected bank roles", async () => {
    const manager = {
      ...network,
      permissions: ["staff.view", "staff.create", "staff.remove"],
      assignments: [
        {
          id: 10,
          role: {
            id: 3,
            code: "bank_hrm",
            display_name: "Blood Bank HRM",
            scope: "bank",
          },
          blood_bank: bank,
          hospital: null,
        },
      ],
    };
    const protectedStaff = ["bank_hrm", "bank_administrator"].map(
      (code, index) => ({
        ...staff,
        id: 30 + index,
        name: code === "bank_hrm" ? "Bank HR Manager" : "Bank Administrator",
        assignments: [
          {
            ...staff.assignments[0],
            id: 40 + index,
            role: {
              ...receptionRole,
              id: 50 + index,
              code,
              display_name: code,
            },
          },
        ],
      }),
    );
    renderApp("/staff", manager, {
      "GET /api/v1/staff?page=1": async () =>
        response(paged([staff, ...protectedStaff])),
    });
    expect(
      await screen.findByRole("button", {
        name: /Remove assignment for Test Receptionist/,
      }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("button", {
        name: /Remove assignment for Bank HR Manager/,
      }),
    ).not.toBeInTheDocument();
    expect(
      screen.queryByRole("button", {
        name: /Remove assignment for Bank Administrator/,
      }),
    ).not.toBeInTheDocument();
  });
});
