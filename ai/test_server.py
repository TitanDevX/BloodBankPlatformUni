import json
import threading
import unittest
import os
from urllib.error import HTTPError
from urllib.request import Request, urlopen

from server import create_server


class TransportTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.old_token = os.environ.get("FORECAST_SERVICE_TOKEN")
        os.environ["FORECAST_SERVICE_TOKEN"] = "synthetic-test-token"
        cls.server = create_server(port=0)
        cls.thread = threading.Thread(target=cls.server.serve_forever, daemon=True)
        cls.thread.start()
        cls.base = f"http://127.0.0.1:{cls.server.server_port}"

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()
        cls.server.server_close()
        cls.thread.join()
        if cls.old_token is None:
            os.environ.pop("FORECAST_SERVICE_TOKEN", None)
        else:
            os.environ["FORECAST_SERVICE_TOKEN"] = cls.old_token

    def test_health_contract(self):
        with urlopen(Request(self.base + "/health", headers={"Authorization": "Bearer synthetic-test-token"}), timeout=3) as response:
            self.assertEqual(response.headers["Cache-Control"], "no-store")
            self.assertEqual(json.load(response), {"data": {"service": "forecast-stub", "status": "ok", "schema_version": "foundation-v1"}})

    def test_stub_cannot_generate(self):
        with self.assertRaises(HTTPError) as ctx:
            urlopen(Request(self.base + "/v1/forecasts", data=b'{}', headers={"Content-Type": "application/json"}), timeout=3)
        self.assertEqual(ctx.exception.code, 503)
        self.assertEqual(json.load(ctx.exception)["error"]["code"], "FORECAST_NOT_IMPLEMENTED")

    def test_unknown_path_safe_json(self):
        with self.assertRaises(HTTPError) as ctx:
            urlopen(self.base + "/private?secret=example", timeout=3)
        payload = json.load(ctx.exception)
        self.assertEqual(ctx.exception.code, 404)
        self.assertNotIn("secret", json.dumps(payload))
        self.assertTrue(payload["request_id"])

    def test_health_requires_service_token(self):
        with self.assertRaises(HTTPError) as ctx:
            urlopen(self.base + "/health", timeout=3)
        self.assertEqual(ctx.exception.code, 401)


if __name__ == "__main__":
    unittest.main()
