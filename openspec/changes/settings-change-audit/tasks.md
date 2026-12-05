# Tasks: settings-change-audit

> **Blocked, and by more than its `depends_on` says.** This change depends on
> `apphost-settings-plane` and `audit-log-page`, and `audit-log-page`'s task 1.2
> turns out to be a deliberate re-opening of a security boundary rather than a
> filter (see the note there, measured 2026-09-18). Its reader half, task 2.1
> here, therefore inherits that blocker: a `settings` kind filter is a filter on
> a page whose access rule is the open question.
>
> The WRITER half, tasks 1.1 to 1.3, does not depend on the page at all — it
> writes rows, and rows are readable through the existing admin-gated
> `GET /api/audit-trails` the day they exist. Whoever picks this up can ship the
> writer first and should, rather than waiting for a page whose hardest question
> is unrelated to recording who changed a setting.

## 1. Writer

- [x] 1.1a The per-key diff and the rows, in `SettingsChangeAuditor`:
      `settings.updated` per changed key and `settings.imported` as ONE row for
      an import, both on the existing chain through
      `AuditTrailMapper::insertAuditTrails()`. A save that changed nothing
      writes nothing, and `"1"` over a stored `1` is not a change — `IAppConfig`
      stores strings, so a strict comparison would record one on every save.
- [x] 1.1b The entry in `GenericSettingsService::update()`.
      > 🔑 **THAT METHOD DOES NOT EXIST.** The generic service carries only
      > `loadConfiguration()`, and `apphost-settings-plane` has six open tasks.
      > Measured 2026-09-18. The auditor is therefore DOOR-AGNOSTIC — it takes
      > a before and an after — and is wired into the door that does exist,
      > `AppHostSettingsService::updateSettings()`. When the generic `update()`
      > lands it calls the same auditor; nothing here has to be rewritten, and
      > in the meantime settings changes on the live door are recorded rather
      > than waiting for a plane that is half built.
- [x] 1.1c The import entry on `load(force)`: `recordImport()` exists and is
      tested, and is not yet called from `loadConfiguration()`, which would
      need the overwritten-key count that method does not currently compute.
      Done: both load doors (`GenericSettingsService::loadConfiguration()` and
      `AppHostSettingsService::loadConfiguration()`) snapshot the managed keys
      before the import and call `recordImport()` after a non-empty import,
      before the `config_version` stamp. A key counts as overwritten when it
      held a value and holds a different one after (compared as text); a key
      set for the first time does not. Fail-soft like the update path. Proven
      by `tests/Unit/AppHost/SettingsImportAuditTest.php`, which also shows
      the generic service's `update` (the inherited `updateSettings()`) going
      through the same auditor (1.1b).
- [x] 1.2 `x-openregister-secret` read from the register configuration
      (`secretKeysIn()`), and masking. A secret is recorded as CHANGED WITH
      BOTH VALUES MASKED rather than omitted: the credential somebody rotated
      is the row worth having most. The value never reaches the row, because
      the trail is append-only and a secret written into it cannot be redacted
      afterwards. An introduced secret and a removed one stay distinguishable
      (`null` on the side where the key was absent), which a single mask token
      for both would have collapsed.
      `AppHostSettingsService::secretConfigKeys()` is the per-app hook.
      The declaration lives at the top level of `<app>_register.json`
      (`"<key>": {"x-openregister-secret": true}`, `register.d/` merged);
      `AppHostSettingsService::secretKeysFor()` masks the union of both.
- [x] 1.3 OpenRegister's own `SettingsService` domains route through the
      writer. Unblocked — the writer exists and is a two-line call — but it is
      a separate service with its own write paths, so it is its own task rather
      than a rider on this one.
      Done (#4060): `lib/Service/Settings/OwnSettingsChangeRecorder.php` takes a
      snapshot before each door and hands before and after to
      `SettingsChangeAuditor::recordUpdate()` (app `openregister`, one row per
      `section.field`) and to the `SecuritySettingAnnouncer`. Doors wired:
      `ConfigurationSettingsHandler::updateSettings()`, `updateRbacSettingsOnly()`,
      `updateOrganisationSettingsOnly()`, `updateMultitenancySettingsOnly()`, and
      `ObjectRetentionHandler::updateObjectSettingsOnly()`,
      `updateRetentionSettingsOnly()`, `updateArchivalSettingsOnly()`. Proven by
      `tests/Unit/Service/Settings/OwnSettingsChangeRecorderTest.php`. Since
      #4100 also `LlmSettingsHandler::updateLLMSettingsOnly()`,
      `FileSettingsHandler::updateFileSettingsOnly()` and
      `SearchBackendHandler::updateSearchBackendConfig()` (same test file). Not
      yet wired: the Solr and cache handlers, which save through their own
      classes.

## 2. Reader

- [x] 2.1 Kind filter `settings`, diff rendering and export column on the audit leaf.
      Done on OpenRegister's own audit page (`AuditTrailIndex.vue`): a third
      choice "Settings changes" beside "Record history" and "Administrative
      changes" lists the administrative rows whose action is `settings.*`, with
      a Setting column (app and key) and a Change column (old -> new, a secret
      as its mask, an absent side as "not set", an import as the keys it
      overwrote). The export sends the list's own filters, so the file holds
      the same rows; `pageFilters()` reads `category` and an `action` ending
      in `.*` (as `actionPrefix`), and the export gains `setting` and `diff`
      columns whenever it holds a settings row. Proven by
      `AuditTrailIndex.settings.spec.js`, `auditTrail.category.spec.js`,
      `LogExportFormatterSettingsTest` and two `AuditTrailControllerTest` cases.

## 3. Tests

- [x] 3.1 `tests/e2e/ci/settings-audit.spec.ts`: change a setting, filter the audit page, read the diff.
      Green on Nextcloud 34 + PostgreSQL 16 (5 Dec, 1 passed). The run found that the
      explicit-reveal trail masker masked every `settings.*` row as a schema-less object
      row ("*****ster" for the app, the key and the value), so the Setting and Change
      columns could not be read; `ExplicitRevealTrailMasker` now leaves `settings.*` rows
      as written (their secrets are masked at write time, 1.2), pinned in
      `ExplicitRevealTrailMaskerShapeTest::testASettingsChangeIsNotMaskedAsAnObjectRow`.
- [x] 3.2a Unit tests for the diff and the masking: 11 cases, including the
      no-op save, type juggling, add and remove, the introduced-versus-removed
      secret, the system actor and the fail-soft write.
- [x] 3.2b The preferences exclusion, which needs `GenericPreferencesController`
      to route through a writer it does not call yet. Chain verification for
      these rows is covered by `RevealChainIntegrityTest` in openregister#3886:
      they are ordinary rows on the same chain, sealed by the same mapper pass.
      Done the other way round: nothing needs to route preferences through the
      writer to prove they stay out of it. `tests/Unit/AppHost/PreferencesAreNotAuditedTest.php`
      pins that `GenericPreferencesController` cannot reach
      `SettingsChangeAuditor` or `AuditTrailMapper`, and that a preference
      write or clear touches only the user's own values, never app config.
