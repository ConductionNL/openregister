## ADDED Requirements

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
