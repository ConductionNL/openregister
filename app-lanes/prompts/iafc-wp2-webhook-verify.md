# Lane iafc-wp2-webhook-verify: finish WP2 (generic webhook verification), 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it.

**Scope:** WP2 of integrations-as-flow-configuration. The build is done on two pushed branches; a laptop builder handed it over. Finish it: verify, then open both PRs.

- **openregister** `feature/credential-broker-webhook-verification`, head `cee27f5e46c`, main merged in. Openspec change `credential-broker-webhook-verification`; all its tasks are ticked.
- **integriq** `fix/degrade-when-system-operation-credentials-are-gone`, head `c9203a999ff`.

## Already done
- **G-OR11, verification profile:** `openregister.trigger-webhook` takes `authentication: profile` plus a `verification` object:
  - credentialRef;
  - algorithm sha1/256/384/512;
  - header, prefix, encoding hex/base64;
  - signedContent from `body` and `header:X` parts, with a separator;
  - timestampHeader and toleranceSeconds;
  - secretSelector: `plain`, `jsonMember:x` or `anyJsonValue`.

  A call that fails the profile gets 401 and starts no run. A malformed profile is refused at save. GitHub, Jira and Tempo exist only as profiles in tests.
- **`CredentialBrokerService::verifyHmac(HmacCheck)`:** internal, constant-time, one audit line, never returns or logs the secret.
- **G-OR12, challenge and delivery id:**
  - `challenge {queryParam, pattern}` answers GET on the hook. Any other GET is 404, and no GET starts a run.
  - `deliveryId {header|bodyPath}`, with `X-Delivery-Id` as the default.
- **`FlowWebhookAddressInterface::webhookUrl(flowId, nodeId?)`:** returns the absolute hook URL.
- **Breaking:** the SystemOperationCredentials facade and its helpers are removed (Ruben's decision Q3).
- **integriq degrades safely without that API:** webhooks answer 401, and background calls fall back to the owner-pinned resolve. Tests cover each path.

## Verified
- integriq: one full check:strict at c9203a99. Exit 1 on inherited reds only. Static stages clean.
- openregister, before the last two commits:
  - lint, migration-version, modularity, phpcs and phpstan all exit 0.
  - phpmd's one new finding was fixed by splitting out `WebhookChallenge`.
  - **psalm crashed (exit 15) and gave no verdict.**
  - Area tests: Credential (1,052) and Kernel (666) green. `tests/Unit/Architecture` never finished.

## What remains
1. Merge origin/main into the openregister branch.
2. Rerun phpmd, psalm (`--threads=1` if memory is tight) and phpcs on the head.
3. Run `phpunit --no-coverage` on `tests/Unit/Service/Flow`, `tests/Unit/Controller`, `tests/Unit/Service/Credential` and `tests/Unit/Architecture`, each to the end. Fix anything that is yours.
4. Open the openregister PR against main. The body holds:
   - the deliveries above;
   - the decisions:
     - no `methods` key; declaring `challenge` is what enables GET;
     - a profile failure answers 401, while the legacy `signature` method keeps its 404;
   - the reason the GitHub App token kind waits: minting a GitHub App token is design D5 step 7 (the signed-JWT exchange, WP5), and renaming the constant alone would only hide provider code;
   - the results and the inherited reds, including FlowWebhookController's complexity going 65→71 and coupling 15→20 on a class already over the bounds.
5. Open the integriq PR against main and link it to the openregister PR. It only works together with that PR.
6. Engine finding for the PR body: the runAs delegation of the webhook trigger is checked at save and when the run fires. A delegation revoked after the save still gets one signature verification as that user, though no run starts.

## Suppressions already in the branch (list them in the PR)
- StaticAccess exceptions in `phpmd.xml` for WebhookTriggerOptions, WebhookVerificationProfile, HmacSignature and WebhookChallenge.
- `@SuppressWarnings(PHPMD.StaticAccess)` on `FlowWebhookController::liveNode` and `FlowWebhookAddresses::webhookUrl`, and on integriq's `GitHubAppSyncWiring::__construct`.
- No security suppressions.

## Traps
- Composer needs PHP with intl.
- integriq installs with `--ignore-platform-req=ext-soap`.
- The modularity check only scans tracked files.
- The pre-commit hook regenerates `docs/features.json`.
