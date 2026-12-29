#!/usr/bin/env python3
"""Read-only real HTTP foundation contract checks; never creates business data.

Use --scenario forecast-down/database-down only against a deliberately configured
isolated instance. This script never starts/stops services or edits credentials.
"""
import argparse
import json
import os
import platform
import subprocess
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone
from pathlib import Path


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--api', default='http://127.0.0.1:8000')
    parser.add_argument('--frontend', default='http://127.0.0.1:5173')
    parser.add_argument('--forecast', default='http://127.0.0.1:8900')
    parser.add_argument('--scenario', choices=['healthy', 'forecast-down', 'database-down'], default='healthy')
    args = parser.parse_args()
    checks = []
    token = os.environ.get('FORECAST_SERVICE_TOKEN', '')
    if not token:
        config = Path('.local/foundation.env')
        if config.exists():
            for line in config.read_text().splitlines():
                if line.startswith('FORECAST_SERVICE_TOKEN='):
                    token = line.split('=', 1)[1].strip().strip('"\'')
    try:
        commit = subprocess.check_output(['git', 'rev-parse', 'HEAD'], text=True).strip()
    except (OSError, subprocess.CalledProcessError):
        commit = 'unavailable'

    def read(name, base, path, status, expected=None, error=False, method='GET', html=False, service_token=False):
        start = time.monotonic()
        result = {'check': name, 'method': method, 'url': base + path, 'expected_status': status}
        try:
            headers = {'Accept': 'text/html' if html else 'application/json'}
            if service_token:
                assert token, 'FORECAST_SERVICE_TOKEN missing; configure private environment before this check'
                headers['Authorization'] = 'Bearer ' + token
            req = urllib.request.Request(base + path, headers=headers, method=method)
            try:
                response = urllib.request.urlopen(req, timeout=10)
            except urllib.error.HTTPError as exc:
                response = exc
            with response:
                body = response.read().decode('utf-8')
                result['observed_status'] = response.status
                assert response.status == status, f'expected {status}, got {response.status}'
                if html:
                    assert '<html' in body.lower(), 'not an HTML document'
                    assert 'DB_PASSWORD' not in body and 'APP_KEY=' not in body, 'configuration exposed'
                else:
                    assert 'json' in response.headers.get('Content-Type', ''), 'not JSON'
                    parsed = json.loads(body)
                    if expected is not None:
                        assert parsed == expected, f'contract mismatch: {parsed!r}'
                    if error:
                        assert isinstance(parsed.get('error'), dict), 'missing error envelope'
                        assert isinstance(parsed['error'].get('code'), str), 'missing stable error code'
                        assert isinstance(parsed['error'].get('message'), str), 'missing safe explanation'
                        assert isinstance(parsed['error'].get('fields'), (dict, list)), 'missing field errors'
                        assert isinstance(parsed.get('request_id'), str) and parsed['request_id'], 'missing correlation ID'
                        assert all(key not in parsed for key in ('trace', 'exception', 'file', 'line')), 'debug metadata exposed'
                        assert not any(token in body for token in ('DB_PASSWORD', 'SQLSTATE[', 'vendor/laravel', 'PDOException')), 'internal details exposed'
                    result['observed_json'] = parsed
                result['outcome'] = 'Passed'
        except (OSError, ValueError, AssertionError) as exc:
            result['outcome'] = 'Failed'
            result['observation'] = str(exc)
        result['elapsed_ms'] = round((time.monotonic() - start) * 1000, 2)
        checks.append(result)

    health = {'data': {'service': 'blood-bank-api', 'status': 'ok', 'database': 'ok'}}
    forecast = {'data': {'service': 'forecast-stub', 'status': 'ok', 'schema_version': 'foundation-v1'}}
    if args.scenario == 'healthy':
        read('FND-HTTP-01 Laravel and real MySQL', args.api, '/api/v1/health', 200, health)
        read('FND-HTTP-02 Laravel-to-forecast boundary', args.api, '/api/v1/forecast/health', 200, forecast)
        read('FND-HTTP-03 separate authenticated forecast health', args.forecast, '/health', 200, forecast, service_token=True)
        read('FND-HTTP-09 forecast service rejects unauthenticated access', args.forecast, '/health', 401, error=True)
        read('FND-HTTP-10 forecast generation is explicitly unavailable', args.forecast, '/v1/forecasts', 503, error=True, method='POST', service_token=True)
        read('FND-HTTP-04 React development host', args.frontend, '/', 200, html=True)
        read('FND-HTTP-05 frontend proxy to Laravel/MySQL', args.frontend, '/api/v1/health', 200, health)
        read('FND-HTTP-06 frontend proxy to forecast via Laravel', args.frontend, '/api/v1/forecast/health', 200, forecast)
    elif args.scenario == 'forecast-down':
        read('FND-FAIL-01 forecast failure is controlled', args.api, '/api/v1/forecast/health', 503, error=True)
        read('FND-FAIL-02 database path survives forecast outage', args.api, '/api/v1/health', 200, health)
    else:
        read('FND-FAIL-03 database failure is controlled', args.api, '/api/v1/health', 503, error=True)
        read('FND-FAIL-04 forecast path survives database outage', args.api, '/api/v1/forecast/health', 200, forecast)
    read('FND-HTTP-07 session denies unauthenticated access', args.api, '/api/v1/session', 401, error=True)
    read('FND-HTTP-08 absent endpoint is safe', args.api, '/api/v1/not-a-foundation-endpoint', 404, error=True)
    failed = sum(check['outcome'] == 'Failed' for check in checks)
    print(json.dumps({
        'run_kind': 'Phase 2 real HTTP foundation smoke; not original TC execution',
        'scenario': args.scenario,
        'utc': datetime.now(timezone.utc).isoformat(),
        'commit': commit,
        'candidate_note': 'working tree; coordinator records source manifest separately',
        'environment': {'python': platform.python_version(), 'platform': platform.platform()},
        'timing_note': 'individual observations only; no NFR latency acceptance or percentile claim',
        'checks': checks,
        'totals': {'Passed': len(checks) - failed, 'Failed': failed},
    }, indent=2))
    return 1 if failed else 0


if __name__ == '__main__':
    sys.exit(main())
