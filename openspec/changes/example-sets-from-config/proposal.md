---
kind: code
---

# Proposal: example-sets-from-config

## Summary

A demo tenant gets its example data from one line of system config, with no shell and no occ. The tenant's `config.php` names the example sets to install; a background job in OpenRegister installs them through the same service the setup wizards call (`ExampleSetAdminServiceInterface`), records what it applied, and runs again only when that line changes or for the daily refresh.

```php
'openregister.example_sets' => [
    'zuiddrecht' => ['daily' => true, 'password' => 'Zuiddrecht-demo-2026!'],
],
```

Everything workspace-demo's `demos/zuiddrecht/tenant/setup.sh` does today besides the example-set install moves into the set (as fragment data) or into that one service. There is no second demo-data route: the config line only triggers the wizard's code, and the wizard's example-set step gives the same result when an admin clicks it.

## Why

- Today a person must copy `setup.sh` onto the Nextcloud pod of `zuiddrecht-prod` and run it with `kubectl exec`. The platform can set system config per tenant (`nextcloud.configs`), but it cannot run occ, so every new demo tenant waits on a human with cluster access.
- The script reaches the same installer by a third route (`occ openregister:example-set:install --password-from-env --daily --adopt=...`) next to the wizard's HTTP path, and adds steps (users, groups, hardening, launchpad boards, thematiq) that the wizard path does not know about. A demo set up by the wizard therefore differs from the one set up by the script.
- ADR-106: setup work belongs to install, upgrade or cron, never to a request. A config-triggered background job is the cron leg of that rule.

## What setup.sh does, and where each step goes

| setup.sh step | Wizard path today | Goes to |
|---|---|---|
| Record the platform admins (`workspace_demo/platform_admins`) | no | The service: recorded once, before the first install of any set, in OpenRegister app config (`example_set_platform_admins`) |
| `default_language`, `default_locale`, `default_phone_region`, `defaultapp` | no | Not code: these are system config keys, so the tenant's `config.php` sets them next to the trigger line |
| `app:enable dashboard`, `app:disable firstrunwizard` | no | Not code: the platform's app list for the tenant |
| thematiq token set `zuiddrecht` + `--sync-core`, menu pins, hidden apps | no | thematiq's own `zuiddrecht` fragment, `appConfig` (REQ-EXS-015); the core-theming sync becomes a generic thematiq read of its active-set key on change (see design) |
| thematiq `login_copy` with the demo password | no | thematiq's fragment `appConfig`, value with a new `{{set:password}}` placeholder |
| `dossiq show_support_note=false` | no | dossiq's `zuiddrecht` fragment `appConfig` |
| `dossiq:package:install lhs-matrix`, `besluitvorming` | partly (the set changes the matrix) | dossiq's fragment declares the packages it requires; dossiq's own install path, called by the set (see design) |
| `opencatalogi:value-lists:refresh` | no | Already cron in opencatalogi; nothing to do |
| `openregister:example-set:install zuiddrecht --password-from-env --daily --adopt=...` | yes (random passwords, no daily mark) | The service, with two new inputs: one password for the set's own accounts, and the daily mark |
| `cron.php` once | yes (it is a background job) | Nothing: the job itself runs in cron |
| `launchpad:demo:load --seed=zuiddrecht-boards --retire-showcases` | no | launchpad's `zuiddrecht` fragment: the boards as set data, through a launchpad seed hook the installer calls (see design) |
| Reset every demo user's password, set `core lang en` | partly (new accounts only) | The service applies the set password to every account the set's record says it created; `lang` comes from the tenant's `default_language => en` in config.php, which covers every account without a language of its own |
| pieter's walkthrough seen, hanneke's dismissed notice | no | Preferences in thematiq's and launchpad's fragments (REQ-EXS-024) |
| pieter, marieke, sanne in `dossiq-medewerkers`, `behandelaars`, `sales`, `klantcontact` | partly | The cast's group memberships; the colleague `sanne` becomes a cast person; `klantcontact` is dropped (no app creates it, so the script skipped it) |
| Hardening: nobody but the recorded platform admins in group `admin` | no | The service, opt-in per set with `'hardening' => true` in the config line or the wizard's checkbox |
| `beheer` in `launchpad-beheer` | no | launchpad's fragment, group membership |
| Registration lands in group `demo-bezoekers`, e-mail check on | no | The service, from the set's declared `registration` block: OpenRegister writes the registration app's three keys only when that app is enabled, and restores them on remove |

## What changes

- `ExampleSetConfigTriggerJob` (TimedJob, every 5 minutes): reads system config `openregister.example_sets`, compares a fingerprint of each set's entry with the one recorded in app config `example_set_config_applied`, and queues one install through `ExampleSetAdminServiceInterface::start()` for an entry that is new or changed. A set removed from the line is not removed from the instance.
- `ExampleSetAdminServiceInterface::start()` gains an optional `ExampleSetRunOptions` (password, daily, hardening). The wizard passes the same options from its form, so both routes run one code path.
- The installer gains three generic set-level parts, each restored exactly on remove: the platform-admin record and hardening, a `registration` block, and a password applied to the set's own accounts.
- A `{{set:password}}` placeholder, filled from the run's password, so a login page can name it.
- An app seed hook (`ExampleSetSeedHookInterface`) a fragment names to have its app write data the installer cannot express as objects (launchpad boards), called inside the same run and recorded.

## Out of scope

- The Nextcloud-base change for `zuiddrecht-prod` (the coordinator opens it) and the workspace-demo PR that retires `setup.sh`; both follow once this change works on a fresh 35.0.4 instance.
- Removing a set when it disappears from the config line. An admin removes it with the wizard.
