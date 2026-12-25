# Mapping engine traps, and fail() in mappings

## Why

Writing the Jira, Tempo and GitHub packages as mappings (integriq #4995) ran into traps in OpenRegister's mapping engine (finding 23 of `integrations-as-flow-configuration`, work package 14), and into the lack of a way for a mapping to refuse an item (finding 25, engine side):

- A rule whose value is a nested list literal threw a TypeError: every rule value went through `Dot::has()`, which reads an array as a list of paths.
- Every rendered value, every endpoint rendered through `renderTemplateString()` and every `jsonToArray` cast went through `html_entity_decode`, so text that says `&amp;` came out as `&`.
- In the Twig sandbox: `is defined` and `??` did not compile with anything but a variable on the left; `merge` renumbered the numeric keys of a map; there was no `string` or `number` test; `matches` lost the backslashes of its pattern (`\d` became `d`); and an input field `_key` read as the loop index inside every loop.
- A mapping could not say "this item is wrong". A refused item had to be encoded as a magic value and recognised again downstream, and never reached the contract's last error.

## What changes

- Only a string or integer rule value is looked up as an input path; list and object literals are values.
- Rendered text and `renderTemplateString()` keep entities as they are. Decoding is opt-in through the existing `htmlDecode` cast. `jsonToArray` decodes the text as it is and tries entity-decoded text only when the text is not JSON.
- The mapping language (`MappingLanguageExtension`, `MappingLexer`): `is defined` and `??` take any expression; `merge` appends two lists and combines anything with keys key by key; `is string` and `is number`; unknown escapes in string literals keep their backslash (Twig 4 behaviour); a loop without a key variable keeps its key out of `_key`.
- `fail(reason)`: the mapping returns `{_rejected: {reason, mapping}}` for that item instead of an output. The shape was proposed to WP13, which builds the contract side in integriq; WP13's branch had not chosen one.

## Impact

- Builds on WP11's branch (`feature/wp11-structured-mapping-results`, change `mapping-structured-results`), which edits the same evaluator.
- Behaviour change: a mapping that relied on entity decoding of rendered text now gets the text as it is; add the `htmlDecode` cast to that rule. The retained-behaviour and execute goldens are updated for `x &amp; y`.
- A loop that names its key `_key` explicitly (`{% for _key, v in list %}`) is treated as a loop without a key: inside it, `_key` is the input's field. Name the key anything else to read the loop key.
