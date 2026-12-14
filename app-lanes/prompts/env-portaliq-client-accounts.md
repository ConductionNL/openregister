# Lane env-portaliq-client-accounts (environments programme, priority 10, deploy blocker)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this lane (14 Dec 2026). Decide everything yourself, never ask; record decisions in your final message.

RULES: git identity "Ruben van der Linde" <ruben@conduction.nl> in every clone; NO Co-Authored-By, NO Signed-off-by; trailer "Assisted-by: ClaudeCode:<model>". Conventional commits. Full clone of ConductionNL/portaliq, base `main` (fetch with `git fetch origin +refs/heads/main:refs/remotes/origin/main`). Never rebase or force-push. Commit and push after every step. Procedures are configuration, code is generic. Copy: Conduction voice (no em-dashes, no Title Case, `je`).

## The defect (measured 14 Dec on the local conduction demo, portaliq main 0ab89169)
A client of Mijn Conduction (`fatima.elidrissi`, a Nextcloud user with e-mail f.elidrissi@zuiddrecht.example, no groups) signs in through the portal's password form. Nextcloud signs her in, then `GET /apps/portaliq/portal/api/session/nextcloud?portal=mijn-conduction` answers **403 `no_portal_account`**. `SessionController::accountOf` finds no account by subjectRef, and `NextcloudRegistrationDoor::admitResident` returns false because `lib/Settings/sites/mijn-conduction.json` (and `mijn-commonground.json`) name no `authentication.registration.residentGroup`/`businessGroup`. Even with a group, `NextcloudAccountProvisioner` writes the address UNVERIFIED, and `ClientContactLink::refresh` links only a VERIFIED address to the pipelinq contact, so the portal would show no tickets. Result: no client can use either client portal (spec REQ-NCL-003 behaves as written; the sites lack a way in).

## Task
Give the two client portals a working, safe way for a client to get a verified, linked portal account, and make the demo seed use it:
1. Read openspec/specs/portal-nextcloud-account-login, portal-identity-space, client-organisation-users and the archived business-audience-group change. Choose the path that keeps a client from claiming another organisation's contact (a Nextcloud user can change their own e-mail, so the user's own address is NOT proof). Preferred: staff provisions or invites the client (portalAccountAdmin provision/invite with verifiedEmail true and subjectRef = the Nextcloud uid), so the account exists before the first sign-in; add an occ command (generic, e.g. `portaliq:account:provision --portal <slug> --uid <uid> --audience client --verified-email`) if none exists, so seeds and operators can do it.
2. Spec delta (openspec change, validate with `npx --yes @fission-ai/openspec@latest validate --changes --strict`), code, unit tests for every changed method.
3. Open a second PR in ConductionNL/workspace-demo (base main): `demos/conduction/snapshot/seed.sh` provisions fatima.elidrissi and bram.koster on mijn-conduction and sanne.devries.nw on mijn-commonground with the new command, after the example set; bump `PORTALIQ_REF` in `demos/conduction/apps.env` to your merged-or-head commit (stacked on workspace-demo#319).
4. Verify: touched PHPUnit + phpcs on changed files; `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once if the toolchain is available (say so if not).

## Hand back
PRs to main (gh api repos/ConductionNL/<repo>/pulls ...), body with what changed, what you verified, decisions, an AI disclosure line. Append a MERGE PLEASE line for each PR to COORDINATOR-QUEUE.md (state branch, retry push loop). Final message: PR URLs, head SHAs, checks, decisions; say finished.
