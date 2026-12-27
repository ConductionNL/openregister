# apphost-settings-plane Specification

## Purpose

Requirements for apphost-settings-plane, added by change settings-change-audit.

## Requirements

### Requirement: Every settings change is on the audit chain

The generic settings `update` SHALL write one hash-chained audit entry per
changed key with the app, key, old value, new value, actor and time, and
`load(force)` SHALL write one entry naming the import and the number of keys
overwritten. Keys declared `x-openregister-secret` SHALL be recorded with
both values masked. A key is declared secret by an entry
`"<key>": {"x-openregister-secret": true}` at the top level of the app's
`<app>_register.json` (with its `register.d/` fragments merged), or by the
app's `secretConfigKeys()` hook; both sets are masked. When the register
configuration or one of its fragments cannot be read, every changed key SHALL
be recorded with both values masked. Per-user preferences SHALL NOT be audited.

#### Scenario: a changed key is traceable

- **GIVEN** an app with `retentionDays` 30
- **WHEN** an administrator sets it to 90
- **THEN** the audit trail holds a `settings.updated` entry with app, `retentionDays`, 30, 90 and the administrator, verifiable on the chain
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Rbac\SettingsChangeAuditorTest::testAChangedKeyBecomesOneRow (one settings.updated row with app, key, old and new value; seen red with the old value recorded as the new one), the actor by testWithNoSessionTheActorIsTheSystem

#### Scenario: a rotated secret is recorded but not readable

- **GIVEN** a key declared secret
- **WHEN** its value changes
- **THEN** the entry names the key and shows `***` for both values
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Service\Rbac\SettingsChangeAuditorTest::testASecretIsMaskedAndStillRecorded (one row naming the key apiToken, both values the mask, neither secret anywhere in the serialised row)

#### Scenario: an unreadable configuration keeps every value off the trail

- **GIVEN** a register configuration or fragment that cannot be read
- **WHEN** any key changes
- **THEN** the entry names the key and shows `***` for both values
- @e2e exclude covered by tests/Unit/AppHost/AppHostSettingsSecretAuditTest.php::testAnUnreadableConfigurationRecordsTheChangeWithoutTheValue (phpunit)

### Requirement: The audit page lists settings changes

The instance-wide audit list SHALL offer a kind filter `settings`, SHALL
show the key and the diff per row, and SHALL carry the same rows in its
export.

#### Scenario: an officer filters to configuration changes

- **GIVEN** an audit trail with object and settings rows
- **WHEN** the officer filters on kind `settings`
- **THEN** only settings rows are listed, each with app, key and diff

### Requirement: An app declares feature toggles and the plane administers them

An app MAY declare `features` in its manifest, each with `key`, `label`,
`description` and `default`. The generic settings `index` SHALL return the
merged map of declared defaults and instance overrides, `update` SHALL
accept overrides for declared keys only and refuse an undeclared key with
422, and the app's Nextcloud admin page SHALL render a Features section from
the declaration.

#### Scenario: an administrator switches a feature off

- **GIVEN** an app declaring `features: [{key: "ai-summary", default: true}]`
- **WHEN** an administrator sets `ai-summary` to false on the admin page
- **THEN** `index` returns `features.ai-summary` false and the change is audited
- @e2e tests/e2e/ci/feature-toggles.spec.ts

#### Scenario: an undeclared key is refused

- **GIVEN** the same app
- **WHEN** `update` is sent with `features.unknown: true`
- **THEN** the response is 422 naming `unknown`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:AppHost\Service\FeatureToggleServiceTest::testAnUndeclaredKeyIsRefusedAndNamed

### Requirement: PHP and the manifest runtime read the same toggle

`FeatureToggleService::isEnabled(app, key)` SHALL answer the merged value,
cached per request and invalidated on `update`; the merged map SHALL reach
the client as `runtime.features` of the app's manifest (`GET /api/manifest/{appId}`); and a manifest entry with
`visibleIf: {feature: key}` SHALL be hidden when the toggle is off.

#### Scenario: a page disappears when its feature is off

- **GIVEN** a manifest page with `visibleIf: {feature: "ai-summary"}` and the toggle off
- **WHEN** a user opens the app
- **THEN** the page is absent from navigation and its route answers the app's not-found page
- @e2e tests/e2e/ci/feature-toggles.spec.ts
