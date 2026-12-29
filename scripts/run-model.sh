#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../ai"
ai_python="${AI_PYTHON:-$PWD/.venv/bin/python}"

# A project-local OpenMP runtime can be kept in the AI virtual environment.
ai_library_dir="$(dirname "$(dirname "$ai_python")")/lib"
if [[ "$(uname -s)" == Darwin && -f "$ai_library_dir/libomp.dylib" ]]; then
  export DYLD_LIBRARY_PATH="$ai_library_dir${DYLD_LIBRARY_PATH:+:$DYLD_LIBRARY_PATH}"
fi

if [[ "${1:-}" == "--check" ]]; then
  exec "$ai_python" -c 'import uvicorn; from app import load_model; load_model(); print("Forecast model loaded.")'
fi
exec "$ai_python" -m uvicorn app:app --host 127.0.0.1 --port "${FORECAST_PORT:-8900}" --no-access-log
