"""Phase 2 transport stub. No model, persistence or database access."""
import argparse
import json
import os
import hmac
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from uuid import uuid4

SCHEMA_VERSION = "foundation-v1"


class Handler(BaseHTTPRequestHandler):
    server_version = "ForecastFoundation/1"
    sys_version = ""

    def respond(self, status, payload):
        data = json.dumps(payload, allow_nan=False).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.end_headers()
        self.wfile.write(data)

    def error(self, status, code, message):
        self.respond(status, {"error": {"code": code, "message": message, "fields": {}},
                              "request_id": str(uuid4())})

    def do_GET(self):
        if self.path == "/health":
            token = os.environ.get("FORECAST_SERVICE_TOKEN", "")
            if not token:
                self.error(503, "SERVICE_UNCONFIGURED", "Service authentication is not configured.")
                return
            if not hmac.compare_digest(self.headers.get("Authorization", ""), "Bearer " + token):
                self.error(401, "UNAUTHENTICATED", "Service authentication required.")
                return
            self.respond(200, {"data": {"service": "forecast-stub", "status": "ok",
                                        "schema_version": SCHEMA_VERSION}})
        else:
            self.error(404, "NOT_FOUND", "Resource not found.")

    def do_POST(self):
        # Deliberately never read/log training history or manufacture forecasts.
        self.close_connection = True
        if self.path == "/v1/forecasts":
            self.error(503, "FORECAST_NOT_IMPLEMENTED", "Forecast generation is not available in the foundation phase.")
        else:
            self.error(404, "NOT_FOUND", "Resource not found.")

    def log_message(self, format, *args):
        # No query strings, headers, request bodies or patient data in logs.
        pass


def create_server(host="127.0.0.1", port=8900):
    return ThreadingHTTPServer((host, port), Handler)


if __name__ == "__main__":
    # Optional private local configuration; never log its values.
    config_path = os.environ.get("FORECAST_ENV_FILE")
    if config_path:
        from pathlib import Path
        for line in Path(config_path).read_text().splitlines():
            if line.startswith("FORECAST_SERVICE_TOKEN="):
                os.environ.setdefault("FORECAST_SERVICE_TOKEN", line.split("=", 1)[1])
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--host", default="127.0.0.1")
    parser.add_argument("--port", type=int, default=8900)
    args = parser.parse_args()
    with create_server(args.host, args.port) as server:
        print(f"Forecast foundation listening at http://{args.host}:{args.port}", flush=True)
        try:
            server.serve_forever()
        except KeyboardInterrupt:
            pass
