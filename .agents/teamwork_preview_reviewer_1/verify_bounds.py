import re
import os

report_path = '/Users/macarthuror/Herd/yito/audit_report.md'
base_dir = '/Users/macarthuror/Herd/yito'

with open(report_path) as f:
    text = f.read()

finding_splits = re.split(r'\n(?=### (?:SEC|PERF|ARCH|VAL)-\d+)', text)[1:]

def resolve_file_path(p):
    p = p.strip()
    # Normalize common abbreviations if any
    if p.startswith('MapController.php'):
        p = 'app/Http/Controllers/MapController.php'
    if p.startswith('TreeController.php'):
        p = 'app/Http/Controllers/TreeController.php'
    if p.startswith('UserMenuContent.vue'):
        p = 'resources/js/components/UserMenuContent.vue'
    if p.startswith('VerifyEmail.vue'):
        p = 'resources/js/pages/auth/VerifyEmail.vue'
    if p.startswith('TreeFormMap.vue'):
        p = 'resources/js/components/TreeFormMap.vue'
    if p.startswith('TreeMap.vue'):
        p = 'resources/js/components/TreeMap.vue'
    full = os.path.join(base_dir, p)
    return p, full

verified_count = 0
line_mismatches = []
file_missing = []

for finding in finding_splits:
    m = re.match(r'### ((SEC|PERF|ARCH|VAL)-\d+)[^\n]*', finding)
    fid = m.group(1)
    
    # Find all file:line patterns
    # e.g. `path/to/file.ext:12-34`
    refs = re.findall(r'`([a-zA-Z0-9_\-\.\/]+):(\d+)(?:-(\d+))?`', finding[:600])
    
    for fpath, start_l, end_l in refs:
        rel_p, full_p = resolve_file_path(fpath)
        if not os.path.exists(full_p):
            file_missing.append((fid, rel_p))
            continue
            
        with open(full_p, 'r', errors='ignore') as f_src:
            src_lines = f_src.readlines()
            
        start_line_num = int(start_l)
        end_line_num = int(end_l) if end_l else start_line_num
        
        total_src_lines = len(src_lines)
        if start_line_num > total_src_lines:
            line_mismatches.append((fid, rel_p, f"start line {start_line_num} > total lines {total_src_lines}"))
        else:
            verified_count += 1

print(f"Total file:line citations checked: {verified_count}")
print(f"Missing files: {len(file_missing)}")
for mf in file_missing:
    print("  Missing:", mf)
print(f"Line number boundary mismatches: {len(line_mismatches)}")
for lm in line_mismatches:
    print("  Mismatch:", lm)

