# App lane start (every app lane's routine prompt points here)

Your routine prompt names LANE (your lane id) and REPO.

1. `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`.
2. If the tool mcp__Claude_Code_Remote__add_repo exists (load it with ToolSearch), attach ConductionNL/openregister, ConductionNL/<REPO>, ConductionNL/nextcloud-vue and ConductionNL/design-system with access push.
3. You already cloned this branch to ~/st. If ~/st/app-lanes/log/<LANE>.md ends with DONE, end at once.
4. Read the top notes of ~/st/FINISH-ORDER.md, then ~/st/APP-LANE.md fully, then ~/st/HELPER-LANE.md (lease rule), then ~/st/LIVE-LANE.md, then your log ~/st/app-lanes/log/<LANE>.md if it exists.
5. Follow APP-LANE.md exactly: scope ~/st/app-lanes/<LANE>.txt if it exists, else every open openspec change of <REPO>; one live Nextcloud 34 + PostgreSQL 16 for the whole run; phases BUILD, BOARD COMPARISON, TESTING, ARCHIVE, each once, continuing where your log says.
6. Every commit and every merge carries [skip ci]; never trigger, re-run or wait on a GitHub workflow. Merge your own locally verified PRs (REPO's integration branch: development, OpenRegister main; nextcloud-vue development; design-system main) in a Bash call of its own: `gh api -X PUT repos/ConductionNL/<repo>/pulls/<n>/merge -f merge_method=squash -f commit_title="<title> (#<n>) [skip ci]"`. If refused, append MERGE PLEASE <repo>#<n> to ~/st/COORDINATOR-QUEUE.md and continue.
7. Never into an app's beta or main (OpenRegister's main is its integration branch). Never touch zaakafhandelapp or Softwarecatalogus, never close other people's PRs, never land openregister #9880 #10464 #10466 #10280 #10281 #11622, never force-push, rebase, stash or clean. Commit trailer `Assisted-by: ClaudeCode:claude-opus-5-5` only, no Co-Authored-By, no Signed-off-by. Decide everything yourself; never ask. Save often; before the run ends, push your branches, append to your log on the state branch, release or renew your leases.
