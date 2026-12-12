"""Repack upstream Twemoji artwork for releases. Usage: python3 tools/pack-emoji.py /path/to/twemoji"""
from pathlib import Path
import sys
from zipfile import ZipFile, ZipInfo

source = Path(sys.argv[1])
assets = Path(__file__).resolve().parents[1] / "assets"
files = sorted((source / "assets/72x72").glob("*.png"))
if not files:
    sys.exit("No Twemoji PNGs found")
with ZipFile(assets / "twemoji.zip", "w") as archive:
    for file in files:
        emoji = "".join(chr(int(part, 16)) for part in file.stem.split("-") if part != "fe0f")
        name = emoji + ".png"
        if name in archive.NameToInfo:
            sys.exit(f"Duplicate entry for {emoji}")
        archive.writestr(ZipInfo(name), file.read_bytes())
license_lines = (source / "LICENSE-GRAPHICS").read_text(encoding="utf-8").splitlines()
(assets / "LICENSE-TWEMOJI").write_text("".join(line.rstrip() + "\n" for line in license_lines), encoding="utf-8")
