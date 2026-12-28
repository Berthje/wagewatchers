"""Build a search-only vocabulary from the paired preferred and alternative ESCO labels.
This service uses the ESCO classification of the European Commission.
These normalized terms are never used to assign an occupation to an existing entry.
"""
import argparse
import unicodedata
from pathlib import Path
import subprocess,json,time,sys
def gather(cache, download=False):
    aliases = {}
    for page in range(61):
        file = cache / ('terms-' + str(page) + '.json')
        if not file.exists():
            if not download:
                raise FileNotFoundError("Pass --download to fill the official title index")
            url = ('https://ec.europa.eu/esco/api/resource/occupation?language=en&offset=' + str(page)
                   + '&limit=50&isInScheme=http%3A%2F%2Fdata.europa.eu%2Fesco%2Fconcept-scheme%2Fmember-occupations&selectedVersion=v1.2.1')
            for retry in range(3):
                try:
                    raw = subprocess.check_output(['curl.exe' if sys.platform == 'win32' else 'curl','-fsS','--compressed','--max-time','90',url])
                    res = json.loads(raw)
                    assert res['total'] == 3039 and res['_embedded']
                    break
                except Exception:
                    if retry == 2:
                        raise
                    time.sleep(8 * (retry+1))
            records = {}
            for entry in res['_embedded'].values():
                labels = entry.get('preferredLabel') or {}
                alternate = entry.get('alternativeLabel') or {}
                values = {}
                for lang, preferred in labels.items():
                    names = [preferred, *alternate.get(lang, [])]
                    values[lang] = list(dict.fromkeys(name.strip() for name in names if name and 2 <= len(name.strip()) <= 100 and not set(name).intersection("<>{}\n\r")))
                records[entry['code']] = values
            assert len(records) == (50 if page < 60 else 39)
            file.write_text(json.dumps(records,ensure_ascii=False),encoding='utf-8')
            time.sleep(.65)
        aliases.update(json.loads(file.read_text(encoding="utf-8")))
        if page % 10 == 0:
            print('Job titles available', len(aliases),flush=True)
    assert len(aliases) == 3039
    return aliases


def fold(name):
    name = ''.join(c for c in unicodedata.normalize("NFKD", name)
                   if not unicodedata.combining(c)).lower().strip()
    return name.translate(str.maketrans({
        '’':"'",'‘':"'",'ß':'ss','ł':'l','ø':'o','đ':'d','ð':'d','æ':'ae','œ':'oe','ı':'i','|':' ',
    }))


def build():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('cache', type=Path)
    parser.add_argument('--download', action='store_true')
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    args.cache.mkdir(parents=True, exist_ok=True)
    records = gather(args.cache, args.download)
    target = Path(__file__).resolve().parents[2] / 'resources/occupations'
    jobs = json.loads((target / 'esco.json').read_text(encoding="utf-8"))
    by_language = {}
    count = 0
    for code, languages in sorted(records.items()):
        role = 'esco_' + code.replace('.', '_')
        known = set(map(fold, jobs[role][1]))
        for lang, names in sorted(languages.items()):
            # ESCO's European language packs. The four UI labels are already indexed.
            if lang == 'ar':
                continue
            assert len(lang) == 2 and lang.isalpha() and lang.isascii()
            queries = sorted({fold(name) for name in names} - known - {''})
            if queries:
                by_language.setdefault(lang, {})[role] = '|'.join(queries)
                count += len(queries)
    assert len(by_language) == 27
    for locale, roles in by_language.items():
        path = target / (locale + '.json')
        data = (json.dumps(roles, ensure_ascii=False, separators=(',', ':')) + '\n').encode()
        if args.check:
            assert path.read_bytes() == data, locale
        else:
            path.write_bytes(data)
    print(len(by_language), 'languages,', count, 'search terms')


if __name__ == '__main__':
    build()
