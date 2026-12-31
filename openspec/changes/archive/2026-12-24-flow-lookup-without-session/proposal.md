# A flow is found in an organisation without a session

## Why
The live webhook test of 22 Dec 2026 (integriq `integrations-as-flow-configuration`) found that a background caller cannot look a flow up. `FlowCatalogueInterface::find()` scopes to the session's active organisation and answers "No such flow" without a session. integriq's webhook registration reads the flow a source's hook delivers to, and it runs from occ, cron and the scheduled `source-webhook-ensure` flows, none of which have a session. A scheduled ensure would therefore read the flow as absent and remove the registration at the provider.

## What changes
- New role interface `FlowOrganisationLookupInterface::findInOrganisation(uuid, organisation)`: the flow when it exists and belongs to the named organisation, else `DoesNotExistException` ("No such flow", the same answer for a flow of another organisation, so it is not an oracle).
- Implementation `FlowOrganisationLookup` over `FlowMapperInterface`, bound in `ProcessesServiceBindings`.
- For background paths only: a request keeps going through the catalogue, which applies the caller's own access.

## Impact
- `lib/Service/Flow/FlowOrganisationLookupInterface.php`, `lib/Service/Flow/FlowOrganisationLookup.php` (new), `lib/Service/ProcessesServiceBindings.php`.
- No change to `FlowCatalogueInterface::find()`.
- integriq's `OpenRegisterWebhookFlows` uses it when the source has an organisation (integriq follow-up).
