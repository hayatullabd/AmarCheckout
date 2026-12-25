#!/usr/bin/env python3
"""Write or check checksums.json, the exact list of files in a release.

Sites refuse an update whose files do not match this list, and compare their
installed copy with it once a day.

    python3 bin/checksums.py           write the list
    python3 bin/checksums.py --check   fail when the list is out of date
"""
import hashlib
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
SHIPPED = ["amarcheckout.php", "index.php", "readme.txt", "uninstall.php", "includes", "assets"]


def build():
    files = {}
    for name in SHIPPED:
        path = ROOT / name
        for f in sorted(path.rglob("*")) if path.is_dir() else [path]:
            if f.is_file():
                files[f.relative_to(ROOT).as_posix()] = hashlib.sha256(f.read_bytes()).hexdigest()
    version = re.search(r"^ \* Version: *(\S+)", (ROOT / "amarcheckout.php").read_text("utf-8"), re.M)[1]
    return {"version": version, "files": dict(sorted(files.items()))}


if __name__ == "__main__":
    target, now = ROOT / "checksums.json", build()
    if "--check" in sys.argv:
        if json.loads(target.read_text("utf-8")) != now:
            sys.exit("checksums.json is out of date. Run: python3 bin/checksums.py")
        print(f"checksums.json matches version {now['version']} ({len(now['files'])} files)")
    else:
        target.write_text(json.dumps(now, indent=1), "utf-8")
        print(f"Wrote {len(now['files'])} files for version {now['version']}")
