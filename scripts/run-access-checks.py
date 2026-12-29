"""Run isolated Phase4 browser checks against the disposable test schema.

Starts/stops only this runner's process groups. Never resets development data.
"""
from pathlib import Path
import os
import signal
import socket
import subprocess
import time
from urllib.error import HTTPError, URLError
from urllib.request import urlopen

root = Path(__file__).resolve().parents[1]
os.chdir(root)
for port in (8004, 5174):
    with socket.socket() as listener:
        listener.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        listener.bind(('127.0.0.1', port))  # Fail rather than stop an unrelated service.
run = root/'impl_docs/phase-4/evidence'/time.strftime('access-run-%Y%m%dT%H%M%SZ', time.gmtime())
run.mkdir(parents=True, exist_ok=False)
env = dict(os.environ, APP_ENV='local', DB_DATABASE='blood_bank_foundation_test',
           SESSION_COOKIE='blood_bank_access_tests', PHP_CLI_SERVER_WORKERS='4',
           API_PROXY_TARGET='http://127.0.0.1:8004', ACCESS_FRONTEND_URL='http://127.0.0.1:5174',
           ACCESS_API_URL='http://127.0.0.1:8004', ACCESS_EVIDENCE_DIR=str(run))
processes = []
handles = []
try:
    for command, cwd, name in [
        (['php','artisan','serve','--no-reload','--host=127.0.0.1','--port=8004'],root/'backend','api'),
        (['npm','run','dev','--','--port','5174'],root/'frontend','frontend'),
    ]:
        handle=(run/(name+'.log')).open('w'); handles.append(handle)
        processes.append(subprocess.Popen(command,cwd=cwd,env=env,stdout=handle,stderr=subprocess.STDOUT,start_new_session=True))
    pending={'http://127.0.0.1:8004/api/v1/session':401,'http://127.0.0.1:5174/':200}
    deadline=time.monotonic()+45
    while pending and time.monotonic()<deadline:
        for url,status in list(pending.items()):
            try:
                try:
                    response=urlopen(url,timeout=2)
                except HTTPError as error:
                    response=error
                with response:
                    if response.status==status: pending.pop(url)
            except (OSError,URLError): pass
        if pending: time.sleep(.2)
    if pending: raise RuntimeError('Isolated access services did not start.')
    result=subprocess.run(['npm','test'],cwd=root/'tests/access',env=env)
    print('Access evidence directory:',run)
    raise SystemExit(result.returncode)
finally:
    for process in processes:
        if process.poll() is None:
            os.killpg(process.pid,signal.SIGTERM)
    for process in processes:
        try: process.wait(timeout=8)
        except subprocess.TimeoutExpired:
            os.killpg(process.pid,signal.SIGKILL); process.wait()
    for handle in handles: handle.close()
