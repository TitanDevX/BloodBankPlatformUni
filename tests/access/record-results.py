"""Build execution register from observed Playwright outcomes; originals stay intact."""
import argparse
import csv
import json
from pathlib import Path
import re
import xml.etree.ElementTree as ET
from zipfile import ZipFile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('report')
parser.add_argument('output')
parser.add_argument('--run', required=True)
args = parser.parse_args()
report = json.loads(Path(args.report).read_text())
outcomes = {}
def visit(suite):
    for spec in suite.get('specs', []):
        match = re.match(r'(TC-\d{3})\b', spec['title'])
        if match:
            results = spec['tests'][0].get('results', [])
            if results:
                outcomes[match[1]] = results[-1]
    for child in suite.get('suites', []):
        visit(child)
for suite in report.get('suites', []):
    visit(suite)

ns = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
with ZipFile('impl_docs/initial-test-cases.xlsx') as archive:
    strings = [''.join(node.itertext()) for node in ET.fromstring(archive.read('xl/sharedStrings.xml'))]
    original = {}
    for row in ET.fromstring(archive.read('xl/worksheets/sheet1.xml')).findall('.//s:row', ns):
        for cell in row:
            value = cell.find('s:v', ns)
            original[cell.get('r')] = strings[int(value.text)] if cell.get('t') == 's' and value is not None else value.text if value is not None else ''

observations = {
    'TC-001': 'UI displayed bank registration confirmation; saved bank details matched; staff rows unchanged.',
    'TC-002': 'Native required-name validation focused Bank name; no bank row created.',
    'TC-003': 'UI displayed hospital confirmation; hospital persisted; assignments unchanged.',
    'TC-004': 'Native required-address validation focused Address; hospital rows unchanged.',
    'TC-005': 'Known staff/role/bank displayed; assignment rows unchanged.',
    'TC-006': 'Explicitly simulated503 staff retrieval produced visible loading error, no empty-list message; account rows unchanged.',
    'TC-007': 'UI saved compatible role; old assignment retained with removal time; already-signed-in target saw current replacement role.',
    'TC-008': 'Adversarial client-payload interception requested hospital role with unchanged BankA; real server rejected it, UI showed explanation, assignment rows unchanged.',
    'TC-009': 'BankHRM UI confirmed new account/assignment; saved account linked to BankA and requested receptionist role.',
    'TC-010': 'Existing email caused visible error; account and assignment rows unchanged.',
    'TC-011': 'Correct credentials opened authorized workspace/Staff navigation; session returned correct user and permissions; browser storage empty.',
    'TC-012': 'Wrong password produced visible sign-in failure; session and direct staff API both401.',
    'TC-013': 'Confirmed UI removal recorded inactive assignment; account/donation history retained; already-signed-in target lost all assignment permissions.',
    'TC-014': 'Direct-object-ID interception attempted BankB deletion from BankA confirmation; real server denied with visible UI error; assignment rows unchanged.',
}
rows = []
for number in range(1, 51):
    test = f'TC-{number:03}'
    outcome = outcomes.get(test)
    status = {'passed': 'Passed', 'failed': 'Failed', 'timedOut': 'Failed', 'skipped': 'Not run', 'interrupted': 'Blocked'}.get(outcome.get('status'), 'Not run') if outcome else 'Not run'
    actual = observations.get(test, '') if status == 'Passed' else 'Not executed in this phase.'
    if status == 'Failed':
        actual = re.sub(r'\x1b\[[0-9;]*m', '', outcome.get('error', {}).get('message', 'Assertion failed.'))[:900]
    rows.append({'Run': args.run, 'Test': test, 'FR': original[f'B{number+1}'].splitlines()[0], 'Status': status,
                 'Actual Result': actual, 'Original Expected Result': original[f'F{number+1}'],
                 'Source row': number+1, 'Observed duration ms': outcome.get('duration', '') if outcome else '', 'Evidence': args.report})
with Path(args.output).open('w', newline='') as handle:
    writer = csv.DictWriter(handle, fieldnames=rows[0].keys())
    writer.writeheader(); writer.writerows(rows)
totals = {status: sum(row['Status'] == status for row in rows) for status in ['Passed', 'Failed', 'Blocked', 'Not run']}
assert sum(totals.values()) == 50
print(json.dumps({'run': args.run, 'original_case_totals': totals, 'output': args.output}))
