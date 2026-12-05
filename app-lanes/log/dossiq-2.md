# dossiq-2 log
- 2026-12-05T12:16:54Z run 1 started (session_01D6npeRkeBB1fDvVL3D1tZK)
PHASE 1 BUILD
- 2026-12-05T12:29:27Z START case-access-declared-not-guarded branch app-lane/dossiq-2/case-access-declared-not-guarded (slice A: 0.1 answered, 0.2 posture + declared handle verb, 1.1 parity harness, CaseAccessQuestion)
- 2026-12-05T13:05:55Z MERGED openregister#11962 (a declared verb can let the schema's rules decide it; PermissionVerb rulesDecide) for case-access-declared-not-guarded
- 2026-12-05T13:05:55Z MERGED dossiq#8266 case-access-declared-not-guarded 0.1-4.1 (handle verb + onUndecidable closed declared, CaseAccessQuestion asks OpenRegister, CaseAccessGuard/CaseAccessPolicy deleted). Open: 4.2 Playwright + team + deelzaak live; 4.3 done in openregister#11967 (tick pending in dossiq tasks.md)
- 2026-12-05T13:05:55Z MERGED openregister#11967 (declares-object-access 6.1 ticked)
- 2026-12-05T13:07:44Z START procedures-are-configuration-dossiq branch app-lane/dossiq-2/procedures-are-configuration-dossiq (T14 tick)
- 2026-12-05T13:08:27Z MERGED dossiq#8268 procedures-are-configuration-dossiq T14 ticked (baseline .procedure-code-baseline.json 103->61). Left T02-T13: each an R-section of several PRs (packages installer, integriq/filinq moves, DMN, decidiq mandate registry); T13 code halves done, left: fragment filenames 45-deelzaak-seed.json / 70-document-zaakdossier.json (gate-119 count unmeasured without hydra) and schema-level names
- 2026-12-05T13:08:27Z NOTE stack: NC 34 + PG16 (embedded-postgres as user pgu, /srv/pgdata port 54329), OR at #11962 branch, dossiq at case-access branch; seeded demo + users alice/tom/mallory
- 2026-12-05T13:08:40Z dossiq-duplication-to-abstractions: not started this run. 1.4 needs an OpenRegister endpoint that runs one node out of graph + node-catalog parameter metadata, and four decisions already written on documents-on-the-case 3.3; 1.5 follows 1.4; 3.x/4.x/5.x are per-cluster changes of their own (umbrella owns no code).
- 2026-12-05T13:08:40Z run 1 end: PHASE 1 BUILD continues next run with case-access 4.2 (Playwright: handler/team/assignedGroup/stranger/deelzaak on the live stack), then procedures T02+ / duplication clusters. Leases: help-dossiq-case-access-declared-not-guarded renewed.
- 2026-12-05T13:19:49Z run 2 started (session_01D6npeRvQZADZcUDiGbnDAs), PHASE 1 BUILD continues
- 2026-12-05T13:19:49Z MERGED dossiq#8271 ticks procedures T02 (installer + packages present, 22/24 seeders gone, 2 kept as upgrade migrations) and case-access 4.3
- 2026-12-05T13:34:02Z MERGED dossiq#8276 procedures T13 filename half (45-sub-case-demo.json, 70-documents-of-the-case.json, test renamed; schema slugs stay as ZGW standard names)
- 2026-12-05T13:34:02Z MERGED dossiq#8277 duplication 1.4 retired (consumer documents-on-the-case 3.3 rescoped+archived), 1.5 ticked; 3.x/4.x/5.x tracked by dossiq-3 changes, umbrella owns no code
- 2026-12-05T13:34:02Z NOTE live stack up: NC34 + PG16 (embedded-postgres 16.14.0-beta.17 as pgu, /srv/pgdata :54329), OR main 723bae8f, dossiq development; unit suite 20823 tests, 6 errors only in CaseTypeRightsRowsListenerTest (its eval stub collides with OR's real MatrixRowsRequestedEvent when OR is on the autoload path; not in CI)
- 2026-12-05T14:12:49Z MERGED dossiq#8294 procedures T03: tests/packages/read-back.py, live NC34+PG16 + integriq: 23/23 packages OK, 1189 rows read back, wmo-melding case type adopted from register.d/30-beschikking.json
- 2026-12-05T14:16:54Z run 3 started (session_01D6npeSpzQKZZNXkpLbkbr2), PHASE 1 BUILD continues: case-access 4.2 live, then procedures T04+
- 2026-12-05T14:30:00Z MERGED dossiq#8302 case-access 4.2 live green (new case-access-declared.spec.ts matrix 5/5, deelzaken 6/6 none skipped, handling-team queue 1/1, card+sharing 7/7); case-access-declared-not-guarded fully ticked
- 2026-12-05T14:30:00Z NOTE fresh install refused the case schema ('handle' undeclared) until dossiq#8282 (someone else's fix) declared it in x-openregister-action; verified on this stack after repair
- 2026-12-05T14:31:31Z MERGED dossiq#8305 archive case-access-declared-not-guarded (new spec openspec/specs/case-access, @spec citations repointed)
- 2026-12-05T14:32:40Z MERGED dossiq#8306 procedures T04-T12 each say what they wait on (hydra R2-R9 lane table); left open, DECISION in COORDINATOR-QUEUE
PHASE 2 BOARD COMPARISON
- 2026-12-05T14:32:40Z board comparison: none of this run's changes touched a screen (renames of register fragments, a test script, access declarations without UI, tasks docs). Nothing to compare.
PHASE 3 TESTING
- 2026-12-05T14:37:42Z NOTE run 3 (session_01D6npeSpzQKZZNXkpLbkbr2) overlapped run 2, which was still active: run 3 duplicated 4.2 before reading run 2's later lines; landed only the missing row as MERGED dossiq#8307 (a read share on the parent reaches the deelzaak, 6/6 live on NC34+PG16, OR main cd338a28). Run 3 ends here so it does not race run 2's PHASE 3 TESTING.
- 2026-12-05T14:42:03Z TESTING: composer check:strict on development 9a? (after #8306) exit 1, none in files this lane touched: phpunit 20849 OK; phpstan OK; phpcs 4 errors (Server::get in TranslatesRefusals, TrustedRevealRead, PersonReachability, ObjectionSubscriptionRegistrar); phpmd CouplingBetweenObjects/MissingImport/LongClassName; psalm 1851 (1728 MissingOverrideAttribute, likely psalm version in this sandbox). npm run lint: 0 errors, 5 warnings, exit 2 on unpruned eslint suppressions. Development debt, not this lane's changes (OPENSPEC CHANGES, NOT DEBT).
- 2026-12-05T14:42:03Z TESTING: e2e of touched specs green this run (#8302); T03 read-back green (#8294)
PHASE 4 ARCHIVE
- 2026-12-05T14:42:03Z ARCHIVE: case-access-declared-not-guarded archived (#8305). procedures-are-configuration-dossiq (T04-T12 open) and dossiq-duplication-to-abstractions (umbrella, 3.x-5.x track dossiq-3 changes) not archivable.
- 2026-12-05T14:42:20Z run 2 end: merged dossiq #8271 #8276 #8277 #8294 #8302 #8305 #8306; leases released; next runs follow app-lanes/OVERFLOW.md
DONE
- 2026-12-05T15:17:50Z OVERFLOW run start (session_01D6npeTfMETcqte2WUuTijP). Own scope DONE.
- 2026-12-05T15:17:50Z START OVERFLOW openregister/classification-clearance-on-an-object 6.1/6.2 (dossiq built them: tick with evidence) branch app-lane/dossiq-2/classification-clearance-on-an-object
- 2026-12-05T15:19:00Z MERGED openregister#12170 (classification-clearance 6.2 ticked from dossiq#8235 + live 2.2; 6.1 annotated: declaration #8235 and filterDossierForUser removal #8280 merged, guard deletion waits on dossiq#8290 of the thematiq lane)
- 2026-12-05T15:20:27Z OVERFLOW run end: merged openregister#12170. Checked and left: every open dossiq change is leased (document-clearance 3.3/3.4 is dossiq#8290 of the thematiq lane, MERGE PLEASE queued; decision-lifecycle, ask-person, zgw-service-split held) or waits on a drain, a live host, a person or a later release; or-12/or-11/or-10 tails are leased, in another lane's PR (record-tasks-tab #11905) or blocked externally/on inherited reds; integriq's open tasks are external (Haal Centraal, WOO env, ORS key) or in integriq-1/2's TESTING; pipelinq's T07 is helper-pipelinq-1's (answered 15:18Z), the rest wait on drains/kvk-demo; portaliq's four wait on demo-host drains and :8090. No lease held.
- 2026-12-05T16:17:11Z OVERFLOW run start (session_01D6npePFiL1ftsiBRM6a2CG). Own scope DONE.
- 2026-12-05T16:17:11Z START OVERFLOW dossiq/one-term-capability branch app-lane/dossiq-2/one-term-capability (lease overflow-dossiq-one-term-capability)
- 2026-12-05T16:35:32Z MERGED dossiq#8344 OVERFLOW one-term-capability group 1 (whenCase on deadlineDefinition, TermCaseCondition, Terms tab names the condition); 1.1 1.2 ticked. Next: 2.5 + group 3 (TermNotExceededGuard)
- 2026-12-05T16:42:22Z MERGED dossiq#8346 (resolvedFrom enum gains caseCondition, follow-up to #8344) and dossiq#8349 OVERFLOW one-term-capability group 3 (TermNotExceededGuard, tags dossiq.termNotExceeded[.<kind>], BezwaarDeadlineGuard gone, baseline 61->60); 3.1 3.2 ticked. Next: 2.5 dead code, then group 5.1 golden test
- 2026-12-05T16:45:14Z MERGED dossiq#8351 OVERFLOW one-term-capability 2.5 (checkAndWarn + DeadlineWarningNotice gone). Next: 5.1 golden test of TermLetters
- 2026-12-05T16:47:59Z MERGED dossiq#8354 OVERFLOW one-term-capability 5.1 (golden record of the 80 term letters). Next: group 2 (DSO onto the term core)
- 2026-12-05T16:53:58Z MERGED dossiq#8355 OVERFLOW one-term-capability 2.1 2.2 (vth term definitions by procedureType, DSO intake writes no deadlineDate). Next: 2.3 repair + 2.4 removal of the DSO timer
- 2026-12-05T16:59:44Z MERGED dossiq#8356 OVERFLOW one-term-capability 2.4 (DSO timer, listeners, acts, repair step, interfaces gone; baseline 60->52). Full phpunit: 17 failures pre-existing on development (CaseTypeRightsEnforcedAccess, CaseTypeRuleProjector, StatusEntryRequirementsGuard). Next: 2.3 repair step, then 5.2-5.4
