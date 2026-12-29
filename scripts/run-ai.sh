#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export FORECAST_ENV_FILE="${FORECAST_ENV_FILE:-$PWD/.local/foundation.env}"
exec python3 ai/server.py --port "${FORECAST_PORT:-8900}"
