# apphost-boilerplate Specification

## Purpose
The generic controllers OpenRegister hosts for manifest-driven apps, so an app with no PHP of its own still gets the standard endpoints (settings, initialisation, user preferences) that a classic app would write by hand.

## Requirements

### Requirement: One-Call Bootstrap

`AppHost\Bootstrap::register(IRegistrationContext, LeafAdoption)` (the `LeafAdoption` carrying the app id and its options) SHALL register service aliases mapping the leaf app's conventional controller/service class names to the AppHost generics, as lazy service closures whose bodies are executed only on resolution.

The laziness applies to the closure BODIES. It does NOT make reaching `Bootstrap::register()` safe: calling it requires resolving the symbol `OCA\OpenRegister\AppHost\Bootstrap`, which is an ordinary autoload. A leaf that has not satisfied the Autoload Prelude requirement below, and does not guard the call with `class_exists()`, WILL fatal out of its own `register()` when that symbol is unavailable.

#### Scenario: Leaf controllers resolve to generics

- **GIVEN** an app whose Application::register calls Bootstrap::register with its appId
- **WHEN** `GET /apps/{appid}/api/settings` is dispatched
- **THEN** the route MUST resolve `OCA\{App}\Controller\SettingsController` to `GenericSettingsController` and respond with the standard settings payload
- @e2e exclude covered by AppHost\LeafControllersResolveToGenericsTest::testTheSettingsRouteOfALeafAppResolvesToTheGenericControllerAndItsPayload (phpunit): follows GET /api/settings from the canonical route table to the controller Bootstrap::register() binds for the app and asserts its settings payload

#### Scenario: Disabled OpenRegister degrades, never fatals

- **GIVEN** an adopted app with OpenRegister disabled, whose `register()` guards the `Bootstrap::register()` call with `class_exists()`
- **WHEN** Nextcloud boots and the app's routes are hit
- **THEN** NC bootstrap MUST complete and the requests MUST fail with a 5xx JSON error, not a whitescreen
- @e2e exclude failure-mode backend behaviour — integration-tested, no stable UI surface

---

### Requirement: Autoload Prelude for AppHost Adoption

An app adopting AppHost SHALL register OpenRegister's autoload prefix as the first action of its `Application::register()`, before ANY reference to an `OCA\OpenRegister\AppHost\` symbol — including a `class_exists()` probe:

```php
try {
    $appManager = \OCP\Server::get(\OCP\App\IAppManager::class);
    if ($appManager->isEnabledForAnyone('openregister') === true) {
        $orLib = rtrim($appManager->getAppPath('openregister'), '/').'/lib/';
        spl_autoload_register(static function (string $class) use ($orLib): void {
            if (str_starts_with($class, 'OCA\\OpenRegister\\') === true) {
                $file = $orLib.str_replace('\\', '/', substr($class, 17)).'.php';
                if (is_file($file) === true) {
                    require_once $file;
                }
            }
        });
    }
} catch (\Throwable) {
    // OpenRegister absent/disabled — fall through to the degraded path.
}
```

The prelude SHALL use public API only (`IAppManager::isEnabledForAnyone()` + `getAppPath()` and `spl_autoload_register()`), preferably housed in an `AppInfo\OpenRegisterAutoloader::register()` class that never throws and is idempotent (keepiq#712). It SHALL NOT call `\OC_App::registerAutoloading()`: that is private API and Nextcloud 35 removed it, so the call throws `\Error` into the catch and the AppHost wiring is silently skipped.

An app SHALL NOT substitute `IAppManager::loadApp('openregister')`, which sets `loadedApps[..]=true` and calls `Coordinator::bootApp()`, booting OpenRegister before its own `register()` has run. An app SHALL NOT substitute an `include_once` of OpenRegister's `vendor/autoload.php`, which assumes both apps share one apps directory and silently does nothing on a multi-`apps_paths` install.

The prelude is required regardless of where the app id sorts. Sorting after `openregister` makes an app safe by alphabet alone, which is a property of its name rather than of its design.

Rationale: `OC_App::getEnabledApps()` does `sort($apps)`, and `Coordinator::registerApps()` walks that sorted list registering each app's autoloader then calling `$application->register()` one app at a time. Every app therefore registers before the PSR-4 prefix of every alphabetically-later app exists. Enforced by hydra gate-64 (`apphost-autoload-prelude`).

#### Scenario: A leaf sorting before openregister still wires its AppHost plumbing

- **GIVEN** an adopted app whose app id sorts before `openregister` (e.g. `docudesk`, `doriath`, `opencatalogi`), on an instance where OpenRegister is enabled
- **WHEN** Nextcloud registers apps and the app's `register()` runs
- **THEN** `class_exists('OCA\OpenRegister\AppHost\Bootstrap')` MUST answer TRUE inside that method, the AppHost aliases MUST be registered, and every registration below the AppHost call MUST still run
- @e2e exclude app-registration ordering has no UI surface — asserted statically by hydra gate-64 and observable via the app's own health endpoint

#### Scenario: Absent OpenRegister still degrades rather than aborting register()

- **GIVEN** an adopted app on an instance where `openregister` is not installed
- **WHEN** the app's `register()` runs
- **THEN** the prelude's `catch (\Throwable)` MUST swallow the `AppPathNotFoundException`, the `class_exists()` guard MUST skip the AppHost plumbing, and every non-AppHost registration in that method MUST still complete
- @e2e exclude failure-mode backend behaviour — no stable UI surface

---

### Requirement: Canonical Route Table

`AppHost\Routes::standard(array $extra = [])` SHALL return the petstore-reference route set (dashboard page `/`, SPA catch-all, settings index/create/load, preferences get/set, health, metrics) with unchanged route names, URLs and verbs, merging `$extra` with a duplicate-name guard.

#### Scenario: Existing navigation entries keep working

- **GIVEN** an app whose info.xml navigation references route `{app}.dashboard.page`
- **WHEN** routes.php returns `Routes::standard()`
- **THEN** the navigation entry MUST resolve and the SPA MUST load with the shared-vendor → shared-nc-vue → main chunk order
- @e2e exclude covered per-app by existing dashboard-loads e2e in each adopt-apphost change, not testable app-agnostically here

---

### Requirement: Extension-First Generics

Every AppHost generic class SHALL be subclassable (no `final`, protected hook methods for app-specific behaviour), and an app SHALL be able to override any single endpoint by aliasing its conventional class name to a local subclass.

#### Scenario: Tutorial override replaces one method

- **GIVEN** petstore aliasing `OCA\PetStore\Controller\HealthController` to a local subclass overriding one protected hook
- **WHEN** the health endpoint is called
- **THEN** the overridden behaviour MUST apply while all other plumbing stays generic
- @e2e exclude exercised by the petstore demo change's own tests (apphost-tutorial-overwrite)

---

### Requirement: Install Plumbing via Repair Steps

`GenericInitializeSettings`/`GenericInitializeActions` SHALL import the leaf app's register JSON (including `register.d/` fragments) and actions seed through OpenRegister's ConfigurationService as repair steps, never as migrations, preserving the fleet install-order constraint.

#### Scenario: Fresh install seeds the register

- **GIVEN** a leaf app with a register JSON and `<repair-steps>` referencing its InitializeSettings stub
- **WHEN** `occ app:enable {app}` then repair runs
- **THEN** the app's registers/schemas MUST exist in OpenRegister and the app's settings MUST report the configured register

### Requirement: Generic Preferences Controller

`AppHost\Controller\GenericPreferencesController` SHALL provide per-user key/value preference get/set endpoints behaviourally identical to the bespoke leaf `PreferencesController`, scoped to the calling leaf app id, so a leaf app aliasing its `Controller\PreferencesController` to it via `Bootstrap::register()` resolves to a real class and serves the `preferences#getPreference` / `preferences#setPreference` routes.

#### Scenario: Preferences round-trip per user

- **WHEN** an authenticated user calls `setPreference('support-dialog-seen', '1')` then `getPreference('support-dialog-seen')` on a leaf app that adopted AppHost
- **THEN** the value `'1'` is stored under the leaf app's `IConfig` user namespace with key `pref_support-dialog-seen` and returned as `{value: '1'}`
- **AND** a subsequent `setPreference('support-dialog-seen', '')` clears it and returns `{value: null}`
- @e2e exclude covered by tests/Unit/AppHost/BootstrapFactoryChainTest.php::testPreferencesControllerRoundTripsPerUserValue (phpunit)

#### Scenario: User-scoped, no cross-user access

- **WHEN** an anonymous request hits `getPreference`/`setPreference`
- **THEN** it is rejected with HTTP 401, and the controller never reads a userId or object id from request input — the userId is always the active session user, so a user can only read/write their OWN preferences (no IDOR)
- @e2e exclude covered by tests/Unit/AppHost/Controller/GenericPreferencesControllerTest.php::testAnonymousCallerGets401 (phpunit; get and set answer 401 without reading config) and tests/Unit/AppHost/Controller/GenericPreferencesControllerTest.php::testGetPreferenceReadsSessionUserUnderLeafAppNamespace and tests/Unit/AppHost/Controller/GenericPreferencesControllerTest.php::testSetPreferenceStoresValueForSessionUser (phpunit; the user id is the session user's)

#### Scenario: Bootstrap full-options resolution

- **WHEN** `Bootstrap::register($context, new LeafAdoption($appId, $options))` is called with all standard options enabled and every aliased factory is resolved through a container
- **THEN** each factory produces a real generic instance — including `Controller\PreferencesController` → `GenericPreferencesController` — with no dangling reference to a non-existent class
- @e2e exclude covered by tests/Unit/AppHost/BootstrapFactoryChainTest.php::testAllFactoriesResolveToRealClassesWithFullOptions (phpunit)

### Requirement: The app shell's boot reads ride along with the page

An OpenRegister SPA page SHALL carry, as initial state of the app
`openregister`, the walkthrough preferences of the signed-in user under
`walkthrough_preferences` as `{seen, progress}`. Each value SHALL be the one
`GET /api/preferences/{key}` answers for `walkthrough_seen_version` and
`walkthrough_seen_version-progress` (a string, or null when unset). For an
administrator, the page SHALL also carry the setup status document under
`setup_status`. For any other user it SHALL leave that key out, so the shell
asks the admin-only endpoint itself and gets that endpoint's own answer. A page
rendered for a guest SHALL carry neither.

#### Scenario: An administrator opens Registers

- **GIVEN** an administrator who has seen walkthrough version 2.1.0
- **WHEN** they open `/apps/openregister/registers`
- **THEN** the page carries `walkthrough_preferences` = `{seen: "2.1.0", progress: null}` and `setup_status`
- **AND** the page makes no request to `/api/setup/status` or `/api/preferences/walkthrough_seen_version*`

#### Scenario: A user who is not an administrator opens Registers

- **GIVEN** a signed-in user who is not an administrator
- **WHEN** they open `/apps/openregister/registers`
- **THEN** the page carries `walkthrough_preferences` and no `setup_status`
- **AND** the shell asks `/api/setup/status` as before

### Requirement: An app page carries the reader's preferences

OpenRegister's SPA and dashboard page renders SHALL carry, for a signed-in
reader, the initial state `user_preferences` = `{ values: { <key>: <value> } }`
holding every non-empty `pref_*` user value of the app, keyed without the
`pref_` prefix (the key `GET /api/preferences/{key}` reads after sanitising).
A reader with none SHALL get `{ values: {} }`. When the stored values together
exceed 32768 bytes the key SHALL be left out. A guest page SHALL carry nothing.

#### Scenario: A reader with a saved column layout

- **GIVEN** the reader stored `pref_columnsregisters` = `{"columns":["title"],"pinned":1}`
- **WHEN** an OpenRegister page renders
- **THEN** `user_preferences.values.columnsregisters` is that value

#### Scenario: A reader without preferences

- **GIVEN** the reader stored no `pref_*` value
- **WHEN** an OpenRegister page renders
- **THEN** `user_preferences` is `{ values: {} }`
- @e2e exclude {page boot data with no screen of its own; asserted by phpunit:Controller\Support\ShellBootReadsTest::testAReaderWithoutPreferencesGetsAnEmptyObjectSoEveryKeyReadsAsUnset (user_preferences is {"values":{}})}

#### Scenario: Preferences past the size cap

- **GIVEN** the reader's `pref_*` values exceed 32768 bytes together
- **WHEN** an OpenRegister page renders
- **THEN** the page carries no `user_preferences`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\Support\ShellBootReadsTest::testPreferencesPastTheSizeCapAreLeftOutSoTheAppAsksForEach
