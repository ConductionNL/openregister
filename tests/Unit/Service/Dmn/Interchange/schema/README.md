# DMN 1.3 schema set (test fixture)

The OMG DMN 1.3 XSD set (`DMN13.xsd`, `DMNDI13.xsd`, `DI.xsd`, `DC.xsd`), unedited,
so `DmnExportSchemaTest` can prove an export validates without reaching the network.

Provenance: taken on 7 Dec 2026 from `org/camunda/bpm/model/dmn/schema/` in
`org.camunda.bpm.model:camunda-dmn-model:7.22.0` (Maven Central), which ships the OMG
files as published at https://www.omg.org/spec/DMN/20191111/ (omg.org itself is not
reachable from the cloud sandbox). `DC.xsd` and `DI.xsd` ship with CRLF line endings; the
repository's `.gitattributes` stores them with LF, and the sums are of the stored files. The SHA-256 sums are pinned in the test: a silent
edit to make an export pass turns it red by name.
