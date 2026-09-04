import re
import os

report_path = '/Users/macarthuror/Herd/yito/audit_report.md'
base_dir = '/Users/macarthuror/Herd/yito'

with open(report_path) as f:
    text = f.read()

finding_splits = re.split(r'\n(?=### (?:SEC|PERF|ARCH|VAL)-\d+)', text)[1:]

def check_finding_accuracy(fid, finding):
    # Find the metadata line: File Path & Line(s) or File & Lines or File Path & Line Number(s)
    m = re.search(r'-\s*\*\*(?:File Path|File & Lines|File|Location|Target File)[^\*]*\*\*[:\s]*([^\n]+)', finding)
    if not m:
        return fid, False, "No metadata line found"
    ref_line = m.group(1).strip()
    
    # Extract all `file:line` occurrences in the metadata line
    refs = re.findall(r'`([^`\n]+)`', ref_line)
    if not refs:
        refs = [ref_line]
        
    resolved_refs = []
    for r in refs:
        # Check if contains colon and digits
        match = re.search(r'([a-zA-Z0-9_\-\.\/]+):(\d+)(?:-(\d+))?', r)
        if match:
            fpath = match.group(1)
            start_l = int(match.group(2))
            end_l = int(match.group(3)) if match.group(3) else start_l
            resolved_refs.append((fpath, start_l, end_l))
            
    if not resolved_refs:
        return fid, False, f"No file:line parsed in metadata line: {ref_line}"
        
    # Check if files exist and lines are within bounds
    details = []
    for fpath, sl, el in resolved_refs:
        full_p = os.path.join(base_dir, fpath)
        if not os.path.exists(full_p):
            return fid, False, f"File does not exist: {fpath}"
        with open(full_p, 'r', errors='ignore') as sf:
            lines = sf.readlines()
        if sl < 1 or sl > len(lines):
            return fid, False, f"Line {sl} out of bounds (1..{len(lines)}) for {fpath}"
        details.append(f"{fpath}:{sl}-{el} (file has {len(lines)} lines)")
        
    return fid, True, "; ".join(details)

results = []
for finding in finding_splits:
    m = re.match(r'### ((?:SEC|PERF|ARCH|VAL)-\d+)', finding)
    fid = m.group(1)
    res = check_finding_accuracy(fid, finding)
    results.append(res)

print(f"Total findings checked: {len(results)}")
failed = [r for r in results if not r[1]]
print(f"Failed findings: {len(failed)}")
for f in failed:
    print(f"FAILED: [{f[0]}] {f[2]}")

passed = [r for r in results if r[1]]
print(f"Passed findings: {len(passed)}/60")
