## MODIFIED Requirements

### Requirement: The legacy grant grammar lives in exactly one place

Parsing and formatting of the legacy grant string grammar — `{app}.{subject}.{action}`,
`{app}.{camelCaseName}`, snake-case `verb_subject`, the `.*` and `.*:write` wildcards, and
`?key=value&other=in:a,b` argument constraints — MUST live in a single codec. No consumer may
re-implement the split.

#### Scenario: consumers read coordinates rather than splitting ids

- **GIVEN** a consumer that needs the app, subject or action of a grant
- **WHEN** it reads that grant
- **THEN** it obtains the coordinates from the stored structure or the codec
- **AND** it does not split the tool id itself
- @e2e exclude an architecture rule with no screen of its own; asserted by phpunit:Architecture\ToolIdsAreSplitByTheCodecTest::testNoConsumerSplitsAToolIdItself (no file under lib/Service/Capability or lib/Mcp splits an id on a dot outside ToolGrantCodec; ToolRegistryFacade's `<app>.<group>` registry id is the named exception) and phpunit:Service\Capability\ToolGrantCodecTest::testTheDerivedActionIsReadFromAThreeSegmentIdOnly

#### Scenario: One parser for grant constraints

- **GIVEN** a grant string with constraints, for example `openregister.case.search?status=in:open,won`
- **WHEN** `ToolGrantResolver` and `ToolGrantCodec` read it
- **THEN** both get the same id and constraints from the one parser in `ToolGrantCodec` (`splitGrantQuery`, `parseConstraintSet`)
- **AND** no file under lib/Service/Capability or lib/Mcp outside the codec splits off the `?` constraints, the `&` pairs, the `in:` set or the `#noapproval` waiver
- @e2e exclude an architecture rule with no screen of its own; asserted by phpunit:Architecture\ToolIdsAreSplitByTheCodecTest::testNoConsumerParsesGrantConstraintsItself and phpunit:Service\Capability\ToolGrantCodecTest::testTheCodecAndTheResolverReadConstraintsThroughOneParser

#### Scenario: A waived grant reads the same through the codec

- **GIVEN** the grant `openregister.case.search?status=in:a,b#noapproval`
- **WHEN** `ToolGrantCodec::coordinatesFor` reads it
- **THEN** the closed set is `a, b`, as `ToolGrantResolver` reads it
- **AND** the stored entry carries `waived: true`, so the grant string read back still ends in `#noapproval`
- @e2e exclude grant parsing with no screen of its own; asserted by phpunit:Service\Capability\ToolGrantCodecTest::testAWaivedGrantsClosedSetReadsWithoutTheFragment and phpunit:Service\Capability\ToolGrantWaiverRoundTripTest::testAWaiverSurvivesAPersistAndReadBack
