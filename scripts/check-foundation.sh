#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
# Requires documented local configuration and running MySQL/API/AI/frontend.
composer --working-dir=backend validate --strict
composer --working-dir=backend check-platform-reqs
composer --working-dir=backend lint
DB_DATABASE="${FOUNDATION_TEST_DATABASE:-blood_bank_foundation_test}" composer --working-dir=backend test
npm --prefix frontend run check
python3 -m unittest discover -s ai -v
python3 tests/foundation/http_smoke.py
npm --prefix tests/foundation test
