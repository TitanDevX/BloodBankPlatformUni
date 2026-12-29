export class ApiError extends Error {
  constructor(message, status, fields = {}) {
    super(message);
    this.status = status;
    this.fields = fields;
  }
}

// Browser session cookies stay in the browser; no token or password is saved.
export async function api(path, options = {}) {
  const method = options.method || "GET";
  const headers = { Accept: "application/json" };
  Object.assign(headers, options.headers || {});
  if (method !== "GET") {
    let bootstrap;
    try {
      bootstrap = await fetch("/api/v1/csrf-cookie", {
        credentials: "same-origin",
        signal: AbortSignal.timeout(10000),
      });
    } catch {
      throw new ApiError(
        "The connection could not be completed. Please try again.",
        0,
      );
    }
    if (bootstrap.status !== 204)
      throw new ApiError(
        "Your session could not be prepared. Please try again.",
        bootstrap.status,
      );
    const cookie = document.cookie
      .split("; ")
      .find((item) => item.startsWith("XSRF-TOKEN="));
    if (cookie) headers["X-XSRF-TOKEN"] = decodeURIComponent(cookie.slice(11));
    headers["Content-Type"] = "application/json";
  }
  let response;
  try {
    response = await fetch(`/api/v1${path}`, {
      method,
      credentials: "same-origin",
      headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
      signal: AbortSignal.timeout(10000),
    });
  } catch {
    throw new ApiError(
      "The connection could not be completed. Please try again.",
      0,
    );
  }
  if (response.status === 204) return null;
  let body;
  try {
    body = await response.json();
  } catch {
    throw new ApiError(
      "The server returned an unreadable response. Please try again.",
      response.status,
    );
  }
  if (!response.ok) {
    throw new ApiError(
      body.error?.message || "The request could not be completed.",
      response.status,
      body.error?.fields,
    );
  }
  return body;
}

export function sessionData(body) {
  const session = body?.data;
  if (
    !session?.user ||
    !Array.isArray(session.assignments) ||
    !Array.isArray(session.permissions)
  ) {
    throw new ApiError(
      "Your session could not be checked. Please sign in again.",
      0,
    );
  }
  return session;
}
