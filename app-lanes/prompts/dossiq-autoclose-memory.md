# Lane dossiq-autoclose-memory: AutoCloseOnSilenceJob must not scan every case when nothing opts in (21 Dec 2026)

ConductionNL/dossiq, branch from the working branch named in ConductionNL/.github `fleet-apps.json` (`main-branch`). Follow the repo's CLAUDE.md verification order. No AI trailers in commits or PR bodies. Open a PR; do not merge.

## Found on the local :8080 during the Jira/GitHub sync (about 19,700 cases)
- `OCA\Dossiq\BackgroundJob\AutoCloseOnSilenceJob` held Nextcloud's cron for over 4.5 hours at 2.6 GB RSS, scanning every case.
- Auto-close is off until a case type opts in, and no case type had opted in. The job wrote nothing.
- It took half the container's memory, and it is a likely contributor to two Docker Desktop engine outages that evening.
- The coordinator stopped the cron process by PID.

## Fix
1. When no case type opts in to auto-close, the job returns at once. That costs one cheap query for the opted-in case types, never a scan of cases.
2. When case types do opt in, query only cases of those types that can be closed: in an open state, with a silence older than the threshold. Query in bounded batches, by id or cursor, never loading all cases into memory.
3. A time and batch budget per run, so one run never holds cron for hours; continue in the next run.
4. Tests:
   - no opted-in type, so no case query;
   - an opted-in type, so only its eligible cases;
   - memory bounded on a large synthetic set (for example by asserting batched calls);
   - the budget honoured.
5. Check the other dossiq background jobs for the same full-scan pattern, and list what you find in the PR body.

When the PR is open and locally green, create `accounts/done/dossiq-autoclose-memory` and say finished.
