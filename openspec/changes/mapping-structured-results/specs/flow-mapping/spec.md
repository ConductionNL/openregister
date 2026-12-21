## ADDED Requirements

### Requirement: A single-expression rule keeps its native type

The mapping engine SHALL give a rule whose whole value, trimmed, is one `{{ }}` holding a single variable path (`name`, `a.b`, `a['b']`) or a single function call the value of that expression, with its native type: a list, an object (as an associative array), an int, a float, a bool or null. Every other rule SHALL render to a string as before. The function `structured(expr)` SHALL return its argument, so any expression wrapped in it keeps its native type. The expression SHALL be checked by the same sandbox policy as a rendered rule.

#### Scenario: A function returning a list lands as a list
- **WHEN** a rule is `{{ textChunks(body, 9) }}` and the function returns `["one", "two"]`
- **THEN** the output key holds the list `["one", "two"]`, with no `json_encode` filter and no `jsonToArray` cast.

#### Scenario: Scalars and null keep their type
- **WHEN** rules are `{{ count }}`, `{{ active }}` and `{{ missing }}` over input `count: 3`, `active: true` and no `missing`
- **THEN** the output holds `3`, `true` and `null`.

#### Scenario: A template with text stays a string
- **WHEN** a rule is `n={{ count }}`, `{{ count|abs }}` or `{{ count + 1 }}`
- **THEN** the output holds the strings `"n=3"`, `"3"` and `"4"`.

#### Scenario: Structured output is asked for explicitly
- **WHEN** a rule is `{{ structured(tags|merge(["c"])) }}` over `tags: ["a", "b"]`
- **THEN** the output holds the list `["a", "b", "c"]`.

#### Scenario: The sandbox still applies
- **WHEN** a single-expression rule uses a filter the sandbox does not allow
- **THEN** the mapping fails naming the rule's key, as a rendered rule does.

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
