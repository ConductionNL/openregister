## MODIFIED Requirements

### Requirement: A seeded read-only triage agent, as data
The system MUST seed exactly one Agent object named "Hydra Triage" through an
idempotent repair step following the established `lib/Repair/Seed*.php` pattern. The
step lives in Hermiq, which owns agents since the chat-engine decommission:
`lib/Repair/SeedHydraTriageAgent.php` in the hermiq repository, not in OpenRegister.
The step writes through OpenRegister's `ObjectService` in system context, matched by its seeded
name so a re-run neither duplicates it nor overwrites an operator's edits. The agent
is CONFIGURATION, not code: its `tools`, `prompt`, `requiresApproval` and
`delegationAllowlist` fields are its entire behaviour, and retuning it MUST NOT
require a release.

Its `tools` grant list MUST consist of read grants over the pipeline data surface the
chain head provides — `{app}.{schema}.*` wildcards where the register exposes derived
schema tools, otherwise the read-only tool ids that surface that data — plus AT MOST
ONE command grant, which MUST be the argument-scoped, approval-gated flow-invocation
grant specified in the `agent-tool-governance` delta. It MUST NOT carry any `:write`
wildcard, MUST NOT be granted write access to any hydra schema, and MUST NOT be
granted a bespoke Hermiq forge tool, because no such tool exists (see the
`nc-native-tools` delta). Hydra owns its own state; the console commands it only
through the label channel.

#### Scenario: Seeding twice creates one agent
- **GIVEN** the repair step has already run and created the Hydra Triage agent
- **WHEN** the repair step runs again on upgrade
- **THEN** exactly one agent named "Hydra Triage" MUST exist
- **AND** its stored configuration MUST NOT be overwritten
- @e2e exclude a repair step with no screen of its own, owned by hermiq; asserted by phpunit:OCA\Hermiq\Tests\Unit\Repair\SeedHydraTriageAgentRunTest::testAnExistingAgentIsNotSeededAgain in ConductionNL/hermiq (a second run saves nothing, so nothing is duplicated or overwritten)

#### Scenario: Read grants resolve to read tools only
- **GIVEN** the seeded agent's read grants and a catalog containing every verb for the named schemas
- **WHEN** its grants are resolved against the live catalog
- **THEN** only read tools MUST be present in the resolved whitelist
- **AND** no create, update or delete tool for any hydra schema MUST be present
- @e2e exclude covered by tests/Unit/Service/Capability/ToolGrantResolverArgumentScopeTest.php::testRegressionSchemaWildcardGrantsReadVerbsOnly (phpunit)

#### Scenario: The agent cannot write hydra objects
- **GIVEN** the seeded agent's full resolved tool list
- **WHEN** it is inspected for hydra-schema write capability
- **THEN** no tool that mutates a hydra object MUST be present

- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Capability\ToolGrantResolverArgumentScopeTest::testRegressionSchemaWildcardGrantsReadVerbsOnly

#### Scenario: Grants that resolve to nothing are reported
- **GIVEN** the seeded agent names grants, does not use the explicit no-tools sentinel, and resolves to zero tools because the register it names is absent or a slug is misspelled
- **WHEN** its grants are resolved against the live catalog
- **THEN** the resolution MUST be reported as a misconfiguration
- **AND** the agent MUST NOT be silently run as a chat-only agent

- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Capability\ToolGrantResolverArgumentScopeTest::testRegressionMisspelledSchemaGrantIsReported

#### Scenario: A deliberately tool-less agent is not reported
- **GIVEN** an agent whose grants are the explicit no-tools sentinel
- **WHEN** its grants resolve to zero tools
- **THEN** this MUST NOT be reported as a misconfiguration
- @e2e exclude grant resolution with no screen of its own; asserted by phpunit:Service\Capability\ToolGrantResolverArgumentScopeTest::testRegressionNoToolsSentinelIsStillDeliberate
