"""Points of the security score: every setting has them and all together make exactly 100.

  python3 tools/check-points.py         -> checks the working tree
  python3 tools/check-points.py 1.0     -> checks a branch or a tag (tools/release.sh does it)
"""
import glob, os, re, subprocess, sys

os.chdir(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
REF = sys.argv[1] if len(sys.argv) > 1 else ''


def git(*args):
    return subprocess.run(('git',) + args, check=True, capture_output=True, text=True).stdout


def read(path):
    return git('show', f'{REF}:{path}') if REF else open(path, encoding='utf-8').read()


files = git('ls-tree', '--name-only', REF, 'includes/features/').split() if REF else glob.glob('includes/features/*.php')
settings = set()
for path in files:
    m = re.search(r"function id\(\)\s*\{\s*return '(\w+)';", read(path))
    if m:
        settings.add(m.group(1))

score = read('includes/class-score.php')


def const(name):
    m = re.search(r'const ' + name + r' = array\((.*?)\n\t\);', score, re.S)
    return re.findall(r"'(\w+)'\s*=>\s*'?(\w+)", m.group(1)) if m else []


points = const('POINTS')
problems = []
if len(points) != len(dict(points)):
    problems.append('a setting is in POINTS twice')
for name, ids in (('POINTS', set(dict(points))), ('MAP', set(dict(const('MAP'))))):
    if settings - ids:
        problems.append(f'not in {name}: ' + ', '.join(sorted(settings - ids)))
    if ids - settings:
        problems.append(f'no such setting, but in {name}: ' + ', '.join(sorted(ids - settings)))
if any(not 1 <= int(p) <= 5 for _, p in points):
    problems.append('points must be 1 to 5')
total = sum(int(p) for _, p in points)
if total != 100:
    problems.append(f'the sum is {total}, must be 100')
if problems:
    sys.exit('Score points: ' + '; '.join(problems))
print(f'Score points: {len(points)} settings, sum 100')
