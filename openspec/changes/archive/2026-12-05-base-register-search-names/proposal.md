## Why

The top bar's unified search finds objects of the BRP, KVK and BAG mock
registers through the `openregister_objects` provider, and titles each hit by
the object's name, falling back to its uuid. Only `maatschappelijke-activiteit`
has a property the name is read from without configuration (`naam`). A
search for a branch, a person or an address therefore answered with a list of
uuids: the hit was found, but nobody could tell which one to open. A demo that
searches companies, people and addresses from one search field (the KVK demo's
"Zoeken in KVK") shows this on its first query.

## What Changes

- `kvk_register.json#vestiging` names its objects by `eersteHandelsnaam`.
- `brp_register.json#ingeschreven-persoon` names its objects
  `{{ voornamen }} {{ voorvoegsel }} {{ geslachtsnaam }}`.
- `bag_register.json#nummeraanduiding` names its objects
  `{{ openbareRuimteNaam }} {{ huisnummer }}{{ huisletter }}, {{ postcode }} {{ woonplaatsNaam }}`;
  `verblijfsobject` and `pand` by their BAG `identificatie`.
- The three registers and the five schemas bump their version, so an
  installed copy re-imports the configuration.

Configuration only: no PHP changes. The name feeds every place an object's
name is shown (unified search, relation pickers, lists), not only search.

## Impact

- Affected specs: `mock-registers` (one added requirement).
- Affected files: `lib/Settings/kvk_register.json`, `lib/Settings/brp_register.json`,
  `lib/Settings/bag_register.json`, new `tests/Unit/Settings/BaseRegisterSearchNamesTest.php`.
