# Setting up a worker account (one session per account, once)

Ruben opens a terminal, runs `CLAUDE_CONFIG_DIR=~/.claude-<short> claude`, logs in with `/login` as that account, and pastes:
"Set up this account as worker <short>: follow accounts/WORKER-SETUP.md on ConductionNL/openregister branch sig-pipeline/state."

The session then does (it MUST be interactive: creating a routine asks Ruben for approval, and no permission setting or headless run can give it; tested 13 Dec):
1. Clone the state branch (`git clone -q --depth 50 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st-<short>`), read accounts/ROSTER.md and find its row.
2. `RemoteTrigger list`: disable (`update enabled:false`) every enabled routine that is not `pool <short>-*`. Record id, schedule and name under a `## <short>` heading in accounts/HALT-2026-12-13.md.
3. Environment: use the environment_id those routines used, or the one in ROSTER.md. If there is none, stop and ask Ruben to create a cloud environment at claude.ai/code first.
4. Create 8 routines: n = 1..6 are Sonnet workers (model claude-sonnet-5-5, `MODEL=sonnet` in the prompt), n = 7..8 are Opus workers (model claude-opus-5-5, `MODEL=opus`). Create, at most 4 per minute (creation is rate limited): name `pool <short>-<n>`, cron `<m> * * * *` with m = (7*n + 3*<row number in ROSTER>) mod 60, sources ConductionNL/openregister, .github, nextcloud-vue, hydra, design-system, workspace-demo, jira-migration and the 19 other fleet apps (opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq) and the fork ConductionNL/tables (the Tables prototype stories, kind:tables; 30 Dec 2026: accounts without it handed those stories back unbuilt) so the worker can take any lane (cb and cc had only openregister and .github and idled on other repos), allowed tools Bash Read Write Edit Glob Grep, mcp_connections [{connector_uuid bf7c680d-5fdc-5ef4-b4a0-abadb619bf0a, name Claude_Code_Remote, url https://api.anthropic.com/v1/code/mcp/meta}], prompt:
   "Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (13 Dec 2026). You are pool worker WORKER=<short>-<n> MODEL=<sonnet|opus> on account <short>. In the FOREGROUND as its own Bash call with timeout 600000: `git clone -q --depth 50 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st`, then cd ~/st, read accounts/WORKER.md and follow it exactly. Decide everything yourself; never ask."
5. `RemoteTrigger run` on `pool <short>-1`; a few minutes later `get_run_log` must show the clone and a heartbeat push. Fix and retry if not.
6. Fill the environment and set status `active` in the ROSTER row, push (fetch/merge/push), and tell Ruben the 8 routine ids. Then the session can be closed.

## Before the setup: the account's cloud environment (Ruben, at claude.ai/code)
- Network access: Full.
- Setup script: the single line `curl -fsSL https://raw.githubusercontent.com/ConductionNL/.github/main/scripts/cloud-env/setup.sh | bash` (Ruben, 17 Dec: link the central script, never paste a copy that goes stale), formerly: paste `accounts/ENV-INSTALL.sh` (PHP 8.3, MariaDB/Postgres, nginx, Redis, Nextcloud 35 at /opt/nextcloud-35, Playwright Chromium, gitleaks). Without it workers cannot run a Nextcloud or browser tests.
- Optional: `COMPOSER_AUTH` with a read-only GitHub token (see WORKER.md, composer section).
