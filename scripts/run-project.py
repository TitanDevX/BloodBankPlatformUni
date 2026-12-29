"""Start the development stack as one foreground process."""
import errno
import json
import os
import re
from pathlib import Path
import secrets
import signal
import socket
import subprocess
import sys
import time

ROOT = Path(__file__).resolve().parents[1]
BACKEND = ROOT / "backend"
FRONTEND = ROOT / "frontend"
ENV_FILE = BACKEND / ".env"


def artisan(*args, env=None, capture=False):
    return subprocess.run(["php", "artisan", *args], cwd=BACKEND, env=env,
                          check=True, text=True, capture_output=capture)


def check_port(value):
    with socket.socket() as check:
        # Match the servers' restart behavior when a previous connection is closing.
        check.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        check.bind(("127.0.0.1", value))
        check.listen(1)


def port(name, default):
    value = int(os.environ.get(name, default))
    if not 1 <= value <= 65535:
        raise ValueError(f"{name} must be a TCP port from 1 to 65535.")
    try:
        check_port(value)
    except OSError as error:
        raise OSError(error.errno, f"{name} {value} is unavailable: {error.strerror}") from None
    return str(value)


def frontend_port_for(reserved):
    if "FRONTEND_PORT" in os.environ:
        return port("FRONTEND_PORT", 5173)

    for candidate in range(5173, 5184):
        if str(candidate) in reserved:
            continue
        try:
            check_port(candidate)
        except OSError as error:
            if error.errno != errno.EADDRINUSE:
                raise OSError(error.errno, f"FRONTEND_PORT {candidate} is unavailable: {error.strerror}") from None
            continue
        return str(candidate)

    raise ValueError("No frontend port is available between 5173 and 5183. Set FRONTEND_PORT to a free port.")


def app_config():
    code = (
        'require "vendor/autoload.php"; '
        '$app = require "bootstrap/app.php"; '
        '$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); '
        '$database = $app->make("db")->connection()->getConfig(); '
        'echo json_encode([$app->environment(), $database["driver"], $database["host"] ?? null, '
        'config("app.key"), config("services.forecast.token"), (bool) config("local_accounts.enabled")]);'
    )
    result = subprocess.run(["php", "-r", code], cwd=BACKEND, check=True,
                            capture_output=True, text=True)
    return json.loads(result.stdout)


def prepare():
    if not (BACKEND / "vendor/autoload.php").is_file():
        raise ValueError("Install PHP dependencies with composer --working-dir=backend install.")
    if not (FRONTEND / "node_modules/vite/bin/vite.js").is_file():
        raise ValueError("Install frontend dependencies with npm --prefix frontend ci.")
    interpreter = os.environ.get("AI_PYTHON", str(ROOT / "ai/.venv/bin/python"))
    if not Path(interpreter).is_file():
        raise ValueError("Set up the Python environment described in ai/README.md.")
    if not ENV_FILE.exists():
        with ENV_FILE.open("x", opener=lambda path, flags: os.open(path, flags, 0o600)) as file:
            file.write((BACKEND / ".env.example").read_text())
        raise ValueError("Created backend/.env. Configure its MAMP database credentials, then start again.")
    if (BACKEND / "bootstrap/cache/config.php").exists():
        raise ValueError("Clear cached Laravel config with php backend/artisan config:clear before starting.")
    environment, driver, host, app_key, token, demo_accounts = app_config()
    if environment != "local" or driver != "mysql" or host not in ("127.0.0.1", "localhost", "::1"):
        raise ValueError("The launcher requires APP_ENV=local and a loopback MySQL connection in backend/.env.")
    if not app_key:
        artisan("key:generate")
    if not token:
        token = secrets.token_hex(32)
        content = ENV_FILE.read_text()
        updated, replacements = re.subn(r"^FORECAST_SERVICE_TOKEN=.*$", f"FORECAST_SERVICE_TOKEN={token}",
                                         content, flags=re.MULTILINE)
        ENV_FILE.write_text(updated if replacements else f"{content.rstrip()}\nFORECAST_SERVICE_TOKEN={token}\n")
    return token, str(Path(interpreter).absolute()), demo_accounts


def stop_all(children):
    for child in children:
        try:
            os.killpg(child.pid, signal.SIGTERM)
        except ProcessLookupError:
            pass
    until = time.monotonic() + 8
    for child in children:
        try:
            child.wait(timeout=max(0.1, until - time.monotonic()))
        except subprocess.TimeoutExpired:
            try:
                os.killpg(child.pid, signal.SIGKILL)
            except ProcessLookupError:
                pass
            child.wait()


def main():
    children = []
    try:
        token, interpreter, demo_accounts = prepare()
        # Give the AI process only the service settings, never the Laravel environment file.
        ai_env = {"PATH": os.environ.get("PATH", ""), "AI_PYTHON": interpreter,
                  "FORECAST_SERVICE_TOKEN": token}
        model_script = str(ROOT / "scripts/run-model.sh")
        try:
            subprocess.run([model_script, "--check"], cwd=ROOT, env=ai_env, check=True, timeout=60)
        except (subprocess.CalledProcessError, subprocess.TimeoutExpired):
            raise ValueError("Forecast model preflight failed. See ai/README.md for Python and OpenMP setup.") from None
        backend_port = port("BACKEND_PORT", 8000)
        forecast_port = port("FORECAST_PORT", 8900)
        frontend_port = frontend_port_for({backend_port, forecast_port})
        if len({backend_port, frontend_port, forecast_port}) != 3:
            raise ValueError("The backend, frontend and forecast service need distinct ports.")

        backend_url = f"http://127.0.0.1:{backend_port}"
        ai_url = f"http://127.0.0.1:{forecast_port}"
        web_env = {**os.environ, "APP_URL": backend_url, "FORECAST_SERVICE_URL": ai_url,
                   "FORECAST_PREDICTION_URL": f"{ai_url}/predict", "FORECAST_SERVICE_TOKEN": token,
                   "QUEUE_CONNECTION": "database", "DB_QUEUE_CONNECTION": "mysql"}
        ai_env["FORECAST_PORT"] = forecast_port
        try:
            artisan("migrate", "--force", env=web_env)
        except subprocess.CalledProcessError:
            raise ValueError("Laravel could not migrate. Check MAMP and the MySQL settings in backend/.env.") from None

        if demo_accounts:
            try:
                artisan("demo:seed-data", env=web_env)
            except subprocess.CalledProcessError:
                raise ValueError("Laravel could not seed the local demo data.") from None

        frontend_env = {**os.environ, "API_PROXY_TARGET": backend_url}
        commands = [
            ("Forecast model", [model_script], ROOT, ai_env),
            ("Laravel API", ["php", "artisan", "serve", "--host=127.0.0.1",
                             f"--port={backend_port}", "--tries=1", "--no-reload"], BACKEND, web_env),
            ("Forecast worker", ["php", "artisan", "queue:work", "database", "--queue=forecasts",
                                 "--sleep=1", "--tries=1", "--timeout=25"], BACKEND, web_env),
            ("React", ["node", "node_modules/vite/bin/vite.js", "--host", "127.0.0.1",
                       "--port", frontend_port, "--strictPort"], FRONTEND, frontend_env),
        ]
        for name, command, folder, env in commands:
            child = subprocess.Popen(command, cwd=folder, env=env, start_new_session=True)
            children.append(child)
            print(f"Starting {name}.", flush=True)
        print(f"Frontend http://127.0.0.1:{frontend_port} after startup. Press Ctrl+C to stop the project.", flush=True)
        while True:
            for (name, *_), child in zip(commands, children, strict=True):
                if child.poll() is not None:
                    raise ValueError(f"{name} exited with code {child.returncode}.")
            time.sleep(0.3)
    except KeyboardInterrupt:
        return 0
    except (OSError, ValueError, subprocess.CalledProcessError) as error:
        print(error, file=sys.stderr)
        return 1
    finally:
        stop_all(children)


if __name__ == "__main__":
    def interrupt(_signum, _frame):
        raise KeyboardInterrupt

    signal.signal(signal.SIGTERM, interrupt)
    signal.signal(signal.SIGHUP, interrupt)
    sys.exit(main())
