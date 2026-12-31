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
- @e2e exclude covered in part by tests/Unit/Architecture/OneMappingServiceTest.php::testExactlyOneMappingServiceClassIsDeclared (phpunit): exactly one class named MappingService is declared under lib/, in lib/Service/MappingService.php; that OpenConnector declares none is not provable from this repository and stays with openconnector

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
<!-- @e2e exclude covered by PHPUnit MapNodeTest::testItReshapesEveryItem (the item leaves with the mapped shape and without the input keys) and ::testItMapsPerItemNotPerList (phpunit). -->
- **WHEN** a flow runs an `openregister.map` step whose mapping renames `a` to `b`
- **THEN** the items leaving the step carry `b`, the items entering it carried `a`, and the step is recorded as completed.

#### Scenario: An unresolvable mapping fails the step
- **WHEN** an `openregister.map` step names a mapping that does not exist
- **THEN** the step is recorded as failed with the mapping's identifier in the message, and the items are NOT passed through unchanged.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\MapNodeTest::testAnUnresolvableMappingFailsRatherThanPassingThrough

#### Scenario: Mapping is available to every app's flows
- **WHEN** a flow owned by `openconnector` or `hermiq` uses `openregister.map`
- **THEN** the node resolves, because it is contributed to the shared catalogue rather than to one app's flows.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowNodeCatalogueParityNodesTest::testTheMapNodeResolvesFromTheSharedCatalogueForEveryApp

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
- @e2e exclude mapping engine behaviour with no screen of its own; asserted by phpunit:MappingServiceSandboxGoldenTest::testTwoAppsRegisteringOneNameKeepTheFirstAndAWarningNamesBoth (a mapping renders `first`'s function, the event's clashes are `twice: [first, second]`, and one warning names both owners) and phpunit:RegisterMappingFunctionsEventTest::testASecondRegistrationOfANameIsRefusedAndRecorded

#### Scenario: An app cannot replace a built-in function
- **WHEN** an app registers a function named `max`
- **THEN** the registration is refused, Twig's `max` keeps working, and a warning names `openregister` and the app.
- @e2e exclude mapping engine behaviour with no screen of its own; asserted by phpunit:MappingServiceSandboxGoldenTest::testAnAppCannotReplaceTheBuiltInMax (an app's `max` is recorded as a clash `max: [openregister, someapp]`, `{{ max(1, 5) }}` still renders 5, and one warning names both owners)

#### Scenario: Existing registrations keep working
- **WHEN** an app calls `registerFunction()` without an owner, with a callable in `OCA\Integriq\`
- **THEN** the function is registered under owner `integriq` and mappings call it by its existing name.
- @e2e exclude a registration contract with no screen of its own; asserted by phpunit:Service\MappingFunctionOwnerScenariosTest::testAnUnownedRegistrationIsOwnedByItsNamespaceAndStillCallable (a function registered without an owner from `OCA\Integriq\` is owned by `integriq` and a mapping still calls it by its name, with no clash warning)

### Requirement: A rule value is looked up as an input path only when it can be one

The mapping engine SHALL look a rule value up in the input only when it is a non-empty string or an integer. A list or object literal SHALL be used as the value, at any depth.

#### Scenario: A nested list literal is a value

- **WHEN** a mapping rule's value is `[{name: bug}, {name: p1}]`
- **THEN** the output holds that list, and no error is raised
- @e2e exclude mapping engine behaviour without a screen of its own; covered by PHPUnit (MappingServiceEngineTrapsTest)

### Requirement: Rendered text keeps its HTML entities unless the rule asks to decode them

The mapping engine SHALL return rendered rule text and `renderTemplateString()` output as rendered, without decoding HTML entities. The `htmlDecode` cast SHALL remain the way to decode a rule's value. The `jsonToArray` cast SHALL decode the text as it is, and only when that is not valid JSON decode it again with HTML entities decoded.

#### Scenario: An ampersand stays an entity

- **GIVEN** an input title `R&amp;D`
- **WHEN** the rule `{{ title }}` renders
- **THEN** the value is `R&amp;D`
- **AND** with the cast `htmlDecode` it is `R&D`
- @e2e exclude mapping engine behaviour without a screen of its own; covered by PHPUnit (MappingServiceEngineTrapsTest)

#### Scenario: JSON with an entity inside keeps it

- **WHEN** `{"text":"Tom &amp; Jerry"}` is cast with `jsonToArray`
- **THEN** the value is `{text: "Tom &amp; Jerry"}`
- **AND** the entity-encoded text `{&quot;a&quot;:1}` still decodes to `{a: 1}`
- @e2e exclude mapping engine behaviour without a screen of its own; covered by PHPUnit (MappingServiceEngineTrapsTest)

### Requirement: The mapping language closes Twig's traps

In mapping templates:

- `is defined` SHALL compile for any expression; for a variable or attribute chain it SHALL answer as Twig does, for any other expression whether it evaluates to something other than null;
- `a ?? b` SHALL compile for any expression on the left; for any other than a variable or attribute chain it SHALL be `b` when `a` evaluates to null;
- `merge` SHALL append two lists, and combine any other two arrays key by key with the right side winning, keeping integer keys;
- the tests `string` and `number` SHALL exist;
- a backslash in a string literal inside `{{ }}` or `{% %}` that does not start an escape Twig knows SHALL be kept, so `matches "/^\d+$/"` matches digits;
- a `for` loop without a key variable SHALL NOT change the value of an input field `_key`.

#### Scenario: Each trap

- **WHEN** a template uses `(labels|first) is defined`, `(missing|default(null)) ?? "none"`, `{"10": "a"}|merge({"30": "c"})`, `n is number`, `code matches "/^\d+\.\d+$/"` and `{{ _key }}` inside a loop over an input with `_key: K-7`
- **THEN** they answer `yes`, `none`, `{10: a, 30: c}`, true, true for `12.5`, and `K-7`
- @e2e exclude mapping engine behaviour without a screen of its own; covered by PHPUnit (MappingServiceEngineTrapsTest)

### Requirement: A mapping rejects an item with fail(reason)

The mapping function `fail(reason)` SHALL stop mapping the item and make the mapping return `{_rejected: {reason, mapping}}`, where `mapping` names the mapping (slug, else name, else id) and `reason` is the given text, or `rejected by the mapping` when none is given. In a list mapping only the items that call it SHALL be rejected. An item that does not call it SHALL be mapped as before.

#### Scenario: An unknown status is refused with a reason

- **GIVEN** a rule `{% if status not in ["open", "closed"] %}{{ fail("unknown status " ~ status) }}{% endif %}{{ status }}`
- **WHEN** an item with status `weird` is mapped
- **THEN** the result is `{_rejected: {reason: "unknown status weird", mapping: "traps"}}`
- **AND** an item with status `open` is mapped as usual
- @e2e exclude mapping engine behaviour without a screen of its own; covered by PHPUnit (MappingServiceEngineTrapsTest)
