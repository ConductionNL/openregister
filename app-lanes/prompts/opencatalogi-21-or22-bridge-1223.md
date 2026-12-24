# opencatalogi-21-or22-bridge-1223 (coordinator, 23 Dec 2026)

Ruben, 23 Dec: finish draft PR opencatalogi#3861 so that the opencatalogi **2.1** line (branch `stable2.1`) works with openregister **2.2**, then a 2.1.66-rc.2 is cut.

## Why
opencatalogi 2.1.66-rc.1, the newest in the App Store, cannot be enabled with openregister 2.2.0-beta.6: `Error: Unknown named parameter $register in lib/Service/SettingsService.php:1780`. The App Store offers only openregister 2.2 betas for Nextcloud 35, so this is what users get. Since openregister v2.2.0-beta.1, seven ObjectService methods take Contract option objects instead of named parameters: saveObject, find, deleteObject, renderEntity, searchObjects, searchObjectsPaginated and searchObjectsBySlug. stable2.1 calls the 2.1 shape at about 70 sites.

## What #3861 already does (commit 8d402c1e, draft, branch from stable2.1)
- `ObjectServiceBridge` wraps ObjectService wherever stable2.1 resolves it. On OR 2.2 it builds the option objects; on OR 2.1 it passes calls through.
- Both shapes now work for: static `SystemOperationContext::isActive()` (an instance method in 2.2), `RegisterResolverService::resolveRegisterId()` (removed in 2.2; falls back to the app config) and `PermissionHandler::hasPermission()` (takes a `PermissionAsk` in 2.2).
- Verified on a clean NC 35 with OR beta.6 on sqlite and pgsql: enable, setup, catalogi, search, publish (200 `public`), create/read/delete.

## What is left: the call sites a signature diff (OR v2.1.47-beta.3 vs v2.2.0-beta.6) flags as not covered and not runtime-checked
- `FileService::addFile`, `publishFile`, `createShareLink`, `anonymizeDocument`
- `RegisterMapper::getIdToSlugMap` (removed in 2.2)
- `MagicMapper::ensureTableForRegisterSchema` (its `$force` parameter was dropped)
- `FlowRunMapper::findAllRuns`, `FlowTimerMapper::findBySubject`, `FlowTimerService::arm`, `SlaCalculator::roll`
- `FileRestrictionGuard::readableNodes`, `FileMapper::setDescriptionForFile`

These cover Woo batch writing, file publish, share links, redaction, harvest and statutory terms. Re-run the signature diff yourself first, and find every other stable2.1 call into `OCA\OpenRegister\` whose signature differs between the two versions.

## Goal
1. Extend the bridge pattern on #3861's branch to every flagged call. Each call works on OR 2.1 AND OR 2.2: detect the shape with reflection once, never by version string.
2. Unit tests per bridged call, against stand-ins and against OR beta.6's real classes (download the v2.2.0-beta.6 release tarball for the classes).
3. A runtime pass on a Nextcloud 35 install with OR beta.6 for each flow you bridge: file publish, share link, redaction (anonymize), a harvest run and a statutory term. If a flow cannot run in the sandbox, say exactly which flow and why in the PR.
4. Also fix the latent bug: `ResolvesRegisterConfiguration` builds `MissingConfigException` with one argument, but its constructor needs `(appId, configKey)` since OR 2.1. Update the golden fixture that pins the old message.
5. Mark #3861 ready (`READY opencatalogi#3861` in COORDINATOR-QUEUE.md) when done. The laptop merges it into stable2.1. Then write `RELEASE PLEASE opencatalogi 2.1.66-rc.2 from stable2.1 (#3861)`; releases are Ruben's.

## Rules
- psalm 5.26, pinned on stable2.1, crashes on PHP 8.4; run psalm on PHP 8.3, or note it.
- PHPUnit as CI runs it: `XDEBUG_MODE=coverage php -d pcov.enabled=0 vendor/bin/phpunit`. failOnRisky is on, so add `@uses` for the bridge classes.
- Commits are conventional with no AI trailers. Never force-push or rebase. Do not touch openregister.

Done when #3861 is READY with the full list covered and the RELEASE PLEASE line is written. Then create accounts/done/opencatalogi-21-or22-bridge-1223.
