# Tasks

- [x] 1.1 `MappingNativeValue`: classify a rule by its tokens, evaluate a single variable or call to its native value through a sandboxed capture function
- [x] 1.2 `MappingService::renderRule()` uses it; string templates render as before
- [x] 1.3 `structured()` function, allowlisted in the sandbox with the capture function
- [x] 2.1 `RegisterMappingFunctionsEvent`: owner per function, reserved built-in names, first registration kept, clashes recorded
- [x] 2.2 MappingService logs one warning per clash naming every owner
- [x] 3.1 Unit tests: native list, object, nested; scalars staying text; int, float, bool, null under `structured()`; string templates, sandbox still applied, clash detection (MappingServiceNativeValueTest, RegisterMappingFunctionsEventTest)
- [x] 3.2 integriq drops the `|json_encode` plus `jsonToArray` workaround from its tests (integriq change `mapping-structured-results`)
  Merged in integriq 2b9858db (test(mapping): structured function results without the json_encode workaround); integriq's own task 2.1 (configuration packages, when next touched) stays in its change.
