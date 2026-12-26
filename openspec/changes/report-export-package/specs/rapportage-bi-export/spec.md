## ADDED Requirements

### Requirement: A template may map its rows to an export package
A template MAY declare an `export` mapping whose `elements` name, per element path, the row field it is filled `from` and whether it is `required`; a path with dots MUST nest. Rendering the template as `package-json` MUST read the objects of the template's data source, narrowed to the period, with the caller's rights, and MUST answer one mapped element per object in their order. An element without a value MUST be left out of that object's element. Every required element MUST be checked on every row before any output; a row without one MUST refuse the render, naming every such row and its missing elements, and no incomplete package MUST be produced. A mapping without elements, or an element without `from`, MUST be refused.

#### Scenario: Map rows to a JSON package
- GIVEN a template whose data source holds two objects and an `export` mapping from row fields to package elements, some nested
- WHEN the template renders with format `package-json`
- THEN the output follows the mapping, one element per object, in the objects' order
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportExportPackageTest::testRowsMapToOneElementEachInTheirOrder

#### Scenario: Missing required field
- GIVEN a row without a field the mapping marks required
- WHEN the package renders
- THEN the render is refused, naming which rows lack which fields, and no incomplete package is produced
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportExportPackageTest::testARowWithoutARequiredFieldRefusesThePackageAndNamesIt
