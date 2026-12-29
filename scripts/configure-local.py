"""Configure only fresh foundation databases; preserve existing generated secrets."""
import os
from pathlib import Path
import secrets
import subprocess

root = Path(__file__).resolve().parents[1]
os.chdir(root)
private = root / '.local/foundation.env'
private.parent.mkdir(exist_ok=True)
if private.exists():
    settings = dict(line.split('=', 1) for line in private.read_text().splitlines() if '=' in line)
else:
    settings = {'DB_USERNAME': 'blood_bank_dev', 'DB_PASSWORD': secrets.token_hex(20),
                'FORECAST_SERVICE_TOKEN': secrets.token_hex(32)}
    private.write_text(''.join(f'{k}={v}\n' for k,v in settings.items()))
    private.chmod(0o600)
sql = f"""
CREATE DATABASE IF NOT EXISTS blood_bank_foundation;
CREATE DATABASE IF NOT EXISTS blood_bank_foundation_test;
CREATE USER IF NOT EXISTS 'blood_bank_dev'@'localhost' IDENTIFIED BY '{settings['DB_PASSWORD']}';
GRANT ALL ON blood_bank_foundation.* TO 'blood_bank_dev'@'localhost';
GRANT ALL ON blood_bank_foundation_test.* TO 'blood_bank_dev'@'localhost';
"""
mysql = Path(os.getenv('MYSQL_BASE', '/Applications/MAMP/Library/bin/mysql80'))/'bin/mysql'
subprocess.run([str(mysql), '--no-defaults', '--socket='+str(root/'.local/mysql.sock'), '-uroot'],
               input=sql, text=True, check=True)
for filename, database in [('.env','blood_bank_foundation'),('.env.testing','blood_bank_foundation_test')]:
    file = root/'backend'/filename
    example = root/'backend/.env.example'
    text = file.read_text() if file.exists() else example.read_text()
    values = dict(settings, DB_CONNECTION='mysql', DB_HOST='127.0.0.1', DB_PORT=os.getenv('MYSQL_PORT','8889'),
                  DB_DATABASE=database, APP_ENV='testing' if filename.endswith('testing') else 'local',
                  FORECAST_SERVICE_URL='http://127.0.0.1:8900')
    # Preserve other foundation settings, including an existing generated APP_KEY.
    for key,value in values.items():
        import re
        pattern = re.compile(r'^'+re.escape(key)+r'=.*$',re.M)
        text = pattern.sub(lambda m:key+'='+value,text) if pattern.search(text) else text+'\n'+key+'='+value+'\n'
    file.write_text(text)
    file.chmod(0o600)
    if not any(line.startswith('APP_KEY=') and line.split('=', 1)[1].strip() for line in text.splitlines()):
        command = ['php', 'artisan', 'key:generate', '--force']
        if filename.endswith('testing'):
            command.append('--env=testing')
        subprocess.run(command, cwd=root/'backend', check=True, stdout=subprocess.DEVNULL)
print('Private local configuration ready; development and test schemas are distinct. No domain schema created.')
