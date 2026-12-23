# demo-seed-via-wizard-1223 — lane notes

## 2026-12-23T06:38:28Z jc-7 (run 1)
Branch openregister feature/example-sets-from-config, draft PR openregister#16826 (stays draft until task 4 proof).
- Step 1 done: wizard path = ExampleSetAdminServiceInterface (lib/Service/ExampleSet/ExampleSetAdminService.php), HTTP POST /api/example-sets/{set}/install + OR wizard step load-example-set (SetupController). Mapping of every setup.sh step: openspec/changes/example-sets-from-config/proposal.md table.
- Step 2 done: openspec change example-sets-from-config (proposal, design, tasks, delta spec).
- Built + unit-tested (tasks.md ticks): 1.1-1.4 config trigger job + ExampleSetRunOptions (password/daily/hardening); 2.1 run password on set-created accounts; 2.3 hardening (ExampleSetHardening); 2.4 registration block (ExampleSetRegistration, zuiddrecht.json declares demo-bezoekers); 2.6 backend (both install routes read password/daily/hardening).
- dossiq#10294 (non-draft): zuiddrecht.d/77-public-demo.json hides show_support_note.
- Local setup: composer-local route works (~8 min, --prefer-source). phpmd: SetupController sits at complexity 52 on main (not in baseline) — do not add branches there.

Next (in order):
1. 2.2 `{{set:password}}`: add 'set' to ExampleSetValues::NAMED_KINDS, context 'set' => ['password'] in ExampleSetPrerequisites::context() from the request; CAREFUL: check runs carry no password, so on check fill a stand-in instead of refusing (else the wizard check of zuiddrecht refuses); ExampleSetAppConfig::writeEntry records 'new' verbatim -> store a fingerprint instead when the value came from the password.
2. 3.2 thematiq zuiddrecht fragment (token set, menu.pinned/hidden/showCreateRow, login_copy with {{set:password}}, pieter walkthrough pref) + core-theming sync on active-set change (thematiq).
3. 2.5 seed hook + 3.1 launchpad DemoSeedHook / zuiddrecht fragment (boards, beheer in launchpad-beheer, hanneke notice).
4. 3.4 rest: cast memberships pieter/marieke/sanne in dossiq-medewerkers/behandelaars/sales/klantcontact, core lang en; 3.3 dossiq packages lhs-matrix/besluitvorming.
5. 2.6 wizard form fields (nextcloud-vue CnSetupWizard example-set step: password, daily, hardening).
6. Task 4 proof on fresh NC 35.0.4; then Nextcloud-base YAML hand-back + workspace-demo PR retiring setup.sh.
Open design question Q1 (design.md) in COORDINATOR-QUEUE.

## 2026-12-23 ag-7 (run 2)
- 2.2 done on openregister#16826 (commit 379dbaa1): `{{set:password}}` only in appConfig values (`ExampleSetInstaller::configContext`, context key `setValues`; any other part quoting it is a gap -> refused). check() passes `ExampleSetInstallRequest::CHECK_PASSWORD` as stand-in (no bool flag: phpmd BooleanArgumentFlag). Install without run password -> gap -> refusal naming the key. Record: `ExampleSetConfigValue::KIND_SECRET` (value matches `{{set:password}}`) stores new='' + secret + fingerprint; lost/changedSince compare the fingerprint. ExampleSetAppConfigPasswordTest; ExampleSet suite 1677 OK; phpcs lib/Service/ExampleSet clean.
- 3.2 part 1: thematiq#3721 (DRAFT, branch feature/zuiddrecht-example-set): lib/Settings/example-sets/zuiddrecht.json (token_set, core_theming_follows_set=1, menu.showCreateRow/pinned/hidden, login_copy with {{set:password}}). Needs OR#16826 merged first (else the zuiddrecht install refuses on the unresolved placeholder).
- 3.2 part 2 (same thematiq branch): core theming catch-up: CoreThemingFollow records `core_theming_synced_set`; CoreThemingCatchUpJob (300 s, info.xml) applies the active set when it follows and differs; openspec change thematiq core-theming-catch-up. Design used existing key core_theming_follows_set instead of the design.md's `theming.sync_core` (design.md in OR still names theming.sync_core: update it).
- Not yet: pieter's thematiq apps_menu_walkthrough_seen_version pref (value = thematiq installed_version: needs a placeholder like {{app:thematiq.version}} or a thematiq rule), 2.5/3.1 launchpad, 3.4, 2.6 wizard fields, 4.x proof.
- Local test route: move the clone to /opt/nextcloud-35/apps-extra/<app> and run phpunit -c phpunit-unit-local.xml (OR); plain phpunit-unit.xml fails without OCP autoload.
- 2026-12-23T07:36:32Z ag-7 end: thematiq#3721 now holds fragment + catch-up job (head 417740e, draft). OR#16826 head deefb535 (2.2 + design/tasks naming core_theming_follows_set).
Next (in order): 1) pieter walkthrough pref: add an OR placeholder `{{app:<id>.version}}` (NAMED_KINDS 'app' -> context 'apps' from IAppManager in ExampleSetPrerequisites::context) and a userPreferences entry in thematiq's fragment (user {{cast:<pieter key>.uid}}, key apps_menu_walkthrough_seen_version); 2) 2.5 seed hook + 3.1 launchpad; 3) 3.4 cast memberships + core lang; 4) 2.6 wizard fields; 5) proof 4.x.

## 2026-12-23T07:56:44Z cc-7 (run 3)
- Pieter walkthrough pref done. OR#16826 e1017bdc: `{{app:<id>.version}}` (NAMED_KINDS 'app' -> context 'apps'), filled by new ExampleSetAppVersions (IAppManager getEnabledApps/getAppVersion), injected into ExampleSetPrerequisites as optional 5th ctor arg (kept out of ExampleSetInstance: phpmd ExcessiveClassComplexity there is already 66 on the branch). Delta spec requirement + tasks 3.2 ticked. ExampleSet suite 1868 OK.
- thematiq#3721 87cf027: zuiddrecht fragment gains userPreferences entry (user {{cast:pieter.uid}}, key apps_menu_walkthrough_seen_version, value {{app:thematiq.version}}).
- Note: OR tests run ~7 min for the ExampleSet filter in this sandbox (phpunit-unit-local.xml from /opt/nextcloud-35/apps-extra/openregister).
Next (in order): 2.5 seed hook + 3.1 launchpad; 3.4 cast memberships + core lang; 2.6 wizard fields (nc-vue); proof 4.x on fresh NC 35.0.4.

## 2026-12-23T08:45:46Z ag-7 (run 4)
- 2.5 done on OR#16826 (e19c10c6): fragment part `seed` {hook (OCA\ class), seed, options} shaped by ExampleSetSeedShape; ExampleSetSeedHooks resolves the hook from the container (duck-typed apply/revert), runs in AdminService::afterInstall AFTER the daily mark and BEFORE hardening (launchpad's seed puts beheer in group admin), passes the run password as option `password`, records non-empty results per set in OR app config `example_set_seed_<set>` (a refresh that created nothing records nothing), remove reverts newest first. An unusable hook is a refusal on check and install, before anything is written. Tests: ExampleSetSeedHookTest + 2 new ExampleSetAdminServiceTest cases, 28 OK; phpcs/phpmd clean (FragmentShape complexity kept at 49 by the separate ExampleSetSeedShape class).
- 3.1 done: launchpad#4621 (NON-draft, independent of OR#16826; OR ignores the fragment's seed part without #16826): DemoSeedHook (apply/revert/load/markSetUp), DemoLoadCommand loads through it (tests unchanged), lib/Settings/example-sets/zuiddrecht.json (seed zuiddrecht-boards, retireShowcases, hanneke's pref_dismissed-notices via hook option `preferences`). beheer->launchpad-beheer is already in the seed's groups. Openspec: launchpad change demo-seed-hook.
- Known gap: users that launchpad's seed creates get the run password only when created; a CHANGED run password does not reach existing launchpad-only users (hanneke, communicatie, beheer, nieuw, thomas, ...). setup.sh resets them all. Fix idea for 4.x: OR cast people for them, or the hook resets the seed's own users' passwords when options.password is set.
Next (in order):
1. 3.4: memberships of pieter, marieke, sanne in dossiq-medewerkers/behandelaars/sales/klantcontact + core lang en. CAREFUL: fragment `groups` members must be cast keys with a uid; pieter=key pieter, marieke=key mariekejansen, but setup.sh's `sanne` is launchpad's colleague uid `sanne` (OR cast key sanne is the resident sanne.devries). Option: add a cast person (e.g. key sannecollega, uid sanne, role employee) in OR's zuiddrecht.json so OR creates her with the run password before the seed; then fragment groups {group, displayName, members} in OR's fragment (pipelinq main is laptop-owned: avoid a pipelinq PR). core lang: check whether userPreferences can target app core (ExampleSetConfigShape::userPreference).
2. 2.6 wizard fields (nextcloud-vue CnSetupWizard example-set step: password, daily, hardening).
3. 4.x proof on fresh NC 35.0.4 (needs OR#16826 + thematiq#3721 + launchpad#4621 + dossiq#10294 together).
- Tip: the ~/st --depth 50 clone's fetch hung ("GitHub is still preparing the older history"); a fresh `git clone --filter=blob:none --single-branch --branch sig-pipeline/state` worked in seconds.
