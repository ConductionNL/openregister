# Lane portal-intern-client-1222: a setup script for the client "Conduction intern" on cloud

Repo: ConductionNL/workspace-demo (or portaliq `scripts/`, whichever already holds the HTTP seed: workspace-demo `demos/conduction/portal-seed/seed.php` talks to an instance over HTTP). Base `main`. One PR, ready as soon as green.

## Goal (Ruben, 22 Dec 2026)
On cloud.conduction.nl, an internal client so Conduction can test Mijn Conduction itself and book internal projects:
- client (pipelinq organisation/client) **Conduction intern**;
- its people, each with a portal account on mijn.conduction.nl that signs in with their EXISTING cloud login: Nextcloud users `ruben`, `robert`, `remco`, `remko`, `thijn`, `marleen` (all exist on cloud);
- **Remco** is the Conduction support contact (behandelaar / aanspreekpunt) for this client;
- the **Zuiddrecht** environment (the demo municipality platform, see stackiq clientEnvironments) is assigned to this client, so Overzicht shows its apps, versions and uptime as designed.

## What to build
An idempotent script (dry-run by default, `--apply` to write) that uses ONLY the instance's HTTP APIs (OpenRegister objects API, portaliq/pipelinq/stackiq APIs) with an admin app password from an env var, finds-or-creates each object by a stable key, links them the way portaliq's own provisioning does (read portaliq: how a portalAccount links a Nextcloud user and a client: identityRef/identityType/subjectRef/claims/organisation; how pipelinq clients and contacts link; how stackiq assigns a clientEnvironment), and prints what it created, found or would change. It must not touch any other client's objects, never delete, and never send mail. Include a `--verify` mode that signs nothing in but reads back: each of the six accounts resolves to Conduction intern, Remco is its support contact, Zuiddrecht environment belongs to it.

Do not run it against cloud yourself. Test it against a local NC 35 stack with the same apps. Write `READY <pr>` plus the exact command line in `accounts/lastrun/portal-intern-client-1222`; the laptop coordinator runs it on cloud.

## Rules
No credentials in the repo or the PR. No AI trailers. Never rebase a pushed branch. Kill processes by PID only.
