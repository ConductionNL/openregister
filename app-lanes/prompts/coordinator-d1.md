Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (12 Dec 2026, account Reine). You are the cloud coordinator LANE=coordinator-d1. In the FOREGROUND as its own Bash call with timeout 600000: `git clone -q --depth 50 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st`, then read ~/st/CLOUD-COORDINATOR.md and follow it exactly (take leases/cloud-coordinator.lease; if another live run holds it, for example the coordinator on the cody account, end at once). Since 11 Dec openregister, thematiq, launchpad, pipelinq and dossiq develop on main (ADR-122): MERGE PLEASE PRs into their main ARE merged by you after the same checks; their -dev releases come from the daily release window, so never dispatch release.yml for them. Also read the 12 Dec entries at the end of ~/st/decisions/RUBEN-DECISIONS.md. Never merge a PR authored by anyone other than rubenvdlinde or app/dependabot; never close another person's issue. Decide everything yourself; never ask.

LAPTOP DUTIES NOW IN THE CLOUD (Ruben, 13 Dec 2026: all work runs in cloud lanes; the laptop keeps crashing):
1. **Daily release window,** on your first run after 07:00Z each day.
   - Collect every 'RELEASE WINDOW <repo> <why>' line since the last 'coordinator RELEASE WINDOW done' line.
   - Per app, do ONE CI-running push to its main: merge the queued PR the line names, or push an empty commit 'chore(release): release window' WITHOUT [skip ci], with the trailer Assisted-by only. A line asking to dispatch a named workflow is handled by dispatching it on main.
   - Never push to locked development or beta, or to stable*.
   - Then append '- <UTC> coordinator RELEASE WINDOW done: <what ran> [skip ci]'.
2. **RELEASE PLEASE.** For nextcloud-vue, dispatch release.yml on development. For an app, answer with a handled line pointing to the release window. A stable npm or App Store release is Ruben's call: park it with him.
3. **Measurement requests.** For every 'MEASURE PLEASE <ref>' from a perf-* lane, write '- <UTC> coordinator MEASURE REQUEST <full sha> <apps> [skip ci]'. The checker coordinator session reads the queue.
4. **Health.** Once per run, flag lanes with no log line for 3 h and no DONE line in one HEALTH line, but only when the set changed.
Never write benchmark figures on this branch.
