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
