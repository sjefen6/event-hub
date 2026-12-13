"""Check that the Norwegian catalogs match the texts passed to t()."""
import re
from pathlib import Path

root = Path(__file__).resolve().parents[1]
text = r"'((?:[^'\\]|\\.)*)'"


def check(catalog, separator, sources):
    used = set()
    for source in sources:
        if source.name != catalog.name:
            used |= set(re.findall(r"\bt\(\s*" + text, source.read_text(encoding="utf-8")))
    translated = re.findall(r"^\s*" + text + r"\s*" + separator, catalog.read_text(encoding="utf-8"), re.M)
    assert used and used == set(translated), (catalog.name, sorted(used ^ set(translated)))
    assert len(translated) == len(set(translated)), (catalog.name, "duplicate text")


check(root / "src/nb.php", "=>", [root / "public/index.php", *(root / "src").glob("*.php")])
check(root / "public/language.js", ":", (root / "public").glob("*.js"))
print("OK: Norwegian translations match the texts in use")
