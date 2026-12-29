import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter } from "react-router-dom";
import { afterEach, describe, expect, it, vi } from "vitest";
import App from "./App.jsx";

// Component tests use mocked HTTP only; real-stack evidence belongs to tests/foundation.
function renderApp(path = "/") {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <App />
    </MemoryRouter>,
  );
}
afterEach(() => vi.unstubAllGlobals());

describe("staff shell (mock HTTP)", () => {
  it("redirects the home page to staff sign-in without an overview link", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => ({
      ok: false,
      status: 401,
      json: async () => ({ error: { message: "Sign in required." } }),
    })));
    renderApp();
    expect(await screen.findByRole("heading", { name: "Staff sign-in" })).toBeInTheDocument();
    expect(screen.queryByRole("link", { name: /overview|workspaces|your workspace/i })).not.toBeInTheDocument();
  });

  it("labels sign-in inputs and reports server denial without persisting credentials", async () => {
    const fetch = vi.fn(async (path) =>
      path.endsWith("csrf-cookie")
        ? { status: 204 }
        : {
            ok: false,
            status: 401,
            json: async () => ({
              error: { message: "The credentials are incorrect." },
            }),
          },
    );
    vi.stubGlobal("fetch", fetch);
    const user = userEvent.setup();
    renderApp("/sign-in");
    await user.type(screen.getByLabelText("Work email"), "preview@example.org");
    await user.type(screen.getByLabelText("Password"), "example-only");
    await user.click(screen.getByRole("button", { name: "Sign in" }));
    const message = await screen.findByRole("alert");
    expect(message).toHaveTextContent("The credentials are incorrect.");
    await waitFor(() => expect(message).toHaveFocus());
    expect(fetch.mock.calls.some((call) => call[0] === "/api/v1/login")).toBe(
      true,
    );
    expect(localStorage.length).toBe(0);
  });

  it("shows one account picker button when local accounts are unavailable", async () => {
    const fetch = vi.fn(async (url) => {
      if (url === "/api/v1/local-accounts") {
        return {
          ok: false,
          status: 404,
          json: async () => ({ error: { message: "Not found." } }),
        };
      }
      return {
        ok: false,
        status: 401,
        json: async () => ({ error: { message: "Sign in required." } }),
      };
    });
    vi.stubGlobal("fetch", fetch);
    const user = userEvent.setup();
    renderApp("/sign-in");

    const switchButton = await screen.findByRole("button", { name: "Switch account" });
    expect(switchButton).toBeInTheDocument();
    await user.click(switchButton);
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Local demo accounts are unavailable.",
    );
    expect(screen.getAllByRole("button", { name: "Switch account" })).toHaveLength(1);
    expect(screen.queryByRole("button", { name: "Hospital Staff" })).not.toBeInTheDocument();
  });

  it("opens the selected actor from the single account picker", async () => {
    const hospitalSession = {
      user: { id: 15, name: "Hospital Staff (demo)", email: "demo@example.invalid" },
      assignments: [],
      active_assignment_id: null,
      permissions: [],
    };
    const fetch = vi.fn(async (url) => {
      if (url === "/api/v1/csrf-cookie") return { status: 204 };
      if (url === "/api/v1/local-accounts") {
        return {
          ok: true,
          status: 200,
          json: async () => ({
            data: [
              { actor: "hospital_staff", name: "Hospital Staff" },
              { actor: "inventory_staff", name: "Inventory Staff" },
            ],
          }),
        };
      }
      if (url === "/api/v1/local-accounts/hospital_staff") {
        return { ok: true, status: 200, json: async () => ({ data: hospitalSession }) };
      }
      return {
        ok: false,
        status: 401,
        json: async () => ({ error: { message: "Sign in required." } }),
      };
    });
    vi.stubGlobal("fetch", fetch);
    const user = userEvent.setup();
    renderApp("/sign-in");

    await user.click(await screen.findByRole("button", { name: "Switch account" }));
    await user.selectOptions(await screen.findByLabelText("Choose account"), "hospital_staff");
    await user.click(screen.getByRole("button", { name: "Open account" }));

    expect(await screen.findByRole("heading", { name: "Hello, Hospital Staff (demo)." })).toBeInTheDocument();
    expect(fetch.mock.calls.some(([url]) => url === "/api/v1/local-accounts/hospital_staff")).toBe(true);
  });

  it("shows a missing demo seed error inside the account picker", async () => {
    vi.stubGlobal("fetch", vi.fn(async (url) => {
      if (url === "/api/v1/csrf-cookie") return { status: 204 };
      if (url === "/api/v1/local-accounts") {
        return { ok: true, json: async () => ({
          data: [{ actor: "bank_administrator", name: "Bank Administrator" }],
        }) };
      }
      if (url === "/api/v1/local-accounts/bank_administrator") {
        return { ok: false, status: 409, json: async () => ({
          error: { message: "Demo accounts have not been seeded. Run access:demo-accounts." },
        }) };
      }
      return { ok: false, status: 401, json: async () => ({}) };
    }));
    const user = userEvent.setup();
    renderApp("/sign-in");
    await user.click(await screen.findByRole("button", { name: "Switch account" }));
    await user.selectOptions(await screen.findByLabelText("Choose account"), "bank_administrator");
    await user.click(screen.getByRole("button", { name: "Open account" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("Run access:demo-accounts");
  });

  it("provides recoverable navigation for an unknown page", () => {
    renderApp("/missing");
    expect(
      screen.getByRole("heading", { name: "Let’s get you back." }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Return home" }),
    ).toHaveAttribute("href", "/");
  });
});
