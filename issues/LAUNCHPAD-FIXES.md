# Launchpad issue fixes (Ruben, 8 Dec 2026)

> **Rule (Ruben, 10 Dec): `Fixes #n` only for issues opened by rubenvdlinde. For anyone else's issue write `Refs #n` and comment when the fix lands; the author closes it. See APP-LANE.md.**


Ruben asked to check launchpad's open issues and fix what needs fixing. Triage of every open issue against development 98e7ad5: `issues/launchpad-triage.md` (FIX table has file, approach and size per issue). 78 issues are already closed (fixed, duplicate, bot). This file is the work list.

Rules: one batch = one PR into launchpad development, [skip ci], merged by the lane after local checks (APP-LANE.md). Reference the issues in the PR body as `Fixes #n` so they close on merge. Lease the batch first: `leases/lp-issues-<batch>.lease`. Do not touch thematiq (Thijn's open PRs cover it).

Ruben's decisions (8 Dec): #3777 drop the Markdown widget, migrate existing Markdown widgets to Text in Markdown mode; #3739 Pie chart gets an 'Other' slice; #3476/#3475 one setup wizard on CnSetupWizard (manifest-driven, one completion flag), finished stays final in the UI, add `occ launchpad:setup:reset`; #3473 permission grid shows only groups that have a rule plus an 'Add group' picker; #3445 Nextcloud admins and Dashboard Admins edit the start page in place, others see a neutral description; #97 non-admins get their own groups from a non-admin endpoint.

Batches (do 1 and 2 first):
1. #3731 Status report always fails: ObjectRows.php:47 / StatusReportStore.php:57 resolve an unregistered ObjectServiceInterface; use the concrete ObjectService like EmbedObjectStore.php:86 (S).
2. Views.vue dashboard lifecycle: #3478 (can write your own widgets onto Today), #3481, #3482 (live check), #3479.
3. Default widget sizes (useGridManager.js): #3747, #3734, #3743.
4. Picker cards: #3483, #3484, #3485 + #3733 (requiresApp / unavailable), #3488; #3784 with PG's miniature task.
5. KIT (nextcloud-vue first; owner widget-kit-1/2, see WIDGET-KIT.md): #3782, #3497, #3500, #3480, then #3499 (needs a spec, L).
6. Register/schema/id pickers: #3789, #3736, #3467.
7. My cases: #3786, #3787.
8. Search widget: #3774, #3773, #3772.
9. Empty states: #3761, #3758, #3788, #3737.
10. Chart forms: #3738, #3735, #3739 (decided: Other slice).
11. Weather: #3790, #3775.
12. Set up widget forms: #3776, #3760, #3759, #3751, #3746, #3745, #3744.
13. Dashboard settings: #3491, #3492, #3493, #3495, #3494, #3490.
14. WidgetWrapper and TileEditor: #3496, #3498, #3486, #3487.
15. Admin tour and tabs: #3455, #3456, #3457, #3463.
16. Admin setup wizard: #3458, #3459, #3460, #3461 with #3475/#3476 (decided) and #3473 (decided).
17. Small admin fixes: #3466, #3468, #3469, #3470, #3471, #3472, #3464, #3465.
18. Start page seeds: #3439, #3441 + repair step; #3445 (decided).
19. Small start page fixes: #3442, #3440, #3438, #3444, #3750, #3757; live check #3437, #3436.
20. Singles: #3755 Notepad shares one note (M), #3748, #3749, #3732 (live check), #323, #97 (decided), #3777 (decided).
21. #3474 'LaunchPad' -> 'Launchpad' (~52 strings): land alone, last.
22. Spec hygiene #112 #102 #101 #94; leftovers #88 #680, connections.json:43,51 'with occ'; #1748 after .github#952.
Not a feature batch: #13 (1,971 stale @spec paths) goes to the debt sweep; #64 #48 #5 stay open (partly done).
