# Design: example-sets-from-config

ADRs: 001, 022, 042, 106.

## Context

The wizards (ADR-042 example-set step) call OpenRegister's `ExampleSetAdminServiceInterface` over `POST /api/example-sets/{set}/install`; the run is an `ExampleSetRunJob` that performs `runQueued()` inside `ExampleSetBackgroundRun`. The occ command reaches the same installer directly. The daily refresh is `ExampleSetDailyRefreshJob`, reading the marks in app config `example_set_daily_refresh`.

## Decisions

### D1. The trigger is system config, read by a timed job

`openregister.example_sets` is a system config value, because the platform sets system config per tenant and nothing else. The shape is a map from set name to options:

```php
'openregister.example_sets' => [
    '<set>' => [
        'daily'      => true,                 // mark for the daily refresh (default false)
        'password'   => '<public password>',  // one password for the set's own accounts (default: one made per account, as the wizard does)
        'hardening'  => true,                 // only the recorded platform admins stay in group admin (default false)
        'adopt'      => ['pieter'],           // accounts the set may adopt (default none)
    ],
],
```

`ExampleSetConfigTriggerJob` runs every 5 minutes. It is cheap when nothing changed: one system-config read, one app-config read, one fingerprint (sha256 of the canonical JSON of the entry) per set. A set name that is not in the catalogue, or an entry that is not a map, is logged once per fingerprint and skipped; it never throws, so one bad line cannot stall cron.

The applied record `example_set_config_applied` holds per set `{fingerprint, runId, at, outcome}`. It is written when the queued run finishes, not when it is queued, so a run that crashed is tried again on the next tick. A refused set records its outcome and fingerprint, and is not tried again until the line changes: a refusal needs a person, and retrying every 5 minutes would fill the log.

Alternative rejected: an install at app enable or upgrade (repair step). The config line can change long after install, and a repair step cannot see a tenant's config change.

### D2. One service, one run options object

`ExampleSetAdminServiceInterface::start(string $action, string $set, array $adopt = [], ?ExampleSetRunOptions $options = null)`. `ExampleSetRunOptions` is a readonly value object with `password`, `daily` and `hardening`. `POST /api/example-sets/{set}/install` and OpenRegister's own `load-example-set` wizard step read the same three from the request through `ExampleSetRunOptions::fromConfigEntry()`, so both routes parse them alike. The trigger job and the wizard both call `start()`; the job never calls the installer directly. The new parameter has a default, so existing callers in other apps keep working.

The password is stored in the queued run sealed with `ICrypto`, like the new-account passwords today, and removed from the run record when the run starts. It is never logged and never put in the install record.

### D3. Generic set-level parts, restored exactly

Three parts the installer learns, each with the record-and-restore rule REQ-EXS-015 already has for app config:

- **Platform admins and hardening.** Before the first install of any set, the installer records the members of group `admin` in `example_set_platform_admins` (once per instance, never overwritten). With hardening on, after the install it removes from group `admin` every account that is not in that record, and records whom it removed; remove puts them back. A set still never adds anyone to `admin` (REQ-EXS-010).
- **Registration.** A set may declare `registration: {group, displayName, emailVerification, adminApproval}` in OpenRegister's own fragment. The installer creates the group when missing and writes the registration app's `registered_user_group`, `disable_email_verification` and `admin_approval_required`, only when the registration app is enabled. This is the one place a fragment writes another app's config, so it is a named block with three fixed keys, not a loosening of REQ-EXS-015.
- **Password of the set's own accounts.** With a run password, the installer sets it on every account the set's record says the set created, on install and on refresh. Accounts the set adopted, and accounts it did not create, keep their own password (REQ-EXS-003: never taken over).

### D4. `{{set:password}}`

A placeholder filled from the run password, allowed only in `appConfig` values. With no run password it refuses the set, naming the key, so a login page never shows an empty password. The app-config record keeps the old value and only a fingerprint of the new one, like a generated value.

### D5. App seed hook for launchpad boards

launchpad's boards (`launchpad:demo:load --seed=zuiddrecht-boards`) are pages, widgets and layouts that are not OpenRegister objects. A fragment may name `seed: {hook: 'OCA\\Launchpad\\Service\\DemoSeedHook', seed: 'zuiddrecht-boards', options: {...}}`. The installer resolves the hook from the server container by interface (`ExampleSetSeedHookInterface`, duck-typed for apps that do not depend on OpenRegister's classes), calls `apply(seed, options)` in the run (options carry the set's `accounts`), and records what it returned; remove calls `revert()` with that record. launchpad's existing `DemoLoadCommand` becomes a caller of the same hook, so there is still one launchpad seed route. The hooks run after the install and before hardening, because a seed may put its own accounts in group `admin` (launchpad's `beheer`); a run password reaches the hook as option `password`, for the accounts the seed creates, and is never recorded. A call that created nothing (a refresh) records nothing, so remove reverts exactly what the first install made. A hook that cannot be resolved, or lacks `apply()` or `revert()`, refuses the check and the install before anything is written.

Alternative considered: express the boards as launchpad objects in the set. Rejected for now: launchpad stores boards in its own tables (no OpenRegister schema), and moving them is a launchpad data-model change, not a demo change.

### D6. thematiq

The token set, menu pins and login copy are thematiq app config, so thematiq ships a `zuiddrecht` fragment with `appConfig`. `occ thematiq:theme:set --sync-core` also writes Nextcloud's own theming (primary colour, background, logo). thematiq gains a generic reaction: when its active token set (`token_set`) changes without a switch and its existing `core_theming_follows_set` is `1`, its own background job (`CoreThemingCatchUpJob`, thematiq change core-theming-catch-up) applies the set to core theming through the same `CoreThemingFollow::apply()` that `theme:set --sync-core` uses. The fragment sets both keys.

## Risks

- A wrong password in the config line is applied to every demo account on the next tick. That is the intended behaviour of a public demo password; the line is owned by whoever owns the tenant.
- Hardening removes admins. It is off by default, needs an explicit `'hardening' => true`, and keeps everyone recorded before the first install; remove restores the removed accounts.

## Open questions (Ruben)

- Q1. Hardening and registration are tenant policy, not demo data. This design puts them in the same service (as the lane asks) behind explicit options. The alternative is to keep them in the platform (Nextcloud-base sets group membership and registration config for the tenant). See COORDINATOR-QUEUE QUESTION.
