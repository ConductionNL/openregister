# Tasks

- [x] Write the OpenSpec change `e9` against openregister `rapportage-bi-export` with these scenarios, the mapping shape shared with the XML story
- [x] Add the `export` mapping to templates and check its shape before any row is read (on render, not when the template is saved)
- [x] Validate required fields over every row before any output
- [x] Serve `package-json` through the render endpoint
- [x] Unit tests for every scenario
- [x] Update the template documentation with an example

## XML package (ConductionNL/openregister#17484)

- [x] Extend the OpenSpec change of the JSON package story with the XML scenarios
- [x] Add the XML writer over the mapping (root, row element, element or attribute per field, optional namespace)
- [x] Serve `package-xml` through the render endpoint
- [x] Unit tests for every scenario
- [x] Update the template documentation with an XML example
