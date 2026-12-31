# The OpenProject provider scenarios match the provider

## Why
Three scenarios of `integration-openproject` described a provider the code does not have: one listed only when an `openproject` source exists, one returned an `oauth2` config schema, and one said no local link table is used. The code's choices are deliberate and stay: the provider is offered when the connector app (integriq, or openconnector under its old name) is installed and the source's state shows in its health, `authRequirements()` declares `type: external` and where the credentials live, and reads come from the link table first so the tab renders while the source is down.

## What changes
- The spec says what the provider does, and each corrected scenario names the tests that assert it.
- `LeafProvidersMetadataTest::testOpenProjectProviderMetadata` asserts the whole `authRequirements()` array instead of two keys, so the scenario's "returns" is checked in full.

No code changes in lib.

Story: ConductionNL/openregister#17854
