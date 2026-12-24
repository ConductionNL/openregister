# Lane demos-launchpad-mail-usecases-1218: every demo on Launchpad, Office EU with Mail and Pipelinq, a use-cases folder

Repository: ConductionNL/workspace-demo (PUBLIC), base `main`. One PR per numbered part, or one PR for all of it if the diff stays under ~600 lines. Merge on local green per accounts/WORKER.md. Write `Refs #n`, never `Closes`.

Ruben, 18 Dec 2026, verbatim: "all envornoments should use launchpad and not have dashbaor active", "the offce env should also have mail", "the iffice eu demo should also contain pipelinq", "the demo's (inclduing office eu) should be part of the demo workspace setup", "our demo repository should contain a use cases folder where we hold the brands as markdowns with thier use cases (users passwords etc)".

The coordinator already did this by hand on the laptop demos and on cloud.conduction.nl (Dashboard disabled, Launchpad the start app). This lane makes it permanent in the images and seeds, so a fresh `./demo up <setup>` gets it.

## 1. Launchpad, never Dashboard, in every demo

For every folder under `demos/` (business, conduction, education, frankendesk, kvk, ministry, northwind, officeeu, woo, zuiddrecht):
- the seed enables `launchpad`, sets `occ config:system:set defaultapp --value=launchpad` and runs `occ app:disable dashboard`;
- `demos/conduction/snapshot/seed.sh` line 18 lists `dashboard` in `demo_apps`: remove it;
- `demos/officeeu/snapshot/seed.sh` (around line 190) only enables Launchpad when the officeeu-boards seed exists and otherwise leaves Files as the start app. Launchpad is ALWAYS the start app; the board seed is only loaded when present;
- each `smoke.sh` checks `defaultapp` = launchpad and that `dashboard` is NOT enabled (officeeu's smoke now accepts `files|launchpad`: make it launchpad only);
- if thematiq's `menu.pinned` is set by a seed, it names `launchpad`, never `dashboard`;
- README walkthroughs saying "The dashboard opens" (e.g. `demos/conduction/README.md` line 25) say Launchpad.

## 2. Office EU carries Mail and Pipelinq

- `demos/officeeu/apps.env` APPS adds `openregister pipelinq` (Mail and Launchpad are already listed, but the seed never enables Mail: enable it).
- The seed enables openregister, pipelinq and mail, and gives the Office EU users (youssef.achahbar, lena.bakker, anouk.peeters, and the rest the seed makes) a working mailbox the way `demos/conduction` does. Copy the conduction demo's mail approach; do not invent a second one.
- Seed a small, plausible Pipelinq data set for Office EU's business story (customers and requests for the Lindt office). Names are fictional, use `.example` mail domains.
- thematiq `menu.pinned` for officeeu: `["launchpad","files","office","calendar","mail","pipelinq"]`.
- Smoke checks for mail and pipelinq being enabled.

## 3. Every demo is a setup

`setups.tsv` holds municipality, ministry, education, public-body, business, woo, northwind, conduction and officeeu. Check that every folder under `demos/` either has a row or is deliberately left out (frankendesk: find out what it is; if it is a live demo, add a row; if it is retired, say so in the PR body and leave it). `./demo up officeeu` must work from a clean checkout, and the README's setup table lists every row.

## 4. A use-cases folder, one markdown per brand

New folder `use-cases/` at the repository root, with `use-cases/README.md` as the index and one file per setup (`use-cases/<setup>.md`: conduction.md, officeeu.md, municipality.md, ...). Each file holds:
- the organisation and style, and the command to start it (`./demo up <setup>`), port and URL;
- **the accounts**: a table with user id, display name, e-mail, role, groups, password, what the account is for. Take them from the seed scripts, not from memory, and run `./demo up <setup>` plus a login for at least conduction and officeeu to prove the table is right;
- **the use cases**: per persona, the story the demo tells as numbered steps (move the existing walkthroughs from `demos/<folder>/README.md` here and link back, so there is one home);
- portals (portaliq) with their sign-in path, where the setup has them (conduction: mijn-conduction, mijn-commonground).

Password rule, because the repository is public: ONLY the demo passwords the seeds set (e.g. `Conduction-demo-2026!`, `OfficeEU-demo-2026!`, already public in `.github/compdiff/*.env`). Never a cloud.conduction.nl account, never an admin password of a hosted environment, never a token. Note at the top of `use-cases/README.md` that these are local demo accounts only. gitleaks must pass; if it flags a demo password, allowlist that exact value in `.gitleaks.toml` with a comment, do not weaken the rule.

Copy follows the writing skill (no em-dashes, no Title Case headings).

## Verify

- `./demo up conduction` and `./demo up officeeu` from a clean state: `./demo check <setup>` green, smoke green, the root URL lands on Launchpad, `/apps/dashboard/` is not available, Mail and Pipelinq open in officeeu.
- Report each check's result in the PR body.

## Hand back

`READY workspace-demo#<pr> demos-launchpad-mail-usecases-1218 <one line>` in COORDINATOR-QUEUE.md. Any question: `QUESTION demos-launchpad-mail-usecases-1218 ...`, then carry on with your best call. Kill processes by PID only.

## Deadline and release (added 18 Dec, 07:10Z)

Ruben shares the demo repository at 13:00 CET today. READY by 10:30Z, priority 0. Order if time runs short: part 4 (use-cases/officeeu.md and use-cases/conduction.md first, then the rest), part 1, part 2, part 3.

- thematiq 1.3.0-beta.10 is released with the Office EU workplace set (#3565; beta.9 got no package, see thematiq#3574). Pin the demos that carry thematiq to it (wherever `apps.env` names a thematiq version) and rebuild the officeeu image with it.
- Fold in workspace-demo#344's open stdin bug if that PR is not merged yet: `dc exec` inside a `while read` loop swallows the remaining rows; give every `dc exec` and `run.sh` call inside such a loop `< /dev/null`.
- The README's first screen points to `use-cases/` so a reader who gets the link knows where to start.
