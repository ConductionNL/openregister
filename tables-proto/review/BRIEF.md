# Re-review of the Tables prototype with the Conduction review skill: brief for pool workers

Ruben van der Linde decided on 1 January 2027 to re-review the Tables "App builder" prototype code with the
Conduction review skill (`review-pr` in ConductionNL/hydra), because the prototype pull requests were merged on green
tests only. You review one chunk, named in your story. Analysis only: you write one findings file and change no code.

**Before you start:** your session must have the `Skill` tool and a current `review-pr` skill (your start heartbeat
says `reviewskill:yes`). If not, do not review: say so on the story, remove `status:claimed` and stop.

## What you review

- Repository: the fork ConductionNL/tables, in your own clone. Do not push anything to it.
- Head: commit `8b1031950` (branch `proto/review-2027-01-01`). Base: `origin/proto/base`.
- Your chunk: the files listed in `tables-proto/review/chunks/<chunk>.files` on branch `sig-pipeline/state` of
  ConductionNL/openregister. Each changed file of the prototype is reviewed once, by the chunk that lists it. The
  chunk is named after the upstream issue nextcloud/tables#<n> it belongs to first; a file may also carry hunks of
  later issues, and you review the whole diff of the file (`git diff origin/proto/base 8b1031950 -- <files>`). The
  issue text (the spec) is in `tables-proto/issues/<n>.md` on the state branch.
- Read callers and neighbours where a finding depends on them; do not review files outside your list.

## The skill

Use the `review-pr` skill of ConductionNL/hydra (`.claude/skills/review-pr/`), from a fresh clone or your session's current copy.
Read `SKILL.md` and, in full, `references/review-checklist.md`, `references/analysis-brief.md`,
`references/constructor-safety-checks.md`, `references/content-type-guides.md`, `references/finding-presentation.md`,
`references/verify-subagent-claims.md` and `references/guardrails.md`. Follow the skill non-interactively, by the
headings below (the skill renumbers its steps, so go by heading):

- "Classify PR Sensitivity" and "Recommend and Confirm Strictness Mode": decide yourself, do not ask; say which mode
  you used and why. Anything touching authentication, permissions, sharing, public routes or file access is sensitive.
- "Stage the Diff": your diff is `git diff origin/proto/base 8b1031950 -- <your files>`; keep it outside the repository tree.
- "Detect Content-Type Patterns and Stage Authoring Guides", "Deep Analysis", "Verify Subagent Load-Bearing Claims":
  do these yourself, in this one agent. Do NOT start sub-agents.
- "Present Findings in Chat": present them in your findings file instead, in the skill's finding format.
- SKIP everything that asks the user a question, fetches or posts to a pull request, posts inline comments, submits
  a formal review, resolves threads, offers local testing, clones, or records the run. Post nothing anywhere: no
  GitHub comment, no issue, no review.
- "Run Mechanical Gates Against PR Diff": the hydra gates are written for Conduction apps. Tables is a Nextcloud app
  that goes upstream to nextcloud/tables, so where a Conduction rule and the Nextcloud rules disagree (licence is
  AGPL-3.0-or-later with SPDX headers in the Nextcloud form, not EUPL; Nextcloud coding style; OCS controllers and
  attributes; no OpenRegister), the Nextcloud rule wins and it is not a finding. Apply the checks of the gates by
  reading where they make sense for this code (auth attributes on routes, permission checks before the operation,
  no debug helpers, no stubs, orphaned checks, input validation, unsafe null-on-throw auth resolvers, modal
  isolation, NcSelect labels, no hardcoded colours, translatable strings, tests for changed logic). 

Also check against the upstream contribution rules the code must meet: permission and access-control checks run
before the operation they guard, never only in the UI; user-facing features are wired in every context where the
component is used; existing helpers are reused instead of re-implemented; comments describe the code, not the
process; no dead code; every changed code segment has unit tests.

## Output

Write your result to `tables-proto/review/findings/<chunk>.md` on branch `sig-pipeline/state` of
ConductionNL/openregister (contents API: read the sha, write with the sha, retry on a conflict):

1. Head: chunk, base and head commit, strictness mode, number of files and changed lines, and a verdict in the
   skill's words (approve, approve with comments, or changes requested).
2. "Read" and "Not read": every file of the chunk under one of the two, with how far you read it (whole diff, whole
   file, part). State only what you opened. A file you could not finish goes under "Not read" with the reason.
3. Findings, most severe first, in the skill's format. Each has: severity as the skill defines it, `path:line` at
   commit 8b1031950, the upstream issue it belongs to, what is wrong in one or two sentences, a concrete failure
   scenario (input or state, and the wrong result), and the fix you suggest. Verify each finding against the code
   at the head commit before you write it down, and say how you verified it. Leave out style nits a linter catches.
4. **Possible security problems never go in that file, in the story or anywhere public.** The state branch and the
   story repository are public. File them as one issue in the private repository ConductionNL/hydra, title
   "Tables review <chunk>: security findings", and write in the public file only "n security findings filed
   privately in hydra#<number>".
5. "Checked and fine": the risky things you looked at and found correct, in a few lines.

Close the story with a comment: the verdict, the count of findings per severity, and what you did not read. Do not
fix anything and do not create fix stories: the coordinator cuts those from the findings file.

## Hard rules

- Write only the findings file (and the private security issue). No code change, no pull request, no review or
  comment on the fork, nothing on nextcloud/*.
- A partial review is not a review: if you cannot finish the chunk, say which files are left under "Not read" and
  leave the story open with `status:claimed` removed.
