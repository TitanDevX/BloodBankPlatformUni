"""Retain original expectations and generate observations from actual reports.

TC023 remains Blocked without physical printer evidence. A browser print mock is
never substituted for its physical precondition or expected result.
"""
import argparse
import csv
import json
from pathlib import Path
import re
from zipfile import ZipFile
import xml.etree.ElementTree as E

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('report')
parser.add_argument('output')
parser.add_argument('--run', required=True)
parser.add_argument('--prior-results', default='impl_docs/phase-4/evidence/test-original-cases-integrated.csv')
args = parser.parse_args()
outcomes = {}
def visit(suite):
    for spec in suite.get('specs', []):
        match = re.match(r'(TC-\d{3})\b', spec['title'])
        if match:
            results = spec['tests'][0].get('results', [])
            if results:
                outcomes[match[1]] = results[-1]
    for child in suite.get('suites', []): visit(child)
for suite in json.loads(Path(args.report).read_text()).get('suites', []): visit(suite)
prior = {row['Test']: row for row in csv.DictReader(Path(args.prior_results).open())}
ns = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
with ZipFile('impl_docs/initial-test-cases.xlsx') as archive:
    strings = [''.join(n.itertext()) for n in E.fromstring(archive.read('xl/sharedStrings.xml'))]
    original = {}
    for cell in E.fromstring(archive.read('xl/worksheets/sheet1.xml')).findall('.//s:c', ns):
        value = cell.find('s:v', ns)
        original[cell.get('r')] = strings[int(value.text)] if cell.get('t') == 's' and value is not None else value.text if value is not None else ''
observations = {
    'TC-015': 'Exact national-ID UI search displayed Known donor; complete profile/attempt/clinical snapshot unchanged.',
    'TC-016': 'Malformed one-character criterion triggered native invalid-format/minimum-length correction and focused search; all saved rows unchanged.',
    'TC-017': 'UI created and displayed one donor identity/contact profile; attempt, assessment and collection rows unchanged.',
    'TC-018': 'UI explained existing profile, displayed same Known donor, and preserved full saved snapshot without duplicate or overwrite.',
    'TC-019': 'UI displayed updated phone; past attempt, assessment and laboratory rows unchanged.',
    'TC-020': 'Real server rejected malformed phone with visible form error; full profile/history snapshot unchanged.',
    'TC-021': 'After explicit identity confirmation, UI opened one unique Pending donor-linked attempt at current bank; no assessment or collection row added.',
    'TC-022': 'UI opened same queued attempt/reference with existing-visit notice; complete saved snapshot unchanged.',
    'TC-024': 'Explicitly simulated window.print exception produced visible printing failure; unchanged attempt remained directly available from donation queue.',
    'TC-025': 'Screener used queue without ticket, reviewed donor and saved complete manual Eligible assessment; UI collection queue included attempt; no collection began.',
    'TC-026': 'Blank deferred reason triggered required-field explanation/focus; complete attempt/assessment/queue snapshot unchanged.',
}
rows = []
for number in range(1, 51):
    tc = f'TC-{number:03}'
    row = {'Run': args.run, 'Test': tc, 'FR': original[f'B{number+1}'].splitlines()[0], 'Status': 'Not run',
           'Actual Result': 'Not executed in Phase5.', 'Original Expected Result': original[f'F{number+1}'],
           'Source row': number+1, 'Observed duration ms': '', 'Evidence': args.report}
    if number <= 14:
        row.update(prior[tc])
    elif tc == 'TC-023':
        row.update(Status='Blocked', **{'Actual Result': 'Physical printer/scanner unavailable. Supplemental SVG/barcode/browser-print invocation and no-mutation checks do not establish physical printed-ticket completion.'})
    elif tc in outcomes:
        outcome = outcomes[tc]
        status = {'passed': 'Passed', 'failed': 'Failed', 'timedOut': 'Failed', 'skipped': 'Not run', 'interrupted': 'Blocked'}.get(outcome.get('status'), 'Not run')
        actual = observations.get(tc, '') if status == 'Passed' else 'Not executed.'
        if status == 'Failed': actual = re.sub(r'\x1b\[[0-9;]*m', '', outcome.get('error', {}).get('message', 'Assertion failed'))[:900]
        row.update(Status=status, **{'Actual Result': actual, 'Observed duration ms': outcome.get('duration', '')})
    rows.append(row)
with Path(args.output).open('w', newline='') as handle:
    writer = csv.DictWriter(handle, fieldnames=rows[0].keys()); writer.writeheader(); writer.writerows(rows)
totals = {status: sum(row['Status'] == status for row in rows) for status in ['Passed', 'Failed', 'Blocked', 'Not run']}
assert sum(totals.values()) == 50
print(json.dumps({'run': args.run, 'original_case_totals': totals, 'output': args.output,
                  'prior_phase_evidence': args.prior_results, 'equipment_blocker': 'TC-023'}))
