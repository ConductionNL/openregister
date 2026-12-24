# Lane iafc-integriq-broker-port: integriq works on OpenRegister 2.2.0-beta.7 (23 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: integriq, branch `fix/sessionless-credentials-broker-contracts` from `main`. One small PR to `main`.

## Why
OpenRegister 2.2.0-beta.7 (commit 70c11c80e44, then d5b1b779298) removed `OCA\OpenRegister\Service\Credential\SystemOperationCredentials` (`verifyWebhookSignature`, `resolveForSystemOperation`) with no alias. beta.7 is live on cloud.conduction.nl since 23 Dec 16:08Z. integriq `lib/Service/SessionlessCredentials.php` still feature-detects that class (`CREDENTIALS_CLASS`, `METHODS`), so on beta.7 it fails closed: every brokered webhook delivery is refused (Jira, Tempo, GitHub, intake via `WebhookConnection`) and every background `resolve()` answers null. Callers: `BrokeredCallService`, `GitHubApp/GitHubAppCredentialReader`, `GitHubApp/GitHubAppSyncWiring`, `Intake/WebhookConnection`, `JiraTempoSync/BrokerJiraWebhookSecret`, `JiraTempoSync/JiraWebhookReceiver`, `JiraTempoSync/TempoWebhookReceiver`.

## What to build
Ruben decided (23 Dec): port integriq to OpenRegister's public Kernel contracts, then release integriq 0.5.0-beta.7.
- **Verify:** call `OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerHmacInterface::verifyHmac(HmacCheck)` (value objects `HmacCheck`, `HmacSignature`, `HmacScheme` in the same namespace; read them at openregister tag `v2.2.0-beta.7`). It takes credential, app (`integriq`), acting user and signature, and answers a bool; the secret never leaves OpenRegister. Find out from the broker (`CredentialBrokerService::hmacResult`) which acting user a sessionless webhook must name, and keep it configuration, not a hard-coded user.
- **Background resolve:** replace `resolveForSystemOperation` with the matching beta.7 contract (`CredentialBrokerInjectionInterface::resolveInjectable` / `resolveInjectableFor`, or `CredentialBrokerRequestInterface` / `requestForBackgroundUser` for calls made through the broker). Prefer having the broker make the call over taking a secret out.
- Keep feature detection by the CONTRACT (`interface_exists`), so integriq still degrades safely (webhook 401, resolve null, one warning logged) on an OpenRegister without it. Drop the dead `SystemOperationCredentials` path entirely: OR beta.6 is not a supported target any more.
- No provider-named code (COMMON). Unit tests with synthetic fixtures for: verify true/false, contract absent, session present, background resolve.
- Update `OpenRegisterStubDriftTest` stubs if the drift test covers these contracts.

## Do NOT
- Do not move OpenRegister's webhook receiver into integriq here: that is lane `iafc-webhooks-to-integriq-spec`. This lane only makes today's integriq work on beta.7.
- Do not merge or release. The coordinator (local session apps-extra-11) merges your PR and cuts integriq 0.5.0-beta.7.

## Finished
PR open, `composer check:strict` run once with `INTEGRIQ_OPENREGISTER_SRC` pointed at an openregister checkout at `v2.2.0-beta.7`, inherited reds named in the PR body. Append the PR link to `iafc/RESULTS.md`, create `accounts/done/iafc-integriq-broker-port`, say finished.
