import re

report_path = '/Users/macarthuror/Herd/yito/audit_report.md'

with open(report_path) as f:
    text = f.read()

finding_splits = re.split(r'\n(?=### (?:SEC|PERF|ARCH|VAL)-\d+)', text)[1:]

sec_perf_findings = [f for f in finding_splits if f.startswith('### SEC-') or f.startswith('### PERF-')]

print(f"Total SEC & PERF findings: {len(sec_perf_findings)}")

for f in sec_perf_findings:
    m = re.match(r'### ((?:SEC|PERF)-\d+)[^\n]*', f)
    fid = m.group(1)
    
    # Extract sections
    current_match = re.search(r'(?:Current Code|Current Implementation)[^\n]*\n(.*?)(?=\n- \*\*(?:Proposed|Refactored)|\n### |\Z)', f, re.DOTALL)
    proposed_match = re.search(r'(?:Proposed Refactored Code|Proposed Fix|Proposed Refactor|Proposed Code Snippet|Proposed Implementation)[^\n]*\n(.*?)(?=\n### |\n---|\Z)', f, re.DOTALL)
    
    current_blocks = re.findall(r'```([a-z0-9_\-]+)?\n(.*?)```', current_match.group(1) if current_match else '', re.DOTALL)
    proposed_blocks = re.findall(r'```([a-z0-9_\-]+)?\n(.*?)```', proposed_match.group(1) if proposed_match else '', re.DOTALL)
    
    curr_len = sum(len(b[1]) for b in current_blocks)
    prop_len = sum(len(b[1]) for b in proposed_blocks)
    
    # Check for empty or fake snippets
    is_trivial = curr_len < 20 or prop_len < 20
    
    print(f"[{fid}] current_blocks={len(current_blocks)} ({curr_len} chars), proposed_blocks={len(proposed_blocks)} ({prop_len} chars), trivial={is_trivial}")
    if is_trivial:
        print(f"  WARNING TRIVIAL: {fid}")
