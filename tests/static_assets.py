"""Check literal local HTML asset URLs against Git's case-sensitive names."""
import posixpath
import re
import subprocess
from pathlib import Path
from urllib.parse import unquote, urlsplit

root = Path(__file__).resolve().parents[1]
files = set(subprocess.check_output(["git", "ls-files", "-z"], cwd=root).decode().split("\0"))
sources = sorted(p for p in files if p == "index.html" or p.startswith(("Main/", "auth/")) and p.endswith((".php", ".html")))
refs = re.compile(r"""\b(?:src|href)\s*=\s*(["'])([^"'<>]+)\1""", re.I)
checked = 0
missing = []
for source in sources:
    for _, value in refs.findall((root / source).read_text(encoding="utf-8")):
        url = urlsplit(value)
        if url.scheme or url.netloc or not re.search(r"\.(css|js|svg|png|jpg|jpeg|webp|ico)$", url.path, re.I):
            continue
        target = posixpath.normpath(posixpath.join(posixpath.dirname(source), unquote(url.path)))
        checked += 1
        if target not in files:
            missing.append(f"{source} -> {target}")
if missing:
    raise SystemExit("\n".join(missing))
print(f"PASS {checked} literal local asset references across {len(sources)} entry pages")
