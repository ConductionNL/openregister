# Tasks: example-sets-from-config

## 1. OpenRegister: the trigger
- [x] 1.1 `ExampleSetRunOptions` (password, daily, hardening) and the optional parameter on `ExampleSetAdminServiceInterface::start()`; seal the password in the queued run, drop it at start
- [x] 1.2 `ExampleSetConfigTriggerJob` (TimedJob, 300 s), registered in `info.xml`; fingerprints, `example_set_config_applied`, refusal waits for a changed line
- [x] 1.3 The trigger folds a finished run's outcome into `example_set_config_applied` on its next tick (`ExampleSetConfigTrigger::settle`); `daily` goes through `ExampleSetDailyMarksInterface::mark()`
- [x] 1.4 Unit tests: ExampleSetConfigTriggerJobTest, ExampleSetRunOptionsTest

## 2. OpenRegister: set-level parts
- [x] 2.1 Run password on the set's own accounts (install and refresh); ExampleSetRunPasswordTest
- [x] 2.2 `{{set:password}}` in appConfig values only (`ExampleSetInstaller::configContext`), a check carries a stand-in (`ExampleSetInstallRequest::CHECK_PASSWORD`), fingerprint in the record (`ExampleSetConfigValue::KIND_SECRET`); ExampleSetAppConfigPasswordTest
- [x] 2.3 Platform-admin record and hardening, restored on remove (`ExampleSetHardening`, wired in `ExampleSetAdminService`); ExampleSetHardeningTest
- [x] 2.4 `registration` block in OpenRegister's fragment (`ExampleSetFragmentShape::registration`, `ExampleSetRegistration`); ExampleSetRegistrationTest
- [x] 2.5 Seed hook interface and its resolution, apply and revert (`ExampleSetSeedHooks`, fragment part `seed`; an unresolvable hook refuses check and install; the hooks run after the install and before hardening, with the run password as option `password`); ExampleSetSeedHookTest
- [ ] 2.6 OpenRegister's wizard example-set step offers password, daily and hardening (backend done: `POST /api/example-sets/{set}/install` and OpenRegister's own `load-example-set` step take `password` and `daily`; the wizard form fields in CnSetupWizard still to do)

## 3. Other apps
- [x] 3.1 launchpad: `DemoSeedHook` implementing the hook; `DemoLoadCommand` calls it; `zuiddrecht` fragment with the boards, `beheer` in `launchpad-beheer` (the seed's own groups), hanneke's dismissed notice (hook option `preferences`) (launchpad change demo-seed-hook, launchpad#4621)
- [x] 3.2 thematiq: `zuiddrecht` fragment (token set, `menu.*`, `login_copy` with `{{set:password}}`, pieter's walkthrough); core-theming sync on a change of the active set when `core_theming_follows_set` is `1` (thematiq#3721: fragment, catch-up job, and pieter's walkthrough as a userPreferences entry valued `{{app:thematiq.version}}`, a placeholder OpenRegister fills from the enabled apps' versions)
- [x] 3.3 dossiq: `show_support_note=false` (dossiq#10294) and the `lhs-matrix` and `besluitvorming` packages in its `zuiddrecht` fragment (dossiq#10298: `PackageSeedHook` as the fragment's seed hook; the College-besluit changes that need the package arrive with the next run)
- [x] 3.4 OpenRegister's `zuiddrecht` set: registration block; cast memberships of pieter, marieke and the colleague sanne (new cast person `sannecollega`, uid `sanne`, so the set creates her with the run password before launchpad's seed runs) in `dossiq-medewerkers`, `behandelaars` and `sales` (declared as cast groups). `klantcontact` is dropped: no app creates that group, so setup.sh skipped it. `core lang en` is not a preference: the tenant sets `default_language => en` in config.php, which Nextcloud reads for every account without a language of its own. On an instance where launchpad already created `sanne`, the config entry names her under `adopt`.

## 4. Proof
- [ ] 4.1 Fresh Nextcloud 35.0.4 with the zuiddrecht-prod pins and the config line: 7 demo users log in, theme, start pages, 9 cases for pieter, login shows the password, no extra admins
  - 2026-12-23 run on a fresh 35.0.4 (Postgres; openregister this branch, thematiq#3721, launchpad and dossiq main, opencatalogi main; no pipelinq, no registration app): the config line alone, two cron ticks. 7 demo users log in with the run password; group admin holds only the platform admin; dossiq-medewerkers/behandelaars/sales hold pieter, marieke and sanne; launchpad-beheer holds beheer; thematiq token set zuiddrecht, pins, hidden dashboard, no create row, login copy with the password (initial state of the login page); core theming follows (primary colour set by the catch-up job); pieter's walkthrough pref and hanneke's dismissed notice set; dossiq support note off. pieter handles 11 cases (7 open) of the 24 he can read. Open: `demo-bezoekers` is not created without the registration app (prod has it); 18 Woo publications dropped because opencatalogi's value lists did not refresh from occ (anonymous user), so the run is partial (ok false), as setup.sh's exit 2.
  - Found and fixed: the first tick ran before opencatalogi was enabled; the refusal then stood until config.php changed. A refused, uninstalled set is now queued again when the apps that ship it change (4.1a).
- [x] 4.1a A refused, uninstalled set is queued again when the apps that ship it change
- [x] 4.1b A recorded app config value that quotes the run password (thematiq's login copy) is rewritten when the run password changes, unless an administrator changed the key since (`ExampleSetSecretFollow`). Found in 4.1: after a password change the login page still showed the old password.
- [x] 4.1c LaunchPad's seed users follow a changed run password (launchpad#4623, `followPassword` in its zuiddrecht fragment). Found in 4.1: hanneke, communicatie, beheer and nieuw kept the old password. Live after both fixes: password changed twice in the config line, all 7 log in with the newest, the login page shows it, group admin holds only the platform admin.
- [x] 4.2 Second fresh instance, wizard click with the same options: same result
  - 2026-12-23: second fresh 35.0.4 database, the same apps, `POST /api/example-sets/zuiddrecht/install` with password, daily and hardening (what the wizard step posts, nextcloud-vue#3653): the same 44 accounts, 33 groups, 102 memberships, 19 app config and 11 preference entries as 4.1, the same group members, logins, theme and prefs; pieter reads the same 24 cases.
- [ ] 4.3 Hand back the Nextcloud-base YAML for zuiddrecht-prod and open the workspace-demo PR retiring `demos/zuiddrecht/tenant/setup.sh`
