"""Adapt ESCO preferred occupation labels to WageWatchers job families.

This service uses the ESCO classification of the European Commission.
Use the official public ESCO Web Services. Only vocabulary is requested.
The local family grouping and unification with the site's own roles are ours.
"""
import argparse
from pathlib import Path
import json,subprocess,time
import sys

parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument("cache", type=Path)
parser.add_argument("--check", action="store_true")
parser.add_argument("--download", action="store_true")
args=parser.parse_args()
D=args.cache
D.mkdir(parents=True,exist_ok=True)

def get(path):
 if not args.download:
  raise FileNotFoundError("Pass --download to fill the public reference cache")
 for attempt in range(3):
  try:
   obj=json.loads(subprocess.check_output(['curl.exe' if sys.platform=='win32' else 'curl','-fsS','--max-time','35','https://ec.europa.eu/esco/api/'+path+'&selectedVersion=v1.2.1']))
   assert obj.get('_embedded')
   return obj
  except Exception:
   if attempt==2:raise
   time.sleep(2+attempt)
def load_terms(group):
 items={}
 limit=100 if group=='jobs' else 50
 total=3039 if group=='jobs' else 619
 for offset in range(0,total,limit):
  cache=D/(group+'-'+str(offset)+'.json')
  if not cache.is_file():
   path='search?language=en&type=occupation&offset='+str(offset//limit)+'&limit='+str(limit) if group=='jobs' else 'resource/concept?language=en&offset='+str(offset//limit)+'&limit='+str(limit)+'&isInScheme=http%3A%2F%2Fdata.europa.eu%2Fesco%2Fconcept-scheme%2Fisco'
   result=get(path)
   data=result['_embedded']
   records=data['results'] if group=='jobs' else list(data.values())
   assert result['total']==total
   page={o['code']:[o['preferredLabel'].get(lang) or o['title'] for lang in ['en','nl','fr','de']] for o in records}
   cache.write_text(json.dumps(page,ensure_ascii=False),encoding='utf-8')
   time.sleep(.28)
  page=json.loads(cache.read_text(encoding='utf-8'))
  items.update(page)
 print(group,len(items))
 return items
jobs=load_terms('jobs')
groups=load_terms('isco')
assert len(jobs)==3039 and len(groups)==619 and all(k[:4] in groups for k in jobs)
# Longest ISCO prefix first. Product families are discovery aids only.
families={
 "technology":"25 35 133",
 "engineering":"21 31 214 215",
 "education":"23 211 212 213 1223 1345 1416",
 "health":"22 32 53 1342 1343 1344 2634 2635 3412",
 "operations":"13 61 62 63 81 82 92 93 96 312 313",
 "logistics":"83 1324 315 432 511 933",
 "services":"14 42 51 91 94 95 3434",
 "sales":"52 122 142 243 332",
 "creative":"216 264 265 343 352 73",
 "business":"11 12 24 33 41 43 44 263",
 "finance":"241 331 431 1211 1346",
 "trades":"71 72 74 75",
 "legal":"01 02 03 26 34 54 111 335"
}
prefixes={code:family for family,codes in families.items() for code in codes.split()}
records={}
for code,labels in sorted(jobs.items()):
 unit=code[:4]
 family=next(prefixes[unit[:n]] for n in (4,3,2) if unit[:n] in prefixes)
 assert all(isinstance(s,str) and s.strip() and '<' not in s for s in labels)
 records['esco_'+code.replace('.','_')]=[family,[s[0].upper()+s[1:] if s[:2].islower() else s for s in labels]]

target=Path(__file__).resolve().parents[2]/'resources/occupations/esco.json'
target.parent.mkdir(parents=True,exist_ok=True)
data=(json.dumps(records,ensure_ascii=False,separators=(',',':'))+'\n').encode()
if args.check:
 assert target.read_bytes()==data
else:
 target.write_bytes(data)
