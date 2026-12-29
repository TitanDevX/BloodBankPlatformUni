"""Record source identity and tool versions, excluding secrets/generated assets."""
from pathlib import Path
import hashlib
import json
import os
import platform
import subprocess
import argparse

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--output-dir', default='impl_docs/phase-2/evidence')
args = parser.parse_args()

root = Path(__file__).resolve().parents[1]
os.chdir(root)
excluded = {'vendor','node_modules','.local','.fresh','.git','dist','__pycache__',
            'playwright-report','test-results','evidence'}
files = [root/name for name in ['AGENTS.md','README.md','.gitignore']]
for folder in ['backend','frontend','ai','tests','scripts','.github']:
    for base,dirs,names in os.walk(root/folder):
        dirs[:] = sorted(d for d in dirs if d not in excluded)
        for name in names:
            if (name.startswith('.env') and name!='.env.example') or name.endswith(('.log','.pyc','.cache')) or name=='.DS_Store':
                continue
            p = Path(base)/name
            if p.is_relative_to(root/'backend/storage') and name != '.gitignore':
                continue
            if 'bootstrap/cache' in str(p) and name.endswith('.php'):
                continue
            files.append(p)
hashes = {str(p.relative_to(root)):hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted(files)}
def version(cmd):
    r=subprocess.run(cmd,text=True,capture_output=True)
    return (r.stdout+r.stderr).strip()
data={'head':version(['git','rev-parse','HEAD']),
      'source_tree_sha256':hashlib.sha256(json.dumps(hashes,sort_keys=True).encode()).hexdigest(),
      'platform':platform.platform(),'php':version(['php','-v']),'composer':version(['composer','--version']),
      'node':version(['node','-v']),'npm':version(['npm','-v']),'python':platform.python_version(),
      'files':hashes}
output = Path(args.output_dir)
output.mkdir(parents=True, exist_ok=True)
(output/'candidate-manifest.json').write_text(json.dumps(data,indent=2)+'\n')
(output/'final-status.txt').write_text(version(['git','status','--short'])+'\n')
print('Candidate source SHA-256:',data['source_tree_sha256'])
