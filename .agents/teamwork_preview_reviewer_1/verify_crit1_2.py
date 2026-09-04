import re
import os

report_path = '/Users/macarthuror/Herd/yito/audit_report.md'
base_dir = '/Users/macarthuror/Herd/yito'

with open(report_path) as f:
    text = f.read()

finding_splits = re.split(r'\n(?=### (?:SEC|PERF|ARCH|VAL)-\d+)', text)[1:]

print(f"Total findings to analyze: {len(finding_splits)}")

results = []

for finding in finding_splits:
    m = re.match(r'### ((SEC|PERF|ARCH|VAL)-\d+)[^\n]*', finding)
    fid = m.group(1)
    category = m.group(2)
    
    # 1. Exact Reference check
    ref_match = re.search(r'(?:-\s*\*\*(?:File Path|File & Lines|File|Location|Target File).*?\*\*[:\s]*([^\n]+)|\n\s*-\s*`([^`]+:\d+[^`]*)`)', finding)
    
    # Find all file:line references
    file_line_refs = re.findall(r'`([^`\n]+:\d+(?:-\d+)?(?:,\s*\d+(?:-\d+)?)*)`', finding[:500])
    
    # 2. Code snippet check for SEC and PERF
    # Check for Current code snippet
    has_current_code = bool(re.search(r'(?:Current Code|Current Implementation|Current Code Snippet)', finding, re.IGNORECASE)) and ('```' in finding)
    # Check for Proposed code snippet
    has_proposed_code = bool(re.search(r'(?:Proposed Refactored Code|Proposed Fix|Proposed Refactor|Proposed Code Snippet|Proposed Implementation|Refactored Code)', finding, re.IGNORECASE)) and ('```' in finding)
    
    # Extract code blocks
    code_blocks = re.findall(r'```(?:[a-z0-9_\-]+)?\n(.*?)```', finding, re.DOTALL)
    
    results.append({
        'fid': fid,
        'cat': category,
        'file_line_refs': file_line_refs,
        'has_current_code': has_current_code,
        'has_proposed_code': has_proposed_code,
        'num_code_blocks': len(code_blocks),
        'first_few_lines': finding[:200]
    })

print("\n=== CRITERION 1: EXACT REFERENCES (FILE PATH & LINE NUMBERS) ===")
missing_refs = []
for r in results:
    if not r['file_line_refs']:
        missing_refs.append(r['fid'])
if missing_refs:
    print(f"FAILED: Findings missing file:line references: {missing_refs}")
else:
    print(f"PASSED: All {len(results)} findings contain explicit file:line references in their header/metadata!")

print("\n=== CRITERION 2: CODE EXAMPLES (CURRENT & PROPOSED FOR SEC & PERF) ===")
sec_perf_results = [r for r in results if r['cat'] in ('SEC', 'PERF')]
sec_perf_missing = []
for r in sec_perf_results:
    if not r['has_current_code'] or not r['has_proposed_code'] or r['num_code_blocks'] < 2:
        sec_perf_missing.append((r['fid'], r['has_current_code'], r['has_proposed_code'], r['num_code_blocks']))

if sec_perf_missing:
    print(f"FAILED: SEC/PERF findings missing current or proposed code snippets:")
    for item in sec_perf_missing:
        print(f"  {item[0]}: current={item[1]}, proposed={item[2]}, code_blocks={item[3]}")
else:
    print(f"PASSED: All {len(sec_perf_results)} SEC and PERF findings include both current code and proposed refactored code snippets (minimum 2 code blocks each)!")

print("\n=== DETAILS OF CODE BLOCKS PER SEC / PERF FINDING ===")
for r in sec_perf_results:
    print(f"[{r['fid']}] code blocks: {r['num_code_blocks']}, current: {r['has_current_code']}, proposed: {r['has_proposed_code']}, refs: {r['file_line_refs']}")
