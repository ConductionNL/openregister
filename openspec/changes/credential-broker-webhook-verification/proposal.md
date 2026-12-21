# Credential broker webhook verification

Companion change of integriq's `integrations-as-flow-configuration` (work package 2, design D6).

## Why

openregister#16509 added a sessionless credential facade for integriq's webhook receivers and background jobs: `SystemOperationCredentials::verifyWebhookSignature`, `resolveForSystemOperation`, `SystemCredentialAccess`, `WebhookDelivery` and `WebhookSignatures`. Review of that facade found two problems.

1. **Provider code in OpenRegister.** `verifyWebhookSignature` hard-codes three schemes (`github`, `jira`, `tempo`), a Tempo-only rule that tries every value of a JSON object of secrets, and a GitHub-App-only `webhookSecret` member. Signature schemes are configuration, not code.
2. **A weaker identity guard for no new capability.** `resolveForSystemOperation` filled the acting identity from the credential's own owner or organisation, so the access guard always passed and only the self-asserted `appId` was left. Background resolves were already possible through `resolveInjectable(actingUserId|actingOrganisationId)` and `requestForBackgroundUser`.

The one genuinely new capability was verifying an inbound HMAC without the secret leaving OpenRegister. Webhook receivers now move into OpenRegister flows (the `openregister.trigger-webhook` node), so that check needs no cross-app API at all.

## What changes

- **Added: a verification profile on the webhook trigger** (gap G-OR11). Authentication method `profile` plus a `verification` object: `credentialRef`, `algorithm`, `header`, `prefix`, `encoding` (`hex` or `base64`), `signedContent` (`body` and `header:<name>` parts, joined by `separator`), `timestampHeader`, `toleranceSeconds` and `secretSelector` (`plain`, `jsonMember:<name>`, `anyJsonValue`). A call that fails it answers 401 and starts no run. GitHub, Jira and Tempo become profiles in configuration packages; their vectors live in tests only.
- **Added: `CredentialBrokerService::verifyHmac(HmacCheck)`**, internal (not routed, not on `CredentialBrokerInterface`). It runs the access and allowed-app guards with the flow's credential identity as the acting user and any session ignored, uses only inject-only credentials, compares in constant time, writes one audit line, and returns a boolean. The secret appears in no return value and no log line.
- **Added: a GET challenge and a configurable delivery id** on the webhook trigger (gap G-OR12). `challenge {queryParam, pattern}` answers a GET on the hook address by echoing the parameter when it whole-matches the pattern; `deliveryId {header | bodyPath}` names where the caller puts the id used to drop repeats (default `X-Delivery-Id`).
- **Added: `FlowWebhookAddressInterface::webhookUrl(flowId, nodeId?)`**, the absolute address of a flow's webhook trigger for an in-process caller without a session, so an app that registers webhooks at a provider no longer reads the trigger token itself and hard-codes OpenRegister's hook path.
- **Removed (BREAKING for callers of #16509):** `SystemOperationCredentials`, `SystemCredentialAccess`, `SystemCredentialChecks`, `SystemCredentialRecords`, `SystemCredentialUse`, `SystemCallerCheck`, `WebhookDelivery` (the credential one, with its `SCHEME_*` constants) and `WebhookSignatures`, with their test and the open change `system-operation-credential-access`. They leave in 2.2.0-beta.6 with no deprecation period (decision Q3 in the integriq plan).

## Impact

- integriq `main` calls the removed facade through `SessionlessCredentials`. It already checks `class_exists` and fails closed; its companion PR makes every caller degrade without a fatal error: a webhook answers 401 and a background resolve answers null and is logged.
- No other fleet app calls the removed methods (searched with `gh search code --owner ConductionNL`).
- `methods` from the plan's G-OR12 row is not added: a GET has exactly one meaning on a hook address (the challenge), so declaring `challenge` is what enables it.
