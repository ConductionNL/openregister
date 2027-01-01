# The set's own file may set a short list of Nextcloud's own settings

## Why

A hosted demo tenant has no shell: the example set, triggered from config.php, is the only way content and settings arrive (ADR-042, `example-sets-from-config`). The shell route (`workspace-demo` seed) also turned off Nextcloud's first-run wizard and gave every person a weather location. None of those can come from a fragment: REQ-EXS-015 and REQ-EXS-024 let a fragment write only its own app's config and preferences, and firstrunwizard and weather_status are not fleet apps, so they ship no fragment. Measured on the Zuiddrecht tenant: the first-run wizard opens on every first login, and Launchpad's weather card says "Weather is not set up".

## What changes

- The set's own file (OpenRegister's fragment, the one with the cast) MAY name another app in an `appConfig` or `userPreferences` entry when that app and key are on a fixed list of Nextcloud-shipped settings. Every other fragment, and every key off the list, is still refused. The entries are written, recorded, proved and restored exactly as REQ-EXS-015 and REQ-EXS-024 describe for a fragment's own app.
- The list: app config `firstrunwizard` `wizard_enabled` (boolean); user preferences `firstrunwizard` `show`, `weather_status` `mode`, `address`, `lat`, `lon`, `altitude`.
- An app config entry MAY be of type `bool`, written and compared as a boolean.
- A user preference entry MAY say `everyone: true` instead of naming a `user`: it is then written for every account the set creates or adopts.

## Impact

- `ExampleSetNextcloudSettings` (new: the list), `ExampleSetConfigShape`, `ExampleSetConfigStore`, `ExampleSetInstaller` (app of an entry, `everyone`).
- Spec: REQ-EXS-015, REQ-EXS-024 and the type requirement change; one requirement is added.
- The Zuiddrecht set file declares the first-run wizard off and the weather location for everyone.
- Accounts made by an app's seed hook (LaunchPad's `zuiddrecht-boards`) are not the set's accounts, so `everyone` does not reach them.
