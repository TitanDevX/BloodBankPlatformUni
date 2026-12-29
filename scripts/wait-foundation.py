"""Bounded startup readiness for local/CI foundation services."""
import time
from urllib.request import urlopen
from urllib.error import URLError

pending = {'http://127.0.0.1:8000/api/v1/health', 'http://127.0.0.1:8000/api/v1/forecast/health', 'http://127.0.0.1:5173'}
deadline = time.monotonic() + 45
while pending and time.monotonic() < deadline:
    for url in list(pending):
        try:
            with urlopen(url, timeout=2) as response:
                if response.status == 200:
                    pending.remove(url)
        except (URLError, OSError):
            pass
    if pending:
        time.sleep(.3)
if pending:
    raise SystemExit('Foundation services did not become ready: ' + ', '.join(sorted(pending)))
print('All three foundation surfaces are ready.')
