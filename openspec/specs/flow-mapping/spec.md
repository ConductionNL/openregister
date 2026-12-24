# flow-mapping Specification

## Purpose

One mapping engine for every app: OpenRegister evaluates every mapping (Integriq contributes its Twig functions, keeps no copy), and the `openregister.map` flow node runs a mapping by id or slug, failing the step when it cannot resolve it.

## Requirements

### Requirement: One mapping engine

The system SHALL implement mapping evaluation exactly once, in OpenRegister.
OpenConnector SHALL NOT carry its own `MappingService`; its callers SHALL resolve
OpenRegister's. The consolidated service SHALL retain every capability either copy
had before consolidation, including `renderTemplateString` (previously only in
OpenConnector's copy) and mapping-cache invalidation (previously only in
OpenRegister's).

Two implementations of a transformation engine is a data-correctness problem
rather than duplication: the same mapping evaluated by two apps could produce two
results, and the caller has no way to know which one it got.

#### Scenario: The same mapping produces the same result whichever app evaluates it
- **WHEN** a stored mapping is evaluated through OpenConnector and through OpenRegister with identical input
- **THEN** both return byte-identical output, because both executed the same implementation.

#### Scenario: No second implementation remains
- **WHEN** the codebase is searched for a mapping service
- **THEN** exactly one `MappingService` class exists, owned by OpenRegister, and OpenConnector declares no mapping service of its own.

#### Scenario: A capability that existed in only one copy survives
- **WHEN** a caller renders a bare template string, and another caller invalidates the mapping cache
- **THEN** both succeed against the single consolidated service.

### Requirement: A flow can transform data mid-walk

The engine SHALL provide a node type `openregister.map` that evaluates a stored
mapping over the item list and replaces it with the result. A flow SHALL NOT need
to route data out to an endpoint rule and back in order to reshape it.

The node SHALL identify its mapping by id or slug. When the mapping cannot be
resolved, the step SHALL fail with a message naming the unresolved mapping, and
SHALL NOT pass the items through unchanged — a transformation that silently does
nothing is indistinguishable from one that ran.

#### Scenario: A mapping node reshapes the item list
- **WHEN** a flow runs an `openregister.map` step whose mapping renames `a` to `b`
- **THEN** the items leaving the step carry `b`, the items entering it carried `a`, and the step is recorded as completed.

#### Scenario: An unresolvable mapping fails the step
- **WHEN** an `openregister.map` step names a mapping that does not exist
- **THEN** the step is recorded as failed with the mapping's identifier in the message, and the items are NOT passed through unchanged.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\MapNodeTest::testAnUnresolvableMappingFailsRatherThanPassingThrough

#### Scenario: Mapping is available to every app's flows
- **WHEN** a flow owned by `openconnector` or `hermiq` uses `openregister.map`
- **THEN** the node resolves, because it is contributed to the shared catalogue rather than to one app's flows.

### Requirement: A single-expression rule keeps its native type

When a rule's whole value, trimmed, is one `{{ }}` holding a single variable path (`name`, `a.b`, `a['b']`) or a single function call, and the expression's value is a list or an object, the mapping engine SHALL put that value in the output as a list or associative array. A scalar or null from such a rule SHALL render to the same text as before. The function `structured(expr)` SHALL return its argument, and a rule that is one `structured()` call SHALL keep its value's native type, scalars and null included. Every other rule SHALL render to a string as before. The expression SHALL be checked by the same sandbox policy as a rendered rule.

#### Scenario: A function returning a list lands as a list
- **WHEN** a rule is `{{ textChunks(body, 9) }}` and the function returns `["one", "two"]`
- **THEN** the output key holds the list `["one", "two"]`, with no `json_encode` filter and no `jsonToArray` cast.
- @e2e exclude {mapping engine behaviour with no screen of its own; covered by phpunit:MappingServiceNativeValueTest::testAStructuredValueKeepsItsType ('function list', 'function nested'), green 2026-12-22}

#### Scenario: Scalars stay text unless asked for
- **WHEN** rules are `{{ count }}`, `{{ active }}` and `{{ missing }}` over input `count: 3`, `active: true` and no `missing`
- **THEN** the output holds `"3"`, `"1"` and `""`, as before.
- @e2e exclude {mapping engine behaviour with no screen of its own; covered by phpunit:MappingServiceNativeValueTest::testAnyOtherTemplateStaysAString ('int variable', 'bool true variable', 'null variable'), green 2026-12-22}

#### Scenario: structured() keeps scalars and null
- **WHEN** rules are `{{ structured(count) }}`, `{{ structured(active) }}` and `{{ structured(missing) }}` over the same input
- **THEN** the output holds `3`, `true` and `null`.
- @e2e exclude {mapping engine behaviour with no screen of its own; covered by phpunit:MappingServiceNativeValueTest::testAStructuredValueKeepsItsType ('explicit int', 'explicit bool true', 'explicit null'), green 2026-12-22}

#### Scenario: A template with text stays a string
- **WHEN** a rule is `n={{ count }}`, `{{ count|abs }}` or `{{ count + 1 }}`
- **THEN** the output holds the strings `"n=3"`, `"3"` and `"4"`.
- @e2e exclude {mapping engine behaviour with no screen of its own; covered by phpunit:MappingServiceNativeValueTest::testAnyOtherTemplateStaysAString ('text around', 'filter', 'operator'), green 2026-12-22}

#### Scenario: Structured output is asked for explicitly
- **WHEN** a rule is `{{ structured(tags|merge(["c"])) }}` over `tags: ["a", "b"]`
- **THEN** the output holds the list `["a", "b", "c"]`.
- @e2e exclude {mapping engine behaviour with no screen of its own; covered by phpunit:MappingServiceNativeValueTest::testAStructuredValueKeepsItsType ('explicit list'), green 2026-12-22}

#### Scenario: The sandbox still applies
- **WHEN** a single-expression rule uses a filter the sandbox does not allow
- **THEN** the mapping fails naming the rule's key, as a rendered rule does.
- @e2e exclude {mapping engine behaviour with no screen of its own; covered by phpunit:MappingServiceNativeValueTest::testANativeRuleIsStillSandboxed, green 2026-12-22}

### Requirement: A mapping function has an owner

Every function an app contributes through `RegisterMappingFunctionsEvent` SHALL have an owner: the app id passed to `registerFunction()`, else the app read from the callable's `OCA\<App>\` namespace, else `unknown`. OpenRegister's and Twig's own function names SHALL be reserved under owner `openregister` before any app contributes. A second registration of a known name SHALL be refused, the first SHALL be kept, and the engine SHALL log a warning naming the function and every owner that registered it.

#### Scenario: Two apps register the same name
- **WHEN** app `first` and then app `second` register a function `twice`
- **THEN** mappings call `first`'s function, the event reports the clash `twice: [first, second]`, and a warning names both owners.

#### Scenario: An app cannot replace a built-in function
- **WHEN** an app registers a function named `max`
- **THEN** the registration is refused, Twig's `max` keeps working, and a warning names `openregister` and the app.

#### Scenario: Existing registrations keep working
- **WHEN** an app calls `registerFunction()` without an owner, with a callable in `OCA\Integriq\`
- **THEN** the function is registered under owner `integriq` and mappings call it by its existing name.
