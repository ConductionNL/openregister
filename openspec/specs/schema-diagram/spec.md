# schema-diagram Specification

## Purpose

TBD - created by archiving change modelling-schema-diagram. Update Purpose after archive.

## Requirements

### Requirement: A register's model is available as nodes and edges

The system SHALL answer `GET /api/registers/{id}/model` with the register's schemas
as nodes and the links declared by `$ref`, `items.$ref` and `inversedBy` as edges,
including external nodes for schemas in other registers and dangling edges for refs
that do not resolve. It MUST apply the same read checks as `registers#schemas` and
MUST NOT read objects.

#### Scenario: A functional administrator reads the model of a register

- **GIVEN** a register with schemas `zaak`, `document` and `contact`, where `zaak.documenten` is an array ref to `document` with `inversedBy: zaak`
- **WHEN** a functional administrator requests `GET /api/registers/{id}/model`
- **THEN** the response has three nodes
- **AND** one edge from `zaak` to `document` marked many, with inverse property `zaak`
- @e2e exclude covered by tests/Unit/Service/Schemas/RegisterModelServiceTest.php::testAThreeSchemaRegister (phpunit; three nodes, one edge zaak -> document marked many with inverse zaak, the inverse half not drawn twice)

#### Scenario: A broken link shows instead of disappearing

- **GIVEN** a property whose `$ref` names a schema that was deleted
- **WHEN** the model is requested
- **THEN** the edge is returned and marked dangling
- @e2e exclude covered by tests/Unit/Service/Schemas/RegisterModelServiceTest.php::testABrokenRefIsADanglingEdge (phpunit; a $ref to a deleted schema stays an edge marked dangling, naming its target)

#### Scenario: A schema the caller may not read stays nameless

- **GIVEN** a ref to a schema in a register the caller may not read
- **WHEN** the caller requests the model
- **THEN** the external node carries no title and no properties
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Schemas\RegisterModelServiceTest::testExternalNodesAndAnUnreadableOne

### Requirement: Relations declared in the schema are edges of the model

The model SHALL also draw an edge for every entry of a schema's
`x-openregister-relations` block, from the schema to the entry's `target`,
labelled with its `name`, marked one or many from its `cardinality`, with
`inverseOf` as the inverse label and marked as declared. A declared relation
that duplicates a `$ref` link of the same name and target SHALL be drawn once,
and one whose target does not resolve SHALL be drawn as a dangling edge.

#### Scenario: a relation a maker drew in buildiq appears in the diagram

- **GIVEN** a register whose schema `order` has no `$ref` property but carries `x-openregister-relations: [{ "name": "klant", "target": "customer", "cardinality": "one", "inverseOf": "orders" }]`
- **WHEN** a functional administrator reads `GET /api/registers/{id}/model`
- **THEN** the edges include one from `order` to `customer` labelled `klant`, cardinality one, inverse `orders`, marked declared
- @e2e exclude covered by tests/Unit/Service/Schemas/RegisterModelServiceTest.php::testDeclaredRelations (phpunit; a declared x-openregister-relations entry becomes an edge order -> customer with cardinality one, inverse orders, source declared)

### Requirement: The register page draws the model

The register detail page SHALL offer a Diagram view that draws the model, opens a
schema when its node is clicked, keeps a user's moved nodes where they put them, and
SHALL render the same nodes and edges as a keyboard-reachable table.

#### Scenario: An administrator opens a schema from the diagram

- **GIVEN** an administrator on the register detail page of `zaken`
- **WHEN** they open the Diagram view and click the `document` box
- **THEN** the schema page of `document` opens

#### Scenario: The diagram downloads as SVG

- **GIVEN** the Diagram view of a register
- **WHEN** the administrator chooses download
- **THEN** the browser saves an SVG file of the drawn model
