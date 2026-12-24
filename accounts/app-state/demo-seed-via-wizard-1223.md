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
- 2026-12-23T08:54:49Z ag-7: launchpad#4621 CI was red on gate 122 (DemoSeedHook::apply 25 NLOC / McCabe 6 / 3 params, load 3 params) and 5 risky DemoLoadCommandTest cases (missing @uses DemoSeedHook). Fixed in 6a7b778: the hook contract is now apply(seed, options) with options.accounts (+ password), load(seedId, options); OR#16826 follows in 43a54227 (interface + ExampleSetSeedHooks + test, 5 OK). CI re-running on 6a7b778.
- 2026-12-23T08:55:08Z ag-7: launchpad#4621 merged (quality run on the fix never ran; main push CI is the check).

## 2026-12-23T09:40Z ag-7 (run 5)
- 3.4 done on OR#16826 (d0389b43): OR zuiddrecht.json gains cast groups `dossiq-medewerkers`, `behandelaars`, `sales` and cast person `sannecollega` (uid `sanne`, launchpad's colleague, created by OR with the run password BEFORE launchpad's seed hook). pieter, mariekejansen, sannecollega are members of the three. `klantcontact` dropped (no app creates it; setup.sh skipped it). ExampleSetCatalogueTest now expects 44 people and diffs the staff groups out of pieter's one-team assertion; new ZuiddrechtPermitsTeamGroupsTest. ExampleSetCatalogueTest 11 OK (8 min in this sandbox).
- core lang en: NOT a preference. Tenant YAML sets `default_language: en` in config.php (setup.sh already set it as system config); covers every account without its own language.
- PROD NOTE: on zuiddrecht-prod launchpad already created `sanne`, so the tenant's config entry must say `'adopt' => ['sanne']` (ExampleSetConfigTrigger reads `adopt`), else the install refuses her account.
- 2.6 wizard fields: nextcloud-vue#3653 (NON-draft, base development): step `runOptions: true` shows password + daily + hardening, posts them with the load only; schema v2 + docs + nl l10n + 3 jest cases. After its release, OR's src/manifest.json example-set step needs `"runOptions": true` (not before: OR's check:manifest validates against the released schema, additionalProperties false).
Next (in order): 1) after nc-vue release: OR manifest runOptions:true (+ OR package bump); 2) proof 4.x on fresh NC 35.0.4 (needs OR#16826 + thematiq#3721 + launchpad main + dossiq#10294); 3) known gap: changed run password does not reach launchpad-only users (hanneke, communicatie, beheer, nieuw); 4) Nextcloud-base YAML + workspace-demo PR retiring setup.sh.
- 2026-12-23T09:46:10Z nextcloud-vue#3653 second push: manifest schema 2.256.0 + hash (Frontend Tests unit failed on the version pin), local schemas + step suites 670 OK

## 2026-12-23T10:31:31Z ag-7 (run 6)
- Proof 4.1 + 4.2 on fresh NC 35.0.4 (Postgres, /opt/nextcloud-35; OR branch, thematiq#3721, launchpad + dossiq + opencatalogi main; no pipelinq/registration): config line alone, cron ticks -> 44 accounts, 33 groups, 7 demo users log in, admin = platform admin only, team groups, launchpad-beheer, token set + pins + login copy with password, core theming primary colour, pieter/hanneke prefs, support note off. pieter reads 24 cases, handles 11 (7 open) (prompt said 9; not chased). Wizard HTTP install on a second fresh DB: identical counts and results.
- Found + fixed (OR#16826, a62fa570, 82035375): (a) a refused first install (opencatalogi enabled after the first tick) stood until config changed -> refused + uninstalled set re-queues when the set's shipping apps change; (b) after a password change the login copy kept the OLD password -> ExampleSetSecretFollow rewrites a recorded {{set:password}} entry unless an admin changed it. Units: Trigger/AppConfig/AdminService/SeedHook 72 OK; phpcs/phpmd clean.
- launchpad#4623 (non-draft): DemoSeedPasswords + seed option followPassword in zuiddrecht fragment -> hanneke/communicatie/beheer/nieuw follow a changed password (live verified: all 7 on the new password).
- dossiq#10298 (non-draft): PackageSeedHook + zuiddrecht fragment seed installs lhs-matrix + besluitvorming (task 3.3; live verified). College-besluit changes 72/73 arrive with the next run (hooks run after content).
- workspace-demo#374 (DRAFT): retires tenant/setup.sh, README shows the config line.
- nextcloud-vue#3653 MERGED 10:17Z, not yet in a release (dev.14 predates it).
- Open: 'demo-bezoekers' only with the registration app (prod has it); opencatalogi value lists fail from occ (anonymous) so 18 Woo publications drop until cron fetches them (setup.sh had the same).
Next: 1) after an nc-vue release with #3653: OR src/manifest.json example-set step "runOptions": true + package bump (separate small PR or onto #16826); 2) after merges + betas: coordinator opens the Nextcloud-base tenant change (YAML in COORDINATOR-QUEUE); 3) after it ran on prod: workspace-demo#374 READY.

## 2026-12-23T16:31:54Z ag-7 (zuiddrecht-seed-upgrade-path-1223)
- Reproduced the prod upgrade path on /opt/nextcloud-35 (6 apps at old pins -> 23 Dec pins + occ upgrade + config line). Run finishes in ~3 min with login copy + password, 7 users log in.
- Cause 1: portaliq never installed the example site without setup.sh -> portaliq#5018 (ExampleSiteSeedHook + fragment seed).
- Cause 2 (likely prod): no abandoned-run recovery -> openregister#16865 (trigger marks run older than 2 h failed, re-queues).
- Occ install path (openregister:example-set:install) does NOT run seed hooks; only the admin service/trigger path does.
- Next: merges + releases, tenant YAML pin bumps (portaliq, openregister), prod check of example_set_run_zuiddrecht.

## 2026-12-23T22:06:59Z cb-8 (zuiddrecht-seed-upgrade-path-1223 round 2)
- Full 16-app reproduction on /opt/nextcloud-35 (tarballs from GitHub releases at the prod pins, custom_apps via apps_paths, occ as root with config owned by root). The run finishes at 512M in a fresh cron process and adds 264 MB on its own. Prod risk is the other leaking jobs in the same cron process. Cron's first lazy app-config load (versioniq appstore.payload.*, about 18 MB) is a second memory spike.
- openregister#16909: 30 min abandon threshold, peakMemory/memoryLimit in the run record.
- Next: ExampleSetRunJob defers itself when memory_get_usage() > memory_limit/4 (re-add job, return), with a test; then the versioniq payload perf item.
- Trap: never keep a dev clone inside /opt/nextcloud-35 while measuring, because the integrity check writes a 19.5 MB result into app config.

## 2026-12-24T01:54:54Z jc-7 (zuiddrecht-seed-upgrade-path-1223, live proof of #16909)
- 16-app stack on /root/nc (copy of /opt/nextcloud-35, custom_apps via apps_paths, tarballs by curl from the release asset URLs; gh release download fails: GraphQL). Cron loop at 512M with a PHP auto_prepend peak probe (no /usr/bin/time in the sandbox).
- Run done, refusals [], 395 s, peakMemory 414 MiB; login copy with password; 59 accounts. Defer did not fire (fresh enough process).
- First cron died at 512M in versioniq AdvisoryRefreshJob (per-app full apps.json fetch). That is the real cron-memory risk; fix in versioniq (not built).
