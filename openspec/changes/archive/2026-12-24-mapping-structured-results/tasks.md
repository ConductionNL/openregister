# Tasks

- [x] 1.1 `MappingNativeValue`: classify a rule by its tokens, evaluate a single variable or call to its native value through a sandboxed capture function
- [x] 1.2 `MappingService::renderRule()` uses it; string templates render as before
- [x] 1.3 `structured()` function, allowlisted in the sandbox with the capture function
- [x] 2.1 `RegisterMappingFunctionsEvent`: owner per function, reserved built-in names, first registration kept, clashes recorded
- [x] 2.2 MappingService logs one warning per clash naming every owner
- [x] 3.1 Unit tests: native list, object, nested; scalars staying text; int, float, bool, null under `structured()`; string templates, sandbox still applied, clash detection (MappingServiceNativeValueTest, RegisterMappingFunctionsEventTest)
- [x] 3.2 integriq drops the `|json_encode` plus `jsonToArray` workaround from its tests (integriq change `mapping-structured-results`). Done in integriq main: its `mapping-structured-results` task 1.1 replaced the test in `MappingTransformRuntimeTest`; dropping it from the packages' own mappings is integriq's task 2.1, done when each package is next touched.
