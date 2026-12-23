# Tasks: credential broker webhook verification

## 1. Verification profile on the webhook trigger (G-OR11)

- [x] 1.1 `WebhookVerificationProfile` reads `verification` off the trigger config: `credentialRef`, `algorithm`, `header`, `prefix`, `encoding`, `signedContent`, `separator`, `timestampHeader`, `toleranceSeconds`, `secretSelector`; a malformed profile is refused at save.
- [x] 1.2 `TriggerWebhookNode` offers authentication method `profile` and the `verification`, `deliveryId` and `challenge` fields.
- [x] 1.3 `FlowWebhookController` answers 401 for a call that fails the profile, through `WebhookProfileVerifier`.
- [x] 1.4 PHPUnit: the GitHub (`X-Hub-Signature-256`), Jira (`X-Hub-Signature`) and Tempo (`Tempo-Signature` over body and `Tempo-Timestamp`, any of several secrets) vectors expressed as profiles, plus a base64 profile and a stale timestamp (`WebhookProfileVerifierTest`).

## 2. `CredentialBrokerService::verifyHmac(HmacCheck)` (design D6)

- [x] 2.1 Internal, not routed and not on `CredentialBrokerInterface`; access and allowed-app guards with the flow's credential identity and the session ignored; inject-only credentials only.
- [x] 2.2 One audit line per check, never the secret.
- [x] 2.3 PHPUnit: wrong credential, wrong app and wrong identity refused; a session does not change the identity; the secret appears in no log line (`CredentialBrokerVerifyHmacTest`, `HmacSignatureTest`).

## 3. GET challenge and delivery id (G-OR12)

- [x] 3.1 `WebhookTriggerOptions`: `deliveryId {header | bodyPath}` and `challenge {queryParam, pattern}`, validated at save.
- [x] 3.2 `GET /api/flows/hooks/{token}` (and with a path) answers the challenge as plain text and starts no run; anything else is 404.
- [x] 3.3 PHPUnit: `WebhookTriggerOptionsTest` and `FlowWebhookControllerTest`.

## 3a. Webhook address for registering apps (finding from WP5, integriq #4985/#4989)

- [x] 3a.1 `FlowWebhookAddressInterface::webhookUrl(flowId, nodeId?)`, bound to `FlowWebhookAddresses`: the absolute hook URL without a session, so integriq stops reading the trigger token through the RBAC-scoped `FlowCatalogueInterface::find()` and hard-coding the path.
- [x] 3a.2 PHPUnit: `FlowWebhookAddressesTest`.

## 4. Remove the #16509 facade

- [x] 4.1 Delete `SystemOperationCredentials`, `SystemCredentialAccess`, `SystemCredentialChecks`, `SystemCredentialRecords`, `SystemCredentialUse`, `SystemCallerCheck`, `Credential\WebhookDelivery`, `WebhookSignatures` and `SystemCredentialAccessTest`.
- [x] 4.2 Remove the requirement "A system operation resolves an inject-only credential as its owner" from `openspec/specs/credential-broker/spec.md` and the open change `system-operation-credential-access`.
- [x] 4.3 Grep the repository and the fleet (`gh search code --owner ConductionNL`) for callers: only integriq's `SessionlessCredentials` calls them, handled in its companion PR.
