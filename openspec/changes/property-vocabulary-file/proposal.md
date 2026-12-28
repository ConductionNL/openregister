# The property vocabulary's tables live in one JSON file

## Why

`PropertyValidatorHandler` held the vocabulary's five data tables (types, string formats, constraints, modifiers, pass-through keys) as public class constants, 505 lines of code outside any function (story #19399, file-level code kept small). The tables are data: they move to `lib/Service/Schemas/property-vocabulary.json`, read once per process by `PropertyVocabularyTables`. The vocabulary stays one edit in one place, which is what the constants' docblock asked for.

## What changes

- `PropertyVocabularyTables::types()`, `stringFormats()`, `constraints()`, `modifiers()` and `passthrough()` replace the five constants; `PropertyValidatorHandler`, `PropertyVocabulary`, `OpenRegisterMapper` and the tests read them there. The values were exported by PHP from the constants and compared after the move: identical.
- The three short constants that reference other classes' constants (`CLOSED_MODIFIER_VALUES`, `LOCALISED_KEYS`, `LANGUAGE_TAG_PATTERN`) stay where they are.
- The extended-field-types requirement names the vocabulary's types instead of the removed constant.

## Out of scope

No type, format or key is added, removed or reworded; the published vocabulary and the save-path checks are unchanged. The constants are not on the fleet surface (`tools/sig/fleet-surface-baseline.json`), so no other app reads them.
