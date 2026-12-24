# Lane iafc-iq-main-green: integriq main is red after tonight's openregister merges (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. integriq, branch from `main`; one small PR to main.

## What broke (reported in integriq #5012's body; identical on integriq main against openregister main)
1. **215 errors:** `tests/Support/OpenRegisterMappingEngine::ENGINE_CLASSES` doesn't list `Twig\MappingRejected` and `Twig\MappingLanguageExtension`. openregister #16593 (mapping traps, merged 21 Dec 22:30) added them, together with `MappingNativeValue`/`MappingRuleShape` from #16618. The harness must load every class the engine now needs.
   - Make the list complete, preferably by deriving it from openregister's `lib/Twig` and Mapping files instead of a hand-kept list, so a new engine class can't break integriq again.
   - Add a test that fails with a clear message when the engine needs a class the harness doesn't load.
2. **6 errors in `MigrateSyncSettingsToConfigurationTest`, and one phpstan error:** `lib/Repair/MigrateSyncSettingsToConfiguration.php:225` reads `FlowHandler::FLOW_SERVICE_CLASS`, which integriq main's FlowHandler no longer declares (portable flows, #5003). Use the current way FlowHandler or OpenRegister's portable-flow API exposes the flow service, and keep the repair step's behaviour.
3. Then rerun integriq's single `check:strict` against openregister main (`INTEGRIQ_OPENREGISTER_SRC`/`_PATH`). Expected: only the known inherited reds (SOAP, and `OpenRegisterStubDriftTest` if it still drifts). Also update `OpenRegisterStubDriftTest`'s stubs for `registerFunction(owner): bool` (#16618) and `lockObject(advisory)`, so that one goes green too.

When the PR is open and green, append the result to `app-lanes/prompts/iafc/RESULTS.md`, create `accounts/done/iafc-iq-main-green`, and say finished.
