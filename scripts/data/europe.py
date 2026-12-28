"""Build the local European location index from public geographic reference files.
Pass a private cache directory. Use --download explicitly to fetch missing sources.
See docs/locations.md for attribution, scope, limitations and the Belgium/NL index.
"""
import argparse
from collections import defaultdict
import hashlib
import json
from pathlib import Path
import subprocess
from time import sleep
from urllib.request import Request, urlopen
import zipfile

ROOT = Path(__file__).resolve().parents[2] / "resources/geography"
COUNTRIES = "AD AL AM AT AZ BA BE BG BY CH CY CZ DE DK EE ES FI FR GB GE GR HR HU IE IS IT KZ LI LT LU LV MC MD ME MK MT NL NO PL PT RO RS RU SE SI SK SM TR UA VA XK".split()
LANGUAGES = ["en", "nl", "fr", "de"]
DIRECT = set(COUNTRIES) - {"BE", "NL"}
# The second administrative tier can be extremely fine. Offer it as a separate
# filter only where it complements rather than repeats the region or town.
SECOND = set("AL AT BA BY CH CZ DE ES FI FR GB GE GR HU IE IT KZ PL RS RU SK TR UA".split())


def source(cache, name, download):
    path = cache / name
    if not path.exists() and download:
        cache.mkdir(parents=True, exist_ok=True)
        suffix = "alternatenames/" if name[:2] in DIRECT and name.endswith(".zip") else ""
        url = "https://download.geonames.org/export/dump/" + suffix + name
        req = Request(url, headers={"User-Agent": "WageWatchers open reference data/1.0"})
        with urlopen(req, timeout=90) as response:
            data = response.read()
        if name.endswith(".zip"):
            import io
            if not zipfile.is_zipfile(io.BytesIO(data)):
                raise ValueError(name)
        path.write_bytes(data)
        sleep(0.35)
    return path


def rows(path):
    if path.suffix == ".zip":
        with zipfile.ZipFile(path) as archive, archive.open(path.stem + ".txt") as data:
            for line in data:
                yield line.decode("utf-8").rstrip("\r\n").split("\t")
    else:
        with path.open(encoding="utf-8") as data:
            for line in data:
                if line.strip() and not line.startswith("#"):
                    yield line.rstrip("\r\n").split("\t")


def localized(path, ids, native):
    found = defaultdict(dict)
    for row in rows(path):
        if len(row) < 8:
            continue
        _, code, lang, name, preferred, short, colloquial, historic = row[:8]
        if code not in ids or lang not in {*LANGUAGES, *native} or historic or colloquial:
            continue
        if not name or len(name) > 96 or any(c in name for c in "<>{}\r\n"):
            continue
        if name == "Pristina Districte":
            name = "Pristina District"
        rank = (preferred == "1", short != "1")
        if lang not in found[code] or found[code][lang][0] < rank:
            found[code][lang] = (rank, name)
    return {code: {lang: entry[1] for lang, entry in names.items()} for code, names in found.items()}


def labelset(terms, row):
    code, label, ascii_name = row[:3]
    names = terms.get(code, {})
    labels = [names.get(lang, label) for lang in LANGUAGES]
    overrides = {
        ("146267", "fr"): "Nicosie", ("2638360", "fr"): "Écosse",
        ("2641364", "nl"): "Noord-Ierland",
    }
    labels = [overrides.get((code, lang), text) for lang, text in zip(LANGUAGES, labels)]
    other = list(dict.fromkeys([label, ascii_name, *names.values()]))
    return (labels[0] if len(set(labels)) == 1 else labels), [s for s in other if s and s not in labels]


def territories(countries):
    script = """const countries=JSON.parse(process.argv[1]);
    const labels=(locale,iso)=>new Intl.DisplayNames(locale,{type:'region'}).of(iso)
    console.log(JSON.stringify(Object.fromEntries(Object.entries(countries).map(([iso,ls])=>
        [iso,[...['en','nl','fr','de'],...ls].map(l=>labels(l,iso))]))))"""
    return json.loads(subprocess.check_output(["node", "-e", script, json.dumps(countries)]))


def render(filename, payload, check):
    body = (json.dumps(payload, ensure_ascii=False, separators=(",", ":")) + "\n").encode()
    file = ROOT / filename
    if check:
        if file.read_bytes() != body:
            raise ValueError("Rebuild required for " + file.name)
    else:
        file.write_bytes(body)


def generate(cache, download, check):
    files = {f: source(cache, f, download) for f in [
        "countryInfo.txt", "admin1CodesASCII.txt", "admin2Codes.txt", "cities1000.zip",
        *[iso + ".zip" for iso in sorted(DIRECT)]
    ]}
    countries = {r[0]: r for r in rows(files["countryInfo.txt"]) if r[0] in COUNTRIES}
    assert sorted(countries) == COUNTRIES
    native = {iso: [s.split("-")[0] for s in r[15].split(",")[:4] if s] for iso, r in countries.items()}
    translated = territories(native)
    summaries = {}
    regions = {k: (code, a, b) for k, a, b, code in rows(files["admin1CodesASCII.txt"]) if k[:2] in DIRECT}
    divisions = {k: (code, a, b) for k, a, b, code in rows(files["admin2Codes.txt"]) if k[:2] in DIRECT}
    malta = {k.split(".")[-1]: k for k in divisions if k.startswith("MT.")}
    groups = defaultdict(list)
    for a in rows(files["cities1000.zip"]):
        if a[8] in DIRECT and a[6] == "P" and a[7] not in {"PPLQ", "PPLH", "PPLW", "PPLX", "PPLCH", "PPLS"}:
            groups[a[8]].append(a)

    extra = {"GB": ["UK", "U.K.", "Britain", "Great Britain", "England", "Scotland", "Wales", "Northern Ireland"],
             "NL": ["Holland"], "CZ": ["Czech Republic"], "XK": ["Kosova", "Kosovë"],
             "TR": ["Turkey", "Türkiye"], "VA": ["Holy See"], "MK": ["Macedonia"], "IE": ["Éire"]}
    directory = {}
    count = [0, 0, 0]
    for iso in COUNTRIES:
        country = countries[iso]
        names = translated[iso]
        summaries[iso] = {
            "labels": names[:4],
            "aliases": list(dict.fromkeys([country[4], *names[4:], *extra.get(iso, [])])),
            "currency": "EUR" if iso == "BG" else country[10],
        }
        if iso not in DIRECT:
            continue
        cities, states, areas = {}, {}, {}
        places = sorted(groups[iso], key=lambda x: (-int(x[14] or 0), int(x[0])))
        ids = {x[0] for x in places}
        for data in (regions, divisions):
            ids.update(row[0] for code, row in data.items() if code.startswith(iso + "."))
        terms = localized(files[iso + ".zip"], ids, native[iso])
        for a in places:
            state = iso + "." + a[10]
            area = state + "." + a[11]
            if iso == "MT" and a[10] in malta:
                area = malta[a[10]]
                state = area.rsplit(".", 1)[0]
            point = [round(float(a[4]), 5), round(float(a[5]), 5)]
            assert -90 < point[0] < 90 and -180 <= point[1] <= 180
            region, province = "national", None
            if state in regions:
                region = "r" + regions[state][0]
                if region not in states:
                    states[region] = [*labelset(terms, regions[state]), point]
            if iso in SECOND and area in divisions and region != "national":
                province = "p" + divisions[area][0]
                if province not in areas:
                    labels, aliases = labelset(terms, divisions[area])
                    if labels == states[region][0] or iso == "CH":
                        # Some aliases refer to the parent canton or region.
                        labels, aliases = labelset({}, divisions[area])
                    areas[province] = [region, labels, aliases, point]
            cities["c" + a[0]] = [region, province, *labelset(terms, a), point]

        for code, row in regions.items():
            if code.startswith(iso + ".") and "r" + row[0] not in states:
                states["r" + row[0]] = [*labelset(terms, row), None]
        assert cities and len(cities) == len(places)
        if iso == "VA":
            states["national"] = [names[:4], [], next(iter(cities.values()))[-1]]
        elif any(v[0] == "national" for v in cities.values()):
            states["national"] = [["Region unspecified", "Regio onbekend", "Région non précisée", "Region nicht angegeben"], [], None]
        for c in cities.values():
            assert c[0] in states and (c[1] is None or areas[c[1]][0] == c[0])
        directory[iso] = {"regions": states, "provinces": areas}
        summaries[iso]["centre"] = next(iter(cities.values()))[-1]
        render(iso + ".json", {"regions": states, "provinces": areas, "cities": cities}, check)
        for i, data in enumerate((states, areas, cities)):
            count[i] += len(data)
    render("regions.json", directory, check)
    render("europe.json", summaries, check)
    render("attribution.json", {name: hashlib.sha256(path.read_bytes()).hexdigest() for name, path in files.items()}, check)
    print("Markets, additional regions, subdivisions and towns", len(summaries), *count)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("cache", type=Path)
    parser.add_argument("--check", action="store_true")
    parser.add_argument("--download", action="store_true")
    args = parser.parse_args()
    generate(args.cache, args.download, args.check)
