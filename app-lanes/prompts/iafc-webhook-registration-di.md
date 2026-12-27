# Lane iafc-webhook-registration-di: source webhook registration is silently dead (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. openregister and/or integriq; PRs to main.

## Found in the live webhook test on the local :8080
`POST /apps/integriq/api/sources/{id}/webhook` answered `{"outcome":"absent"}` for jira-cloud, tempo-cloud and github-api. No vendor call was made, and nothing was registered.
- `WebhookRegistration::target()` finds the flow through `OpenRegisterWebhookFlows::find()`, which calls `container->get('OCA\OpenRegister\Service\Flow\FlowCatalogueInterface')->find($uuid)`.
- OpenRegister does NOT bind `FlowCatalogueInterface` in DI, on main or in the deployed build ("Could not resolve … FlowCatalogueInterface! Class can not be instantiated"). No class implements it directly; `FlowServiceInterface` refers to it.
- `find()` catches the Throwable and returns null, so every flow looks missing or disabled, and the registration REMOVES instead of registering.
- Source webhook registration is therefore dead fleet-wide, silently.

## COORDINATOR IS DOING ITEM 1 (openregister binding) itself, right now (Ruben: "do the binding fix now"). This lane does items 2 and 3 (integriq) ONLY. Do not touch the openregister binding.

## Fix
1. openregister: bind `FlowCatalogueInterface` to `FlowService` (or the class that implements catalogue reads), and add a DI test that resolves it.
2. integriq: `OpenRegisterWebhookFlows::find()` must NOT turn a container error into "absent". A missing binding or service is an error the registration reports (and logs), never a silent remove. Test that a resolution failure leaves the stored registration alone and reports the error.
3. Check the other `container->get(...Interface)` lookups in integriq's OpenRegister adapters for the same unbound-interface pattern, and list them in the PR.
When the PRs are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-webhook-registration-di`, say finished.
