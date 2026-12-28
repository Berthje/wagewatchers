#!/usr/bin/env python3
"""Build the 2026 workplace municipality index from public geographic data.

Run with --check for an offline check using just Python. See docs/locations.md
for source licences, pinned build dependencies and the full reproduction check.
"""
import argparse
import csv
import hashlib
import io
import json
import re
import tempfile
import unicodedata
import urllib.request
import zipfile
from collections import Counter, defaultdict
from pathlib import Path

OUTPUT = Path(__file__).resolve().parents[2] / "resources/geography/locations.json"
INDEX_SHA256 = "3fea73342b95c1e75eb4880bd64ed76de004e535dbfa5ef1ee4c814efc685536"
STATBEL = "https://statbel.fgov.be/sites/default/files/files/opendata/"
CBS = "https://opendata.cbs.nl/ODataApi/odata/86312NED/"
FILES = {
    "refnis.zip": STATBEL + "REFNIS%20code/TU_COM_REFNIS-20250101.zip",
    "sectors.zip": STATBEL + "Statistische%20sectoren/sh_statbel_statistical_sectors_3812_20260101.shp.zip",
    "divisions-2019.xlsx": "https://statbel.fgov.be/sites/default/files/Over_Statbel_FR/Nomenclaturen/NIS6nwithnamefrom01012019.xlsx",
    "municipalities.xlsx": "https://www.cbs.nl/-/media/cbs/onze-diensten/methoden/classificaties/overig/gemeenten-alfabetisch-2026.xlsx",
    "settlements.json": CBS + "Woonplaatsen?$format=json",
    "crosswalk.json": CBS + "TypedDataSet?$format=json",
    "land.geojson": "https://api.pdok.nl/cbs/wijken-en-buurten-2026/ogc/v1/collections/gemeenten/items?f=json&limit=1000",
}
# Pin static files by bytes. Pin API responses by the columns used, ignoring
# service timestamps and row order. Never silently adopt a changed release.
SHA256 = {
    "refnis.zip": "2b4fd9cce780ca1104495dd7e2c81401991bc035ee41024695ca9e91882ebceb",
    "sectors.zip": "1fbc1a76518981bab7da5ccb20922b2d183fb651b569e9e92732bed0dad170f1",
    "divisions-2019.xlsx": "4cdd7c5ef318a7f6b803d44f945825efd7666eab0d04b7342dcbd841023a0235",
    "municipalities.xlsx": "4e8b43c6913ecf7cbddb165f41cab16ced952051ebeaf7a9cc2a62f1227dfbf7",
    "settlement rows": "d3394e7e4af7c6d17ecb53e7d8b2232b71f74840ebe31316ddbc853d1ed43883",
    "land rows": "48570c35697b27d9a5bb8bd54d448741742d05c3d35e0c582b5b2c1d003ee79e",
}

# Government code -> stable app key, region (same as province in NL), total
# municipalities and short UI labels in EN/NL/FR/DE order.
PROVINCES = {
    "BE": {
        "10000": ("antwerp", "flanders", 67, ["Antwerp", "Antwerpen", "Anvers", "Antwerpen"]),
        "20001": ("flemish_brabant", "flanders", 63, ["Flemish Brabant", "Vlaams-Brabant", "Brabant flamand", "Flämisch-Brabant"]),
        "30000": ("west_flanders", "flanders", 62, ["West Flanders", "West-Vlaanderen", "Flandre occidentale", "Westflandern"]),
        "40000": ("east_flanders", "flanders", 55, ["East Flanders", "Oost-Vlaanderen", "Flandre orientale", "Ostflandern"]),
        "70000": ("limburg", "flanders", 38, ["Limburg", "Limburg", "Limbourg", "Limburg"]),
        "04000": ("brussels", "brussels", 19, ["Brussels-Capital Region", "Brussels Hoofdstedelijk Gewest", "Région de Bruxelles-Capitale", "Region Brüssel-Hauptstadt"]),
        "20002": ("walloon_brabant", "wallonia", 27, ["Walloon Brabant", "Waals-Brabant", "Brabant wallon", "Wallonisch-Brabant"]),
        "50000": ("hainaut", "wallonia", 69, ["Hainaut", "Henegouwen", "Hainaut", "Hennegau"]),
        "60000": ("liege", "wallonia", 84, ["Liège", "Luik", "Liège", "Lüttich"]),
        "80000": ("luxembourg", "wallonia", 43, ["Luxembourg", "Luxemburg", "Luxembourg", "Luxemburg"]),
        "90000": ("namur", "wallonia", 38, ["Namur", "Namen", "Namur", "Namur"]),
    },
    "NL": {
        "PV20": ("groningen", "groningen", 10, ["Groningen", "Groningen", "Groningue", "Groningen"]),
        "PV21": ("friesland", "friesland", 18, ["Friesland", "Fryslân", "Frise", "Friesland"]),
        "PV22": ("drenthe", "drenthe", 12, ["Drenthe"] * 4),
        "PV23": ("overijssel", "overijssel", 25, ["Overijssel"] * 4),
        "PV24": ("flevoland", "flevoland", 6, ["Flevoland"] * 4),
        "PV25": ("gelderland", "gelderland", 51, ["Gelderland", "Gelderland", "Gueldre", "Gelderland"]),
        "PV26": ("utrecht", "utrecht", 26, ["Utrecht"] * 4),
        "PV27": ("north_holland", "north_holland", 44, ["North Holland", "Noord-Holland", "Hollande-Septentrionale", "Nordholland"]),
        "PV28": ("south_holland", "south_holland", 50, ["South Holland", "Zuid-Holland", "Hollande-Méridionale", "Südholland"]),
        "PV29": ("zeeland", "zeeland", 13, ["Zeeland", "Zeeland", "Zélande", "Zeeland"]),
        "PV30": ("north_brabant", "north_brabant", 56, ["North Brabant", "Noord-Brabant", "Brabant-Septentrional", "Nordbrabant"]),
        "PV31": ("limburg", "limburg", 31, ["Limburg", "Limburg", "Limbourg", "Limburg"]),
    },
}
# Keep previously stored identifiers even when a locality now displays the
# parent municipality's name. Never infer a municipality from a name alone.
LEGACY = {
    "11002": "antwerp", "44021": "ghent", "31005": "bruges", "24062": "leuven",
    "12025": "mechelen", "71072": "hasselt", "71016": "genk", "34022": "kortrijk",
    "35013": "ostend", "36015": "roeselare", "41002": "aalst", "46021": "sint_niklaas",
    "13040": "turnhout", "23094": "zaventem", "23088": "vilvoorde", "21004": "brussels",
    "21001": "anderlecht", "21009": "ixelles", "21015": "schaerbeek", "62063": "liege",
    "92094": "namur", "52011": "charleroi", "53053": "mons", "57081": "tournai",
    "25112": "wavre", "25121": "louvain_la_neuve", "63079": "verviers",
    "63023": "eupen", "81001": "arlon", "25072": "nivelles",
    "GM0363": "amsterdam", "GM0599": "rotterdam", "GM0518": "the_hague",
    "GM0344": "utrecht", "GM0772": "eindhoven", "GM0014": "groningen",
    "GM0855": "tilburg", "GM0034": "almere", "GM0758": "breda", "GM0268": "nijmegen",
    "GM0202": "arnhem", "GM0200": "apeldoorn", "GM0153": "enschede", "GM0392": "haarlem",
    "GM0307": "amersfoort", "GM0796": "den_bosch", "GM0193": "zwolle", "GM0546": "leiden",
    "GM0935": "maastricht", "GM0080": "leeuwarden", "GM0503": "delft", "GM0361": "alkmaar",
    "GM0505": "dordrecht", "GM0394": "hoofddorp", "GM0479": "zaandam",
    "GM0402": "hilversum", "GM0362": "amstelveen", "GM0995": "lelystad", "GM0106": "assen",
    "GM0114": "emmen", "GM0687": "middelburg", "GM0718": "vlissingen", "GM0983": "venlo",
    "GM0917": "heerlen", "GM0150": "deventer", "GM0289": "wageningen", "GM0861": "veldhoven",
}
# Statbel REFNIS merger notices. Older codes contribute names only.
MERGERS = {
    "12041": "12030 12034", "44083": "44011 44049", "44084": "44001 44029",
    "44085": "44036 44072 44080", "45068": "45017 45057", "72042": "71047 72040",
    "72043": "72025 72029", "82039": "82003 82005", "11002": "11007",
    "23106": "23023 23024 23032", "37021": "37018 37012", "37022": "37015 37007",
    "44086": "44048 44012", "44087": "44034 44073", "44088": "44043 44040",
    "46029": "46014 44045", "46030": "46003 46013 11056", "71071": "71057 71069",
    "71072": "71022 73040", "73110": "73006 73032", "73111": "73083 73009",
}
# The 2019 Hainaut arrondissement changes also moved the district prefix
# used to disambiguate former municipalities in historical REFNIS rows.
FORMER_DISTRICT = {
    "51067": "55", "51068": "55", "51069": "55", "55085": "52", "55086": "52",
    "57096": "54", "57097": "54", "58001": "55", "58002": "56", "58003": "56", "58004": "56",
}
BE_ENGLISH = {"11002": "Antwerp", "44021": "Ghent", "31005": "Bruges", "35013": "Ostend", "21004": "Brussels"}
BE_GERMAN_AREA = {"63001", "63012", "63013", "63023", "63040", "63048", "63061", "63067", "63087"}
NL_TRANSLATIONS = {
    "GM0518": ["The Hague", "Den Haag", "La Haye", "Den Haag"],
    "GM0014": ["Groningen", "Groningen", "Groningue", "Groningen"],
    "GM0855": ["Tilburg", "Tilburg", "Tilbourg", "Tilburg"],
    "GM0758": ["Breda", "Breda", "Bréda", "Breda"],
    "GM0268": ["Nijmegen", "Nijmegen", "Nimègue", "Nimwegen"],
    "GM0202": ["Arnhem", "Arnhem", "Arnhem", "Arnheim"],
    "GM0796": ["Den Bosch", "’s-Hertogenbosch", "Bois-le-Duc", "Herzogenbusch"],
    "GM0546": ["Leiden", "Leiden", "Leyde", "Leiden"],
    "GM0687": ["Middelburg", "Middelburg", "Middelbourg", "Middelburg"],
    "GM0718": ["Vlissingen", "Vlissingen", "Flessingue", "Vlissingen"],
}
EXTRA_ALIASES = {
    "11002": ["A’pen", "Berendrecht", "Zandvliet", "Lillo"],
    "12025": ["Mecheln"],
    "21004": ["BXL", "Brussels Capital", "Laken", "Laeken", "Haren", "Neder-Over-Heembeek"],
    "25121": ["Louvain-la-Neuve", "LLN", "Ottignies"],
    "46021": ["Sint Niklaas"], "62063": ["Liege"], "81001": ["Arel"],
    "GM0363": ["A’dam", "A'dam"], "GM0599": ["R’dam", "R'dam"],
    "GM0518": ["’s-Gravenhage"], "GM0796": ["s Hertogenbosch"],
    "GM0935": ["Mestreech"], "GM0080": ["Ljouwert"], "GM0505": ["Dordt"],
    "GM0718": ["Flushing"],
}


def require(ok, message):
    if not ok:
        raise ValueError(message)


def verify_digest(name, digest):
    require(digest == SHA256[name], f"{name} changed ({digest}). Review the upstream source before updating.")


def verify_rows(name, rows):
    digest = hashlib.sha256()
    for row in sorted(rows):
        digest.update(json.dumps(row, ensure_ascii=False, separators=(",", ":"), sort_keys=True).encode() + b"\n")
    verify_digest(name, digest.hexdigest())


def sources(cache, offline):
    files = {}
    for name, url in FILES.items():
        path = cache / name
        if not path.is_file():
            require(not offline, f"Missing cached source {name}")
            print(f"Downloading {name}", flush=True)
            with urllib.request.urlopen(url, timeout=180) as response:
                data = response.read()
            if name in SHA256:
                verify_digest(name, hashlib.sha256(data).hexdigest())
            path.write_bytes(data)
        elif name in SHA256:
            verify_digest(name, hashlib.sha256(path.read_bytes()).hexdigest())
        files[name] = path
    return files


def city_key(country, code):
    return LEGACY.get(code, f"{country.lower()}_{code.removeprefix('GM')}")


def bare(name):
    return name.split(" (")[0].strip()


def submunicipalities(code, name, historical):
    # NIS6 strings describe statistical territory. Do not copy partial transfers,
    # fragments of neighbouring councils, or street-level geographic descriptors.
    if name.startswith(("PARTIE", "GEBIETSTEIL", "MODIFICATION DE LIMITE", "BRUSSEL", "BRUXELLES", "ANDERLECHT-")):
        return []
    primary = re.split(r"[(+&*]| GEBIETSTEIL", name)[0].strip()
    if not primary or "(PARTIE)" in name or "(GEBIETSTEIL)" in name:
        return []

    # Restore diacritics and language variants only where one retired
    # municipality in the same district matches the Statbel division.
    district = FORMER_DISTRICT.get(code, code[:2])
    match = historical.get((district, folded(primary)), set())
    if len(match) == 1:
        return next(iter(match))
    # These divisions group several settlements with spaced hyphens.
    if code in {"31006", "38002", "38025", "57081", "92094"} and " - " in primary:
        return [s for place in primary.split(" - ") for s in submunicipalities(code, place, historical)]
    if code == "63086" and primary.startswith("TROIS-PONTS "):
        return submunicipalities(code, primary.removeprefix("TROIS-PONTS "), historical)
    title = primary.replace(" - ", "-").title()
    return [title.replace("Ij", "IJ") if primary.startswith("IJ") else title]


def belgium(files):
    import openpyxl
    import shapefile
    from shapely.geometry import shape

    with zipfile.ZipFile(files["refnis.zip"]) as archive:
        table = archive.read(archive.namelist()[0]).decode("cp1252").splitlines()
    ref = list(csv.reader(table, delimiter="|"))[1:]
    current = {r[1]: r for r in ref if r[-1] == "31/12/9999"}
    former = {r[1]: r for r in ref if r[0] == "4" and r[-1][-4:] in ("2018", "2024")}
    historical = defaultdict(set)
    for row in ref:
        if row[0] == "4" and row[-1] != "31/12/9999":
            labels = tuple(sorted(set(map(bare, row[3:6]))))
            for label in labels:
                historical[row[1][:2], folded(label)].add(labels)
    cities, parts = {}, defaultdict(list)
    aliases = defaultdict(set)
    for code, old_codes in MERGERS.items():
        for old_code in old_codes.split():
            aliases[code].update(bare(n) for n in former[old_code][3:6])

    with zipfile.ZipFile(files["sectors.zip"]) as archive:
        streams = {ext: io.BytesIO(archive.read(next(n for n in archive.namelist() if n.endswith("." + ext))))
                   for ext in ("dbf", "shp", "shx")}
    divisions = set()
    with shapefile.Reader(**streams) as reader:
        require(len(reader) == 20781, "Unexpected number of Statbel sectors")
        for feature in reader.iterShapeRecords():
            r = feature.record
            code = r.CNIS5_2026
            province = r.CNIS_PROVI or r.CNIS_REGIO
            require(current[code][0] == "4" and current[current[code][2]][2] == province,
                    f"Belgian geographic hierarchy mismatch for {code}")
            require((r.CNIS_REGIO == "04000" and not r.CNIS_PROVI) or current[province][2] == r.CNIS_REGIO,
                    f"Unexpected Belgian region for {code}")
            nl, fr, de = r.T_MUN_NL, r.T_MUN_FR, r.T_MUN_DE
            local = de if code in BE_GERMAN_AREA else (nl if r.CNIS_REGIO == "02000" else fr)
            labels = [BE_ENGLISH.get(code, local), nl, fr, de]
            if code in ("46021", "62093"):
                labels[2] += f" ({PROVINCES['BE'][province][3][2]})"
            require(cities.setdefault(code, (province, labels)) == (province, labels),
                    f"Inconsistent Belgian sector labels for {code}")
            aliases[code].update(map(bare, current[code][3:6]))
            divisions.add((code, r.C_NIS6, r.T_NIS6_NL, r.T_NIS6_FR))
            parts[code].append(shape(feature.shape.__geo_interface__))
    require(len(divisions) == 2616, "Unexpected number of Belgian NIS6 divisions")
    require(set(cities) == {k for k, r in current.items() if r[0] == "4"}, "Missing Belgian municipality")
    # Mergers can collapse the previous divisions. Tongeren-Borgloon, for
    # instance, now has two NIS6 rows. Retain the former settlement names.
    successors = {old: new for new, codes in MERGERS.items() for old in codes.split()}
    with files["divisions-2019.xlsx"].open("rb") as stream:
        workbook = openpyxl.load_workbook(stream, read_only=True)
        for old, _, _, nis6, nl, fr in workbook.worksheets[0].iter_rows(min_row=2, values_only=True):
            if old in successors and nis6[-1].isalpha():
                divisions.add((successors[old], nis6, nl, fr))
        workbook.close()
    for code, _, nl, fr in sorted(divisions):
        for name in (nl, fr):
            for alias in submunicipalities(code, name, historical):
                if folded(alias) not in {folded(x) for x in cities[code][1] + list(aliases[code])}:
                    aliases[code].add(alias)
    return assemble("BE", cities, aliases, parts, 3812)


def netherlands(files):
    import openpyxl
    import pyproj
    import shapely

    cities, parts, names = {}, {}, {}
    aliases = defaultdict(set)
    with files["municipalities.xlsx"].open("rb") as stream:
        workbook = openpyxl.load_workbook(stream, read_only=True)
        for _, code, label, _, province, pname in workbook["Gemeenten_alfabetisch"].iter_rows(min_row=2, values_only=True):
            require(code not in cities and PROVINCES["NL"][province][3][1] == pname, f"Dutch province mismatch for {code}")
            base = bare(label)
            labels = NL_TRANSLATIONS.get(code, [base] * 4)
            if base == "Bergen":
                labels = [f"{base} ({p})" for p in PROVINCES["NL"][province][3]]
            cities[code] = (province, labels)
            names[code] = label
            aliases[code].update([label, base])
        workbook.close()

    places = {r["Key"].strip(): r["Title"].strip()
              for r in json.loads(files["settlements.json"].read_bytes())["value"]}
    rows = [(r["Woonplaatsen"], r["Code_3"].strip(), r["Naam_2"].strip(), r["Code_5"].strip(), places[r["Woonplaatsen"]])
            for r in json.loads(files["crosswalk.json"].read_bytes())["value"]]
    require(len(rows) == len(places) == len({r[0] for r in rows}) == 2502, "Incomplete CBS settlement mapping")
    verify_rows("settlement rows", rows)
    for _, code, label, province, title in rows:
        require(cities[code][0] == province and names[code] == label, f"Settlement outside municipality {code}")
        # BAG sometimes incorporates a province or municipality abbreviation.
        # Keep the qualified spelling and offer the plain name to every match.
        plain = re.sub(r" (?:L|Gld|Ut|Gn|GN|NH|NB|AC)$", "", bare(title))
        aliases[code].update([title, plain])

    # PDOK splits land and water into separate features and includes one
    # administrative placeholder for foreign territory. Retain only Dutch land.
    geo = json.loads(files["land.geojson"].read_bytes())
    land = [(f["properties"]["gm_code"], f["properties"]["gm_naam"], f["geometry"])
            for f in geo["features"] if f["properties"]["water"] == "NEE"]
    require(len(land) == 342 and {p[0] for p in land} == set(cities), "Incomplete Dutch land geometry")
    verify_rows("land rows", land)
    project = pyproj.Transformer.from_crs(4326, 3035, always_xy=True)
    for code, name, geometry in land:
        require(names[code] == name, f"PDOK municipality mismatch for {code}")
        polygon = shapely.force_2d(shapely.from_geojson(json.dumps(geometry)))
        parts[code] = [shapely.transform(polygon, project.transform, interleaved=False)]
    return assemble("NL", cities, aliases, parts, 3035)


def centre(parts, to_wgs84):
    import shapely

    def inside(point):
        lon, lat = to_wgs84.transform(point.x, point.y)
        lat, lon = round(lat, 5), round(lon, 5)
        rounded = shapely.Point(*to_wgs84.transform(lon, lat, direction="INVERSE"))
        if any(part.contains(rounded) for part in parts):
            return [lat, lon]
        return None

    # Area-weighted centroid of the input sectors. If that misses the land
    # (islands, a large lake or a concavity), use an interior label point.
    point = inside(shapely.GeometryCollection(parts).centroid)
    if point:
        return point
    land = shapely.union_all([part if part.is_valid else shapely.make_valid(part) for part in parts])
    largest = max(shapely.get_parts(land), key=lambda p: p.area)
    point = inside(largest.representative_point())
    require(point, "Rounded label point fell outside the source geometry")
    return point


def folded(name):
    return "".join(c for c in unicodedata.normalize("NFKD", name.casefold()) if c.isalnum())


def assemble(country, cities, aliases, parts, crs):
    import pyproj

    project = pyproj.Transformer.from_crs(crs, 4326, always_xy=True)
    provinces, result = {}, {}
    grouped = defaultdict(list)
    for code, (province, labels) in sorted(cities.items()):
        key, region, _, _ = PROVINCES[country][province]
        grouped[province].extend(parts[code])
        options = (aliases[code] | set(EXTRA_ALIASES.get(code, []))) - set(labels)
        result[city_key(country, code)] = {
            "code": code, "region": region, "province": key, "labels": labels,
            "aliases": sorted(options, key=lambda x: (folded(x), x)), "centre": centre(parts[code], project),
        }
    for code, (key, region, _, labels) in PROVINCES[country].items():
        provinces[key] = {"code": code, "region": region, "labels": labels, "centre": centre(grouped[code], project)}
    return {"provinces": provinces, "cities": result}


def validate(data):
    require(set(data) == set(PROVINCES), "Unexpected country set")
    codes = set()
    for country, spec in PROVINCES.items():
        provinces, cities = data[country]["provinces"], data[country]["cities"]
        require(set(provinces) == {s[0] for s in spec.values()}, f"Province set changed in {country}")
        counts = Counter(city["province"] for city in cities.values())
        for code, (key, region, expected, labels) in spec.items():
            province = provinces[key]
            require((province["code"], province["region"], province["labels"], counts[key]) ==
                    (code, region, labels, expected), f"Invalid {country} province {key}")
        for row in [*provinces.values(), *cities.values()]:
            lat, lon = row["centre"]
            in_bounds = 49.45 < lat < 51.55 and 2.5 < lon < 6.42 if country == "BE" else 50.74 < lat < 53.57 and 3.34 < lon < 7.24
            require(in_bounds, f"Map point outside {country} for {row['code']}")
            require(len(row["labels"]) == 4 and all(s.strip() == s and s for s in row["labels"]),
                    f"Missing label for {row['code']}")
        for key, city in cities.items():
            code = city["code"]
            pattern = r"[0-9]{5}" if country == "BE" else r"GM[0-9]{4}"
            require(code not in codes and re.fullmatch(pattern, code) and key == city_key(country, code),
                    f"Invalid municipality key or code {key}")
            codes.add(code)
            require(provinces[city["province"]]["region"] == city["region"], f"Wrong region for {key}")
            aliases = city["aliases"]
            require(len(aliases) == len(set(aliases) - set(city["labels"])) and
                    all(alias == alias.strip() and folded(alias) for alias in aliases), f"Invalid aliases for {key}")
            require(not any(re.search(r"MODIFICATION DE LIMITE|GEBIETSTEIL|PARTIE DE|WIJZIGING VAN", a.upper()) for a in aliases),
                    f"Statistical boundary note in {key}")
        for language in range(4):
            names = [folded(r["labels"][language]) for r in cities.values()]
            require(len(set(names)) == len(names), f"Ambiguous {country} municipal labels in language {language}")
    require(set(LEGACY) <= codes and len(LEGACY) == 67, "Missing a previously curated key")
    require(len(codes) == 907, "Unexpected number of municipalities")
    examples = {
        "BE": {
            "Sint-Niklaas": {"sint_niklaas"}, "Saint-Nicolas": {"sint_niklaas", "be_62093"},
            "Borsbeek": {"antwerp"}, "Zwijndrecht": {"be_46030"}, "Tongeren": {"be_73111"},
            "Bertogne": {"be_82039"}, "Kortessem": {"hasselt"}, "LLN": {"louvain_la_neuve"},
            "Laeken": {"brussels"}, "Koninksem": {"be_73111"}, "Montegnée": {"be_62093"},
            "Mecheln": {"mechelen"},
        },
        "NL": {
            "Bergen": {"nl_0373", "nl_0893"}, "Hoofddorp": {"hoofddorp"}, "Zaandam": {"zaandam"},
            "Haarlemmermeer": {"hoofddorp"}, "Den Haag": {"the_hague"}, "'s-Gravenhage": {"the_hague"},
            "Amsterdam": {"amsterdam"},
        },
    }
    for country, cases in examples.items():
        for term, expected in cases.items():
            found = {key for key, row in data[country]["cities"].items()
                     if folded(term) in map(folded, row["labels"] + row["aliases"])}
            require(found == expected, f"Unexpected matches for {country} {term}: {found}")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true", help="Validate the committed data, or compare a rebuild with --cache")
    parser.add_argument("--cache", type=Path, help="Reuse public source files from a directory outside the repository")
    parser.add_argument("--offline", action="store_true", help="Forbid downloads when rebuilding")
    args = parser.parse_args()
    if args.check and not args.cache:
        encoded = OUTPUT.read_bytes()
        data = json.loads(encoded)
        validate(data)
        require(hashlib.sha256(encoded).hexdigest() == INDEX_SHA256, "The checked-in geography index changed")
    else:
        with tempfile.TemporaryDirectory() as tmp:
            cache = args.cache or Path(tmp)
            if args.offline and not args.cache:
                parser.error("--offline requires --cache for a rebuild")
            cache.mkdir(parents=True, exist_ok=True)
            files = sources(cache, args.offline)
            data = {"BE": belgium(files), "NL": netherlands(files)}
        validate(data)
        encoded = (json.dumps(data, ensure_ascii=False, separators=(",", ":")) + "\n").encode()
        if args.check:
            require(OUTPUT.read_bytes() == encoded, "Rebuild differs from the checked-in index")
        else:
            OUTPUT.parent.mkdir(parents=True, exist_ok=True)
            OUTPUT.write_bytes(encoded)
    for country, group in data.items():
        aliases = sum(len(item["aliases"]) for item in group["cities"].values())
        print(f"{country}  {len(group['provinces'])} province options, {len(group['cities'])} municipalities, {aliases} aliases")
    print(f"SHA256 {hashlib.sha256(OUTPUT.read_bytes()).hexdigest()}  {OUTPUT.name}")


if __name__ == "__main__":
    main()
