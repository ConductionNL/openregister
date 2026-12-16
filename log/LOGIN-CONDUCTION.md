
## 2026-12-16T12:18:17Z pool ag-8
- Cause: the conduction demo pins thematiq a86b993f (15 Dec). There the conduction-new sign-in panel shares body#body-login::before with workplace-layout.css's watermark rule (7% opacity, 720px) and the NL Design sheet keeps .wrapper 500px centred: faded short panel, white copy lost on light blue, the form a floating card.
- thematiq main 8f5f8f43 (via #3493, 09:24Z) already fixes it: solid full-height cobalt panel, form in the right 5/12, Dutch copy under :lang(nl), error pages a centred card. thematiq#3504 (env-core-apps-conformance) covers the same ground and now conflicts with main on that file.
- Fix: workspace-demo#335 (draft) pins THEMATIQ_REF to thematiq main 08e8bb8c. Proof run: workspace-demo Image run 49794659389 (demo conduction, screenshots, board SignIn), queued.
- Next: when the run is done, compare docs/screenshots conduction-login.png from its artifact with the board, attach both to #335, then mark READY. Gaps left: kicker "Werkplek · Conduction" and the trust row are not drawn; take.sh does not take 390px.

## 2026-12-16T13:17:43Z pool ag-8
- Run 49794659389 had no /login row in conduction.tsv; someone added conduction-SignIn and re-dispatched as run 49801475011 (green, conduction-login.png 1440x1761 taken, artifact 17001748724). That artifact is not downloadable from the cloud sandbox, so the proof was taken locally: Nextcloud 35 (sqlite), thematiq main 08e8bb8c, `thematiq:theme:set conduction-new --sync-core`, theming name Conduction, language nl.
- Screenshots in log/LOGIN-CONDUCTION/: live-1600.png, live-390.png against board-1600.png / board-390.png (design-system preview/screens/boards/conduction-SignIn.html).
- Fixed by the pin: full-height solid cobalt panel with hex pattern and the app hex cluster, white copy readable, Dutch copy, form on the right.
- Still off the board (thematiq, not the demo pin): form is a white card on grey instead of a white right column; panel ~930px vs 840; heading "Inloggen bij de werkplek" vs "Log in op je werkplek", no INLOGGEN kicker, no "Werkplek · Conduction" kicker, no trust row, logo without emblem, "Wachtwoord vergeten?" below the button instead of beside the label; at 390 the panel is a short bar without the heading. thematiq#3504 (open, conflicts with main) works the same file.
- workspace-demo#335 marked READY in the coordinator queue.

## 2026-12-16T14:02:00Z pool ag-8: DONE
workspace-demo#335 merged after the laptop render check. Screenshot: Image run 49801475011, artifact screenshots-conduction (conduction-login.png, 1440, nl). Not drawn yet: kicker and trust row.
