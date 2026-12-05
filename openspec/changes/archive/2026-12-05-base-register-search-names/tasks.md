# Tasks: base-register-search-names

- [x] 1.1 `kvk_register.json#vestiging`: `configuration.objectNameField` = `eersteHandelsnaam`; register and schema version bump.
- [x] 1.2 `brp_register.json#ingeschreven-persoon`: name template over voornamen, voorvoegsel, geslachtsnaam; version bump.
- [x] 1.3 `bag_register.json`: nummeraanduiding address template, verblijfsobject and pand by identificatie; version bump.
- [x] 2.1 PHPUnit `tests/Unit/Settings/BaseRegisterSearchNamesTest.php`: every schema names its objects (declared field validates, or a common name property), and the templates render a person, an address and a branch.
