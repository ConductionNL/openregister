# Tasks

- [x] 1. Rule values that are not a string or integer are never looked up as paths (Dot::has trap).
- [x] 2. No entity decoding of rendered values and `renderTemplateString()`; `jsonToArray` falls back to entity-decoded text only for text that is not JSON; `htmlDecode` cast is the opt-in.
- [x] 3. `is defined` and `??` on any expression (`MappingDefinedTest`, `MappingNullCoalesce`).
- [x] 4. `merge` keeps map keys; `string` and `number` tests (`MappingLanguageExtension`).
- [x] 5. Unknown escapes keep their backslash (`MappingLexer`, `MappingTemplateEscapes`).
- [x] 6. An input `_key` survives a loop (`MappingLoopKeyVisitor`).
- [x] 7. `fail(reason)` gives `{_rejected: {reason, mapping}}` (`MappingRejected`), per item in a list mapping.
- [x] 8. A regression test per trap and for fail() (`MappingServiceEngineTrapsTest`); goldens updated for kept entities and the new function.
- [x] 9. integriq's contract nodes read `_rejected` into the contract's last error (WP13). Done in integriq main: `lib/Flow/ContractRecordFields.php` (`errorPayload()` records a `_rejected` reason as `lastError`), tested in `ContractRecordFieldsTest`.
