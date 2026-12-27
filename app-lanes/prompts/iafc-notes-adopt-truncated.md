# Lane iafc-notes-adopt-truncated: adopt a loaded note that is a truncated prefix of the comment (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. openregister (synced notes, `ObjectNotePosting` / adopt), branch from `main`; one PR to main. If the package also needs a change (integriq `configurations/atlassian-jira-tempo/`, `jira-comment-to-note`, chunking), open a second small integriq PR.

## Found by the local notes dry run (22 Dec, window of 445 Jira issues)
The adopt outcomes were: 462 adopted, 1,241 would-create, 0 ambiguous, 0 unmatched. Most creates are genuinely missing comments, which is right. But on 41 cases about 91 loaded notes are comments the old Python load CUT at about 1,000 characters.
- The flow splits a long comment into parts of 990 characters plus " [...]" (`settings.comments.chunk = 990`), so neither the full text nor part 1 equals the truncated loaded note.
- The real run would then create the full comment as new parts NEXT TO each truncated note: about 90 duplicates.

## Build
- **Adopt a loaded note when its normalised text equals the normalised FIRST N characters of the incoming comment**, where N is the loaded note's own length. Allow a trailing ellipsis or marker the old load may have added, and the 1,000-character cut.
- Choose and spec how the parts relate. Recommended: adopt the truncated note as part 1 (stamp it with the part-1 externalId `<id>#1`), replace its text with part 1's full text through the sync path (it's a source-owned note, so last-writer-wins applies), and create only parts 2..n. Alternatively stamp it with the whole comment's id and create none, if that keeps the full text; pick the one that ends with the full comment and NO duplicate.
- Only an UNLINKED loaded note (no externalId) can be adopted this way, and only with exactly one candidate on the object; otherwise it is ambiguous.
- The dry run (`IFlowWriteSimulation`) reports these as adopted.
- Tests:
  - a truncated loaded note plus a long comment gives one adopted part 1 and created parts 2..n, with no duplicate;
  - an exact match still adopts;
  - two candidates are ambiguous;
  - a dry run counts them as adopted.

When the PR(s) are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-notes-adopt-truncated`, say finished.
