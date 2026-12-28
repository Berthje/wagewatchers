"""Check each market's inputs, provenance and units. Build the public source register."""
import argparse
import json
import re
from pathlib import Path
from urllib.parse import urlsplit

ROOT = Path(__file__).resolve().parents[2]
RESOURCES = ROOT / "resources"
LOCAL = {
    "BE": {
        "period": "month",
        "terms": "Vakantiegeld, eindejaarspremie, maaltijdcheques, ecocheques, bedrijfswagen, mobiliteitsbudget, groepsverzekering",
        "sources": [
            {
                "name": "FPS Employment · pay",
                "url": "https://werk.belgie.be/nl/themas/verloning/loon"
            },
            {
                "name": "RSZ · holiday pay",
                "url": "https://www.socialsecurity.be/employer/instructions/dmfa/nl/latest/instructions/salary/particularcases/holidaypay.html"
            },
            {
                "name": "RSZ · meal vouchers",
                "url": "https://www.socialsecurity.be/employer/instructions/dmfa/nl/latest/instructions/salary/particularcases/lunchcheques/salaryfeatures.html"
            },
            {
                "name": "FPS Employment · eco vouchers",
                "url": "https://werk.belgie.be/nl/themas/verloning/ecocheques"
            },
            {
                "name": "RSZ · mobility budget",
                "url": "https://www.socialsecurity.be/employer/instructions/dmfa/nl/latest/instructions/salary/particularcases/mobilitybudget.html"
            },
            {
                "name": "Federal mobility budget · spending",
                "url": "https://mobiliteitsbudget.be/nl/5-waar-kan-je-het-mobiliteitsbudget-aan-besteden"
            },
            {
                "name": "RSZ · expenses",
                "url": "https://www.socialsecurity.be/employer/instructions/dmfa/nl/latest/instructions/salary/particularcases/expensesreimbursement.html"
            }
        ]
    },
    "NL": {
        "period": "month",
        "terms": "Vakantiegeld, 13e maand, IKB, pensioen, leaseauto, expatregeling",
        "sources": [
            {
                "name": "Rijksoverheid · holiday pay",
                "url": "https://www.rijksoverheid.nl/themas/werk/vakantiedagen-en-vakantiegeld/vakantiegeld/vraag-en-antwoord/vakantiedagen-en-vakantiegeld/hoe-hoog-is-mijn-vakantiegeld"
            },
            {
                "name": "Business.gov.nl · year-end pay",
                "url": "https://business.gov.nl/staff/terms-of-employment/13th-month-or-year-end-bonus-for-your-staff/"
            },
            {
                "name": "CAO Rijk · IKB",
                "url": "https://www.caorijk.nl/cao-rijk/1.-algemeen/hoofdstuk-9/individueel-keuzebudget"
            },
            {
                "name": "Belastingdienst · commuting",
                "url": "https://www.belastingdienst.nl/wps/wcm/connect/bldcontentnl/berichten/nieuws/verhoging-onbelaste-kilometervergoeding-hoe-verwerkt-u-dit-in-de-loonaangifte"
            },
            {
                "name": "Business.gov.nl · homeworking",
                "url": "https://business.gov.nl/staff/health-and-safety/working-from-home-your-employees-rights/"
            },
            {
                "name": "Belastingdienst · expatregeling",
                "url": "https://www.belastingdienst.nl/wps/wcm/connect/nl/buitenland/content/ik-kom-in-nederland-werken-30-procent-regeling-aanvragen"
            }
        ]
    }
}
KEYS = {"country", "period", "currency", "sole", "company", "pay_hint", "benefits", "sources"}
RULES = {"cash", "funded", "expense", "mobility", "context"}
RESERVED = {"equity", "stock_options", "share_purchase", "future_equity", "company_car", "ikb", "meal_vouchers", "mobility_budget"}
SAME_KIND = {"bonus":"cash", "commission":"cash", "pension":"funded", "expenses":"expense", "insurance":"funded", "commute":"expense", "employer_bike":"mobility"}


def read(path):
    return json.loads(path.read_text(encoding="utf-8"))


def line(text):
    return isinstance(text, str) and text == text.strip() and text and not set(text).intersection("<>{}\n\r")


def translated(text):
    return isinstance(text, list) and len(text) == 4 and all(line(t) for t in text)


def verify(code, currency):
    if code in LOCAL:
        return LOCAL[code]
    obj = read(RESOURCES / "markets" / (code + ".json"))
    assert set(obj) == KEYS and obj["country"] == code and obj["currency"] == currency, code
    assert translated(obj["pay_hint"]) and obj["period"] in {"month", "year"}, code
    for kind in ["sole", "company"]:
        forms = obj[kind]
        assert isinstance(forms, list) and len(forms) == len(set(forms)) <= 3 and all(line(s) for s in forms), code
    keys = set()
    for item in obj["benefits"]:
        key, kind = item["key"], item["kind"]
        assert set(item) == {"key","kind","local","source","labels","help"}, (code,key)
        assert re.fullmatch(r"[a-z][a-z_]{2,31}", key) and key not in RESERVED | keys, (code,key)
        assert kind in RULES and SAME_KIND.get(key,kind) == kind, (code,key)
        assert translated(item["help"]) and translated(item["labels"]) and line(item["local"]), (code,key)
        assert type(item["source"]) is int and 0 <= item["source"] < len(obj["sources"]), (code,key)
        keys.add(key)
    assert keys, code
    return obj


def reference(source):
    name, url = source["name"], source["url"]
    parts = urlsplit(url)
    assert set(source) == {"name","url"} and line(name) and line(url), name
    assert parts.scheme == "https" and parts.hostname and not parts.username and " " not in url, name
    return f'[{name.replace("[", "(").replace("]", ")")}](<{url}>)'


def run(check):
    markets = read(RESOURCES / "geography/europe.json")
    codes = {p.stem for p in (RESOURCES / "markets").glob("*.json")}
    assert codes == set(markets) - set(LOCAL), sorted(codes ^ (set(markets) - set(LOCAL)))
    result = [
        "# Work countries and pay conventions", "",
        "Reviewed on 28 December 2026. A country determines the reporting currency, initial pay period, local benefit prompts and business forms. The interface language is independent. A person can change the pay period to match their payslip. Regular monthly base pay is multiplied by twelve. Include additional months, allowances or holiday supplements only if they were paid outside that base.", "",
        "Each example describes a possible arrangement. Availability can vary by sector, collective agreement or employer. WageWatchers does not decide eligibility, calculate taxes or infer an award from local law. All salary figures come from manual website submissions.", "",
        "English, Dutch, French and German prompts share stable field keys. The local name helps contributors recognise a line on their payslip. The [calculation guide](packs.md) explains the different treatment of cash, employer-funded benefits, mobility, expenses and context. [Display conversion](currency.md) is optional. [Locations and roles](locations.md) use separate reference data.", "",
        "The [European Central Bank](https://www.ecb.europa.eu/euro/changeover/bulgaria/html/index.en.html) dates Bulgaria’s euro changeover to January 2026. Bulgarian entries before that month are outside the current currency definition.", "",
        "## Country index", "",
        "| Country | Currency | Default | Local payslip terms |",
        "| --- | --- | --- | --- |",
    ]
    blocks, count = [], 0
    for code, meta in sorted(markets.items(), key=lambda item:item[1]["labels"][0]):
        name = meta["labels"][0]
        obj = verify(code, meta["currency"])
        if code in LOCAL:
            path = "../app/Domain/Entries/Packs/LaunchPack.php"
            terms = obj["terms"]
        else:
            path = f"../resources/markets/{code}.json"
            terms = ", ".join(b["local"] for b in obj["benefits"])
        result.append(f'| [{name}](#{code.lower()}) | {meta["currency"]} | {obj["period"]} | {terms.replace("|","/")} |')
        blocks.extend(["", f"### {code}", "", f"**[{name}]({path})**", ""])
        if "pay_hint" in obj:
            blocks.extend([obj["pay_hint"][0],""])
        for src in obj["sources"]:
            blocks.append("- " + reference(src))
            count += 1
    result.extend(["","## Sources by country", *blocks])
    content = ("\n".join(result) + "\n").encode()
    target = ROOT / "docs" / "markets.md"
    if check:
        assert target.read_bytes() == content, "Rebuild docs/markets.md with scripts/data/markets.py"
    else:
        target.write_bytes(content)
    print(len(markets), "markets,", count, "references,", len({m["currency"] for m in markets.values()}), "currencies")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    run(parser.parse_args().check)
