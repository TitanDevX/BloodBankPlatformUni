#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
MYSQL_BASE="${MYSQL_BASE:-/Applications/MAMP/Library/bin/mysql80}"
task_root="$PWD"
mkdir -p .local
if [[ ! -d .local/mysql/mysql ]]; then
  "$MYSQL_BASE/bin/mysqld" --no-defaults --initialize-insecure --datadir="$task_root/.local/mysql"
fi
exec "$MYSQL_BASE/bin/mysqld" --no-defaults --datadir="$task_root/.local/mysql" \
  --bind-address=127.0.0.1 --port="${MYSQL_PORT:-8889}" \
  --socket="$task_root/.local/mysql.sock" --pid-file="$task_root/.local/mysql.pid" --mysqlx=0
