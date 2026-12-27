# Setting up an account's app lanes

Ruben, 5 December 2026. Each extra Claude account runs a share of the app lanes (see APP-LANE.md). A Claude Code session on that account, started from the web UI, does the setup once. After that the account's routines run on their own; every routine reads and writes this state branch (`sig-pipeline/state` of ConductionNL/openregister), which is how the accounts, the lanes and the coordinator talk to each other. No session-to-session messages are needed.

Your account letter (B, C or D) is in the message that started you. Your routine bodies are in `accounts/<letter>/`.

## Steps

1. Clone the state branch: `git clone -q --depth 1 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st`.
2. Load the routine tool: `ToolSearch` with `select:RemoteTrigger`. If there is no RemoteTrigger tool in this session, skip to "Without the routine tool" below.
3. `RemoteTrigger list`. This account still has OLD routines from earlier work. Disable every enabled routine with `RemoteTrigger update` and body `{"enabled": false}`. They are superseded by the app lanes; leaving them on makes two lanes do the same work.
4. Find this account's environment id: the `environment_id` of any routine in that list (`job_config.ccr.environment_id`). If the list is empty, use the default environment the `/schedule` skill names.
5. Skip every lane listed in `accounts/MOVED-TO-A.txt` (Ruben moved those to account A on 5 Dec; creating them again would run them twice). If nothing is left for your letter, still do steps 3 and 6, and say in the READY line that you are spare capacity. For every other `accounts/<letter>/*.json`: read it, replace `__ENV__` with that environment id, and `RemoteTrigger create` with it as the body. Note the trigger id it returns.
6. Append one line to `~/st/COORDINATOR-QUEUE.md`: `- <UTC time> account-<letter> READY: disabled <n> old routines; created <lane>=<trigger id>, ... [skip ci]`. Commit and push it: `git add COORDINATOR-QUEUE.md && git commit -m "account-<letter> ready [skip ci]"`, then push; if the push is refused, `git fetch origin sig-pipeline/state && git merge FETCH_HEAD`, keep both sides of any conflict in COORDINATOR-QUEUE.md (delete only the conflict markers), commit, push again.
7. Run each new routine once now (`RemoteTrigger run`) so the lanes start this hour, then end. Never touch zaakafhandelapp or Softwarecatalogus; never add Co-Authored-By or Signed-off-by.

## Without the routine tool

Tell Ruben, in your final message, to create each routine by hand at claude.ai/code/routines: for every `accounts/<letter>/<lane>.json`, a routine named as its `name`, schedule its `cron_expression` (hourly, UTC), model Opus, repositories as its `sources`, the Claude_Code_Remote connector, and the prompt from `accounts/<letter>/<lane>.prompt.txt`. Also ask him to switch off the old routines on this account. Then write the step 6 line with `created by hand` instead of trigger ids.
