# Lane officeeu-signature-fixes-1218: three fixes to the Office EU signature sign-in (thematiq#3575 merged without them)

Repository: ConductionNL/thematiq, base `main` (thematiq#3575 merged at 09:17Z as bb5fa786). One small PR. Write `Refs #n`, never `Closes`. Deadline: Ruben shares the Office EU demo at 13:00 CET today; READY by 11:15Z.

The canon is design-system `screens-src/officeeu/SignInSignature.buildmap.md` and boards `officeeu-SignInSignature` (1440x1020) and `officeeu-SignInSignaturePhone` (390x940). Measured by the coordinator on the live officeeu demo (Nextcloud 35, #3575 @3603ea6), only these three gaps remain:

1. **Desktop 1440x1020: the card and the wordmark sit ~100 px too low.** Live: wordmark at y~212, card top at y~270, so the card covers the band's tag row, and the footer line lands at y~826 on top of the desk tags. Board: wordmark at y~88, card top at y~170, footer at the page bottom (y~986). Nextcloud centres the login vertically; override that for the officeeu set only (`body#body-login` under the set), keep other sets untouched.
2. **Phone 390x940: the footer line sits right under the card (y~733) over the tags**; the board puts it at the bottom (y~880-905).
3. **The header avatar (top right, the user menu) is still a circle.** ItemShape draws avatars as the label (`.avatardiv`); add the header user-menu avatar to the officeeu selector list in `css/token-overrides/officeeu.css` + `shared-selector-allowlist.json`, guarded in `tests/vitest/officeeuItemShape.spec.js`. Also check Mail's sender avatars in the message list are the label (they rendered as hexagons on beta.10).

Mind the layout budget (`tests/vitest/layoutBudget.spec.js`): officeeu-only rules go in `css/token-overrides/officeeu.css`.

## Verify
Diff check, then the full vitest and the PHP CSS tests once (re-record goldens with THEMATIQ_GOLDEN_RECORD=1 if the officeeu set's keys change). Screenshots of the live login at 1440x1020 and 390x940 in the PR body if you can run a Nextcloud 35; otherwise say so and hand back MEASURE PLEASE.

## Hand back
`READY thematiq#<pr> officeeu-signature-fixes-1218 <one line>` then `MEASURE PLEASE` in COORDINATOR-QUEUE.md. The laptop measures and merges; do not ask the pool to merge it. Kill processes by PID only.
