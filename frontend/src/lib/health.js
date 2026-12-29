export async function readHealth(path, signal) {
  const response = await fetch(path, {
    signal,
    headers: { Accept: "application/json" },
    credentials: "same-origin",
  });
  if (!response.ok) throw new Error("Connection unavailable");
  const body = await response.json();
  const valid =
    body?.data?.status === "ok" &&
    (path === "/api/v1/health"
      ? body.data.service === "blood-bank-api" && body.data.database === "ok"
      : ["forecast-model", "forecast-stub"].includes(body.data.service) &&
        body.data.schema_version === "foundation-v1");
  if (!valid) throw new Error("Connection unavailable");
  return body.data;
}
