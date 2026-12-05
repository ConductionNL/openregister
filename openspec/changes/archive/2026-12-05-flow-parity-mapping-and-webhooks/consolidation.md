# Mapping engine consolidation: the measured diff and the decisions

Tasks 1.1 and 1.3. The second copy of the engine now lives in **Integriq**
(`ConductionNL/integriq`, app id `integriq`, the former OpenConnector; the
`ConductionNL/openconnector` repository answers with the same history).
Compared on 5 Dec 2026: OpenRegister `main` (`lib/Service/MappingService.php`)
against Integriq `development` 260f5857 (`lib/Service/MappingService.php`,
`lib/Service/MappingShape.php`).

## How it was measured

Reading two drifted copies side by side misses differences inside methods with
the same name. So both engines were run on the same cases: the 32 evaluation
cases of `MappingServiceExecuteMappingGoldenTest` and the 38 casts × 27 values of
`MappingServiceCastGoldenTest`. `scripts/record-integriq-mapping-parity.php`
runs Integriq's copy on them and writes
`tests/Unit/Service/fixtures/mapping-integriq-parity.json`;
`MappingServiceIntegriqParityTest` runs OpenRegister's engine live on the same
cases and fails on any difference that no decision below explains (task 1.4).
With no decisions recorded it fails on 69 differences; with them it passes.
Once Integriq evaluated through OpenRegister (integriq#4365) there was nothing
left to compare, so that test and its recording were replaced by
`MappingServiceRetainedBehaviourTest` over the same cases (task 7.2).

## What is the same

29 of the 32 evaluation cases answer identically: dot rules, nested output keys,
Twig rules and entity decoding, array and numeric rule values, pass-through,
unsets, cast lists (string and array form), `unsetIfValue`, the root rule `#`
for an array, a scalar, a null and a template, and the four list shapes
including a `listInput` wrapper with extra values. The context casts
(`keyCantBeValue`, `unsetIfValue`, `setNullIfValue`, `countValue`) and every
cast of a value the cast was meant for answer identically.

## The differences, and which behaviour is correct

| | Difference | OpenRegister | Integriq | Decision |
|---|---|---|---|---|
| D-1 | Error text of a failing Twig rule | `Error for mapping: <name>, key: …, value: … and message: …`; a mapping without a name is named `Unknown` | `… and with message thrown: …`; no name gives an empty name | **OpenRegister.** Same information, and a nameless mapping still names something. No Integriq code parses the text; only its own golden fixture `tests/fixtures/mapping/execute-mapping.json` records it, and is re-recorded when 1.5 moves the callers. |
| D-2 | Root rule `#` whose value is plain text that is not an input path | Output `[]`: a value without Twig tags on `#` is a path, and a missing path gives null | Output `["missing"]`: the text itself | **OpenRegister.** On `#` a plain value means "take this part of the input". Returning the literal path text as the whole document silently turns a typo into data. |
| D-3 | `?bool` / `?boolean` of `''` | `null` | `false` | **OpenRegister.** An empty form value means "not answered". The nullable cast exists to keep that apart from "no". |
| D-4 | A cast of a value it does not expect (null, an array) for the string functions (`url`, `html`, `base64`, `date`, `utf8`, …), `bool`, `jsonToArray`, `coordinateStringToArray`, `moneyStringToInt` | Casts the value to text first; answers (`''`, `"Array"`, `false`), at worst with a PHP warning | Throws `TypeError` (strict types), or raises a "Passing null" deprecation, and the whole mapping fails | **OpenRegister.** One odd value must not abort the mapping of the whole document. A null becomes `''`, as these casts did before PHP 8.1. |
| D-5 | `coordinateStringToArray` of `''` | `[]` | `[""]` | **OpenRegister.** No coordinates is an empty list, not one empty coordinate. |
| D-6 | `moneyStringToInt` of an array | `0` | `1` (`(int)` of an array) | **OpenRegister.** Neither is meaningful; OpenRegister's is consistent with D-4 (cast to text, then to a number). |

So no difference picks Integriq's behaviour, and OpenRegister's evaluation does
not change. Integriq callers that move to OpenRegister's engine (task 1.5) keep
every answer they got for well-formed input. They get an answer instead of an
exception for D-4 input, `null` instead of `false` for D-3, and `[]` instead of the
literal for D-2.

## What only one copy has

| Only in | What | Where it goes |
|---|---|---|
| Integriq | `renderTemplateString` (3 call sites in `SynchronizationService`) | **Ported** (task 1.2) to `MappingService::renderTemplateString()` and `MappingServiceInterface`. It renders in the same sandboxed environment and template cache as the mapping rules. |
| Integriq | Its own Twig extension and runtime (`OCA\Integriq\Twig\MappingExtension`, `MappingRuntimeLoader`: calls, files, synchronisation contracts, lookups) | Integriq contributes these through OpenRegister's `RegisterMappingFunctionsEvent`, as the allowlisted contributed functions the engine already accepts (task 1.5). |
| Integriq | Reading mappings as objects of register `integriq`, schema `mapping` (`getMapping`, `getRuleMapping` with its organisation boundary, `getMappings`, `findMapping`, `normaliseMapping`) | **Stays in Integriq** as the caller's lookup: it resolves and hydrates an `OCA\OpenRegister\Db\Mapping` and passes it to OpenRegister's `executeMapping()`. OpenRegister's `getMapping()` reads its own `Mapping` table. Moving Integriq's stored mappings is a data migration, not part of this change. |
| Integriq | `translateVngFilterOperators`, `translatePartyIdentifierFilter`, `expandRelations`, `renderOutput` | Endpoint concerns, not mapping evaluation: they move with their callers (`EndpointService`, the output formatter) into Integriq classes when 1.6 deletes Integriq's `MappingService`. |
| Integriq | `executeMapping(..., list: true)` | OpenRegister's `executeListMapping()`; the same list shapes answer identically (measured). |
| OpenRegister | Template cache, mapping cache with invalidation on write, the Twig sandbox, contributed functions | Kept: the consolidated engine. |
