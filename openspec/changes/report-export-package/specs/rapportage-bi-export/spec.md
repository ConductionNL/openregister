## ADDED Requirements

### Requirement: A template may map its rows to an export package
A template MAY declare an `export` mapping whose `elements` name, per element path, the row field it is filled `from` and whether it is `required`; a path with dots MUST nest. Rendering the template as `package-json` MUST read the objects of the template's data source, narrowed to the period, with the caller's rights, and MUST answer one mapped element per object in their order. An element without a value MUST be left out of that object's element. Every required element MUST be checked on every row before any output; a row without one MUST refuse the render, naming every such row and its missing elements, and no incomplete package MUST be produced. A mapping without elements, an element without `from`, a path with an empty step, or a path that is a value and also the parent of another path MUST be refused.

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

### Requirement: A template may render its export package as XML
Rendering a template with format `package-xml` MUST read its rows as `package-json` does and write the same `export` mapping as one well-formed XML document. The mapping's `xml` block MUST name the `root` element and the `row` element, and MAY name a default `namespace`. The document MUST hold one row element per row, in their order; each mapped element MUST be a child element of the row, nested by the steps of its path, or, when it is marked `attribute`, an attribute of the element its path's parent names (the row element for a path without dots). An element without a value MUST be left out, a list of scalars MUST repeat its element, and every value MUST be escaped, leaving out characters XML cannot carry. A row without a required element MUST refuse the render in the same way as the JSON package. A mapping without a root or row element, or with a name that is not an XML name, MUST be refused before anything is read.

#### Scenario: Map rows to an XML package
- GIVEN a template with an `export` mapping that names a root element, a row element and, per field, an element or an attribute
- WHEN the template renders with format `package-xml`
- THEN the output is well-formed XML that follows the mapping, one row element per row, with every value escaped
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportExportPackageXmlTest::testRowsMapToOneRowElementEachWithElementsAndAttributes

#### Scenario: Missing required field in an XML package
- GIVEN a row without a field the mapping marks required
- WHEN the XML package renders
- THEN the render is refused in the same way as the JSON package, naming the rows and fields
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportExportPackageXmlTest::testARowWithoutARequiredFieldRefusesThePackageAndNamesIt
