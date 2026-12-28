# Location and occupation search

The [work-country list](markets.md) includes the EU, the United Kingdom, Kosovo, the European microstates and transcontinental countries supported by the site. `GB` includes all four UK nations. The catalogue uses `XK` for Kosovo. A market is a work location. Nationality and residence have no bearing on the search.

## European reference data

For the 49 other markets, the [geography builder](../scripts/data/europe.py) adapts [GeoNames](https://www.geonames.org/about.html) under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The [data dictionary](https://download.geonames.org/export/dump/readme.txt) describes `cities1000`, alternate names, countries and administrative files. The saved [source digests](../resources/geography/attribution.json) identify the downloaded snapshots. The selected datasets supply 72,196 additional populated places, 1,173 region groups and 2,896 second-level divisions. A populous town anchors each administrative map point. Coordinates describe a place and never locate someone’s workplace. Some very small localities and territories have no dedicated item. People can choose a broader region or just their country.

We normalise accents, add names in the four display languages and local languages, filter historical and duplicate place types, map current subdivisions to their parents and distinguish homonyms by area. National and regional points are illustrative. Reference updates can move a place between parents. Check every existing location key before replacing the packaged index. [Flag icons](https://github.com/lipis/flag-icons) come from flag-icons 7.10.0 under its [MIT licence](../resources/flags/LICENSE.txt).

This service uses the ESCO classification of the European Commission. [ESCO v1.2.1](https://esco.ec.europa.eu/en/use-esco/download) supplies 3,039 occupations and [web service](https://ec.europa.eu/esco/api/doc/esco_api_doc.html) data for 374,975 search terms in 27 languages. See the [Commission’s reuse terms](https://esco.ec.europa.eu/en/use-esco/download/privacy-statement) and the [ILO’s ISCO background](https://ilostat.ilo.org/methods/concepts-and-definitions/classification-occupation/). The adapted role families, editorial aliases, reconciled titles and grouping are specific to WageWatchers. Alternative terms support search only. A contributor chooses the comparison title. A custom job title stays private and is never offered as a suggestion to another person.

Use Python 3 and curl with an external cache. These commands fetch only missing public vocabulary and check the resulting files against the committed versions. Omit `--download` to verify a populated cache offline. Remove `--check` only when deliberately refreshing the data. Review upstream revisions and case-by-case name corrections before committing.

```sh
python scripts/data/europe.py ../ww-reference --download --check
python scripts/data/occupations.py ../ww-reference --download --check
python scripts/data/aliases.py ../ww-reference --download --check
python scripts/data/markets.py --check
```

## Belgium and the Netherlands

The local [municipality index](../resources/geography/locations.json) covers the 1 January 2026 geography. We retrieved the government files on 28 December 2026. A search can match a village, district or former municipality. The selected location always resolves to a current municipality. The importer reads public geographic files only. A location search requires no geocoding service or external request.

| Country | Province choices | Municipalities | Extra aliases |
| --- | ---: | ---: | ---: |
| Belgium | 10 provinces and Brussels-Capital | 565 | 2,242 |
| European Netherlands | 12 provinces | 342 | 2,316 |

## Official sources and reuse

Source: Statbel (Directorate-General Statistics – Statistics Belgium). Source: Statistics Netherlands (CBS), with land boundaries derived from Kadaster through PDOK. The data are adapted under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). This project joins the sources by code, shortens and disambiguates names, adds search aliases and derives map points. Project translations are free translations of the originals. The statistical offices have no role in the resulting service. See the [Statbel reuse conditions](https://statbel.fgov.be/en/cc-40), [CBS copyright terms](https://www.cbs.nl/nl-nl/over-ons/website/copyright) and [PDOK service licence](https://api.pdok.nl/cbs/wijken-en-buurten-2026/ogc/v1/api?f=html). Retain these credits, dates, source links, licence and description of changes when redistributing the data.

- Belgium uses [Statbel REFNIS](https://statbel.fgov.be/en/open-data/code-refnis-0) for active municipality, arrondissement, province and region codes and historical names. The 1 January 2025 edition was last modified on 28 November 2024. The [2026 statistical sectors](https://statbel.fgov.be/nl/open-data/statistische-sectoren-2026) retain the 2025 municipal boundaries supplied by FPS Finance, General Administration of Patrimonial Documentation. The 2026 Lambert 2008 archive was last modified on 26 June 2026. Its 20,781 sectors cover exactly the same 565 active municipality codes.
- [Statbel's geographic classifications](https://statbel.fgov.be/nl/over-statbel/methodologie/classificaties/geografie) include the [2019–2024 NIS6 table](https://statbel.fgov.be/sites/default/files/Over_Statbel_FR/Nomenclaturen/NIS6nwithnamefrom01012019.xlsx), last modified on 4 December 2023. It supplies names for divisions consolidated by later mergers. The [2019 changes](https://statbel.fgov.be/sites/default/files/files/opendata/Nuts/20201005-Nota%20Refnis%20en%20Nuts-NL.pdf) and [2024–2025 changes](https://statbel.fgov.be/sites/default/files/files/opendata/Nuts/Note%20REFNIS-NUTS%202025-NL.pdf) determine which municipality inherited each former name.
- The [CBS 2026 municipal inventory](https://www.cbs.nl/nl-nl/onze-diensten/methoden/classificaties/overig/gemeentelijke-indelingen-per-jaar/indeling-per-jaar/gemeentelijke-indeling-op-1-januari-2026) supplies all Dutch municipality and province codes. [Woonplaatsen in Nederland 2026](https://www.cbs.nl/nl-nl/cijfers/detail/86312NED) supplies 2,502 BAG place names and their parent municipalities, using the February BAG extract for 1 January. This provisional table was published on 3 April 2026. Every place code is checked against the municipal inventory.
- [CBS Wijk- en Buurtkaart 2026, version 0](https://www.pdok.nl/ogc-apis/-/article/cbs-wijken-en-buurten) supplies the Dutch municipal polygons. The [PDOK service](https://api.pdok.nl/cbs/wijken-en-buurten-2026/ogc/v1/collections/gemeenten) distinguishes land from water using the 2022 land-use file. Only the 342 domestic land features are used.

## Using the index

Both `BE` and `NL` contain `provinces` and `cities` keyed by app identifier. Each record has a string `code`, a `region` key, four `labels` in English, Dutch, French and German order, and a `centre` in WGS84 `[latitude, longitude]` order. Cities also have a `province` key and a list of search-only `aliases`. Treat codes as strings to keep leading zeroes. Both country and administrative level matter when resolving a key.

- Belgian codes use five-digit REFNIS values. Brussels-Capital has no province. Its regional code `04000` fills the province choice for its 19 municipalities. Dutch province codes start with `PV` and municipality codes with `GM`. The Dutch region key equals the province key.
- The 67 original application keys remain stable. For example, `hoofddorp` now shows Haarlemmermeer, `zaandam` shows Zaanstad and `louvain_la_neuve` shows Ottignies-Louvain-la-Neuve. The original place names remain searchable. Other keys use the country prefix and numeric part of the government code, such as `be_62093` and `nl_0373`.
- Search the labels and aliases together with accents, apostrophes, hyphens and case normalised. Preserve all matches and show province and municipality. Do not select the first matching alias automatically. Belgian Sint-Niklaas (`46021`, East Flanders) and Saint-Nicolas (`62093`, Liège) share the French name Saint-Nicolas. Both French labels include their province. The two Dutch municipalities named Bergen (`GM0893` and `GM0373`) also have province qualifiers.
- Historical names are search aids. For example, Zwijndrecht in Belgium now belongs to Beveren-Kruibeke-Zwijndrecht in East Flanders, Borsbeek to Antwerp and Koninksem to Tongeren-Borgloon. The index covers current municipality boundaries even for older salary periods. It does not reconstruct historical boundaries.

## Labels and map points

Statbel provides Dutch, French and German municipality names. English usually follows the local name with a few common English forms. In the [nine German-speaking municipalities](https://ostbelgienlive.be/PortalData/2/Resources/downloads/ostbelgienleben2040/Ostbelgien_leben_2040_-_Langfassung.pdf#page=44), English defaults to the German name. CBS provides the Dutch municipal inventory with the official local spelling. Familiar translations, short names and province qualifiers are display choices. Every official Dutch name remains in the labels or aliases.

The importer considers all 2,616 current Belgian NIS6 divisions. It skips boundary-change notes, partial neighbouring transfers and street descriptions. Historical REFNIS spellings restore accents and language variants when the district and folded name identify a single former municipality. Selected common spellings and district names supplement the government lists. This is a search aid with incomplete coverage of informal neighbourhoods and historical names. Several places can also share the same name within one province. Settlement names never create an extra publication area.

Map points are area-weighted centroids in Belgian Lambert 2008 (EPSG 3812) or European equal-area coordinates (EPSG 3035). If a centroid falls outside the source area, the importer uses an interior point of its largest polygon. Each result is transformed to WGS84, rounded to five decimals and checked again against the source polygons. A marker represents the administrative area. It gives no information about an individual's workplace address, the distribution of jobs or a town hall.

## Reproduction and checks

Run the fast check from the repository root with Python alone. It verifies the file digest, identifiers, per-province counts, label uniqueness within each language, coordinate bounds and selected alias and merger cases.

```sh
python scripts/data/locations.py --check
```

For a complete rebuild, use an isolated Python environment. The verified build used Python 3.14 and the versions below. The first comparison downloads the seven public source files to a directory outside the repository. The next comparison works offline.

```sh
python -m pip install openpyxl==3.1.5 pyshp==3.2.0 pyproj==3.8.0 shapely==2.2.0 numpy==2.6.0
python scripts/data/locations.py --check --cache ../ww-geography-2026
python scripts/data/locations.py --check --offline --cache ../ww-geography-2026
```

To regenerate the index from the verified cache, omit `--check` from the last command. Running the [builder](../scripts/data/locations.py) without arguments downloads into a temporary directory, validates the regenerated data and writes the local file. No build dependencies are needed by the running app.

The script pins SHA-256 values for downloaded static files and for the selected API rows, excluding changing timestamps and ordering. If a source changes, review the official revision, mergers, aliases, identifiers and coordinate checks before accepting a new fingerprint. When updating a release, refresh the counts, source dates, migration mapping and expected index hash together. Keep the checked-in JSON available when upstream services change.
