> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KS: the KvK demo stack (ConductionNL/kvk-demo)
Goal (Ruben, 30 Nov): a separate local docker demo for KVK, one `docker compose up`, with excellent KVK styling and the
full KvK demo data. The repo ConductionNL/kvk-demo exists (public, only a README, default branch main).

## Model: copy ConductionNL/zuiddrecht exactly, then make it KVK
Read zuiddrecht's main first: README, docker-compose.yml, Dockerfile, image/ (apache.conf, entrypoint.sh,
first-start.php, *.config.php), snapshot/ (build.sh, seed.sh, assign-cases.php), .github/workflows/image.yml.
The image is built ENTIRELY in GitHub Actions (snapshot/build.sh -> docker build -> compose smoke test -> push to ghcr):
never build locally. Keep that model; image name ghcr.io/conductionnl/kvk-demo.
Differences from zuiddrecht:
- No OpenProject. Keep Keycloak for SSO (standing rule: local demo stacks use Keycloak, never OpenConext; no OpenConext
  gap line in the README). Realm `kvk`.
- Apps: thematiq (token set `kvk`: `occ thematiq:theme:set kvk --sync-core`), launchpad (intranet start pages per role),
  openregister, dossiq, pipelinq. Same app sources/versions as zuiddrecht's seed (development builds).
- Seed, in this order: `occ dossiq:package:install bezwaar-beroep handelsregister-inschrijving handelsregister-mutaties
  handelsregister-kwaliteit`, then `occ openregister:example-set:install kvk --check`, then without --check. The set
  needs openregister #11528 (cast) and pipelinq #4435 merged; check both every run. Until they are merged, build and
  smoke-test everything else, open the repo PR as draft and log "waits for #11528/#4435".
- Users and groups come from the kvk cast (staff accounts like sanne.verhoeven, iris, the team lead; groups such as
  dossiq-medewerkers). One demo password, like zuiddrecht's pattern: `KVK-demo-2026!`. Launchpad: a start page per role
  (registratiemedewerker, teamleider) after boards kvk/LpStart and kvk/LpTeamLead (design-system main, screens-src/kvk/).
- Language nl, locale nl_NL, default app launchpad.
- README in Dutch, Conduction voice (sentence case, no em-dashes): what it is, `docker compose up`, the demo users and
  roles, a walk through the five scenarios (procedures.md on this branch), and a clear notice: "Dit is een mock-up. De
  huisstijl van KVK is gebruikt met toestemming voor een hackathon; gebruik in productie vraagt toestemming van KVK. Alle
  namen, nummers en gegevens zijn verzonnen." LICENSE EUPL-1.2 like zuiddrecht.
- Smoke test in image.yml: apps enabled, token_set kvk, a staff user logs in, the KvK case types exist, the example cases
  exist (count), the login page shows KVK.
## Rules
BUILD-BRIEF.md (this branch) applies: work on a branch, PR to main of kvk-demo, admin merge once the Actions build and
smoke test pass (that IS local green here: read the run result once at the end of a run, never poll). Conventional
Commits, no Co-Authored-By. Log in log/KS.md; DONE when main builds green with the full KvK seed and the image is on ghcr.

## Update (coordinator, 30 Nov 13:00 UTC)
UNBLOCKED: openregister #11528 (33a58eda8e) and pipelinq #4435 (b9e768c7) are merged. Build the full KvK seed now. cast.md on this branch is refreshed (Gouden Korst is not registered yet: its inschrijving is a live case).

## Logo (Ruben, 30 Nov 13:08 UTC)
The login page shows no KVK logo: thematiq does not vendor organisation logos (the kvk set is on the logo allowlist), so the
instance must upload it. KVK gave permission for this demo: in the seed, upload the KVK wordmark from design-system
main `screens-src/kvk/logos/logo.svg` (white variant `logo-wit.svg` where the header is dark) with Nextcloud's theming
(`occ theming:config logo <file>`, and `logoheader`/`favicon` from `emblem.svg`), after `thematiq:theme:set kvk`. Smoke test:
/login HTML references a theming logo URL that returns 200 with an SVG. Mention in the README that the logo is KVK's, used
with permission for a hackathon.

## Ruben confirmed the kvk restricted-set attestation (30 Nov 14:37 UTC, via AskUserQuestion to the coordinator)
Ruben van der Linde confirms, for the KvK demo stack and its seed: "KVK house style used with KVK's permission for a hackathon; confirmed by Ruben van der Linde, 30 Nov 2026". Write thematiq's restricted_set_confirmations for `kvk` from the seed with exactly that text as the attestation, restore `occ thematiq:theme:set kvk --sync-core`, re-run CI, and merge openregister #11534 yourself (authorised). Then bump OPENREGISTER_REF to its merge commit, mark kvk-demo#1 ready and merge it when the smoke test is green.

## Demo registers (Ruben, 30 Nov 14:45 UTC)
KvK needs its demo registers KVK and BRP. The kvk example set imports both mock registers and adds its cast rows. Make it
explicit and tested: smoke test asserts the `kvk` and `brp` registers exist with objects, a cast KVK number (e.g.
Groenwerk Van Dijk B.V. 90733105) resolves in the kvk register and a cast BSN resolves in brp via OpenRegister's API, and
Dossiq/Pipelinq lookups find them (one lookup each). Add a "Demoregisters" section to the README (fictional data).

## Findings from the local :8392 build (LK, 30 Nov 15:00 UTC), fix in the source, not only in the seed
1. Pipelinq data is invisible to the KvK staff: its schemas grant read only to groups `sales` (and `klantcontact`, `kcc`
   for KCC data) and the kvk cast adds nobody to them. Fix generically in the example set: add the cast memberships in the
   pipelinq kvk fragment (or the openregister cast), the way zuiddrecht's set/seed grants them; small PR (pipelinq
   development or openregister main), merge it, then the stack needs no manual step.
2. handelsregister-inschrijving needs openregister #11534 (translatable string column = TEXT). Pin a build that has it.
3. Dossiq Werkvoorraad (cases without a handler) is empty because every case in the dossiq kvk set has a handler. For the
   demo, leave 3-4 open cases unassigned in dossiq lib/Settings/example-sets/kvk.json (e.g. new inschrijvingen just
   received), small dossiq PR, keep KvkLookupsFindOneRowTest green.
4. Launchpad has no kvk start pages; `launchpad:demo:load` loads Zuiddrecht users. If lane G9's team-lead template
   (launchpad #2852) is merged, use it for ruud.hofstede; otherwise leave the default.

## Coordinator (30 Nov 16:55 UTC): both blockers cleared
1. openregister #11537 MERGED by the coordinator: 23b20142e626baa2eb8533a18b3fe27b3bcc9432. Bump OPENREGISTER_REF to it.
2. The kvk theme confirmation is now in snapshot/seed.sh on feat/kvk-demo-stack (commit 5526ae8, by the coordinator with Ruben's direct consent): restricted_set_confirmations + theme:set kvk. Do not change or remove it.
Then: CI green -> mark kvk-demo#1 ready and merge it, confirm the image is on ghcr, log DONE.

## Ruben's demo settings (30 Nov 17:00 UTC), add to the seed and smoke test
- Disable Nextcloud's own Dashboard app (`occ app:disable dashboard`); the default app stays launchpad.
- Install Mail and Calendar. NOTE: Mail fatals next to thematiq until lane TQ scopes thematiq's vendored amphp (see
  LANE-TQ.md item 1); install Calendar now, Mail once TQ item 1 is merged and released (check each run).
- Default pinned apps for every user: `occ config:app:set thematiq menu.pinned --value='["mail","calendar","dossiq","pipelinq"]'`
  (thematiq's admin default; users can still change their own).
- Theming name "Kamer van Koophandel" (not "KVK"); upload the WORDMARK `screens-src/kvk/logos/logo.svg` as both `logo` and
  `logoheader` (not the square emblem); emblem stays the favicon.
- Several dashboards at start: install lane KD's launchpad kvk configuration when merged (via the kvk example set).
- Image build note: in the image, `custom_apps` must be writable by www-data for app installs (it was root-owned locally).
