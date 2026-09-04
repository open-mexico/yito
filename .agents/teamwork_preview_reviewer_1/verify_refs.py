import re
import os

report_path = '/Users/macarthuror/Herd/yito/audit_report.md'
base_dir = '/Users/macarthuror/Herd/yito'

with open(report_path) as f:
    text = f.read()

finding_splits = re.split(r'\n(?=### (?:SEC|PERF|ARCH|VAL)-\d+)', text)[1:]

print(f"Total findings found: {len(finding_splits)}")

all_findings = []

for finding in finding_splits:
    m = re.match(r'### ((?:SEC|PERF|ARCH|VAL)-\d+)[^\n]*', finding)
    fid = m.group(1)
    
    # Extract File Path line
    ref_match = re.search(r'-\s*\*\*File Path.*?\*\*[:\s]*([^\n]+)', finding)
    if not ref_match:
        ref_match = re.search(r'\*\*(?:File|Location|Target File).*?\*\*[:\s]*([^\n]+)', finding)
    
    ref_text = ref_match.group(1).strip() if ref_match else "NONE"
    
    all_findings.append({
        'fid': fid,
        'finding_text': finding,
        'ref_text': ref_text
    })

print(f"Parsed {len(all_findings)} findings.")

# Check line numbers and file paths
findings_without_line_numbers = []
files_not_found = []

for f in all_findings:
    fid = f['fid']
    ref = f['ref_text']
    
    # Check if there are line numbers in ref_text
    # Patterns like :34, :34-56, :34, 56, etc.
    has_line = bool(re.search(r':\d+', ref))
    if not has_line:
        findings_without_line_numbers.append((fid, ref))
        
    # Extract file candidates from ref
    # Find all strings before : or in backticks
    # E.g. `app/Models/User.php:5, 33`
    backtick_items = re.findall(r'`([^`]+)`', ref)
    if not backtick_items:
        backtick_items = [ref]
        
    for item in backtick_items:
        # separate file path from line numbers
        file_candidate = item.split(':')[0].strip()
        # strip any prefix/suffix
        if file_candidate and not file_candidate.startswith('and') and not file_candidate.startswith('('):
            # check if file candidate exists
            full_path = os.path.join(base_dir, file_candidate)
            if not os.path.exists(full_path):
                files_not_found.append((fid, file_candidate, ref))

print("\n--- FINDINGS WITHOUT LINE NUMBERS ---")
if findings_without_line_numbers:
    for fid, ref in findings_without_line_numbers:
        print(f"[{fid}] {ref}")
else:
    print("NONE! All findings have line numbers.")

print("\n--- FILES NOT FOUND ON DISK ---")
if files_not_found:
    for fid, fpath, ref in files_not_found:
        print(f"[{fid}] {fpath} in: {ref}")
else:
    print("NONE! All referenced files exist on disk.")

