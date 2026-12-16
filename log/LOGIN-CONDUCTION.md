
## 2026-12-16T12:18:17Z pool ag-8
- Cause: the conduction demo pins thematiq a86b993f (15 Dec). There the conduction-new sign-in panel shares body#body-login::before with workplace-layout.css's watermark rule (7% opacity, 720px) and the NL Design sheet keeps .wrapper 500px centred: faded short panel, white copy lost on light blue, the form a floating card.
- thematiq main 8f5f8f43 (via #3493, 09:24Z) already fixes it: solid full-height cobalt panel, form in the right 5/12, Dutch copy under :lang(nl), error pages a centred card. thematiq#3504 (env-core-apps-conformance) covers the same ground and now conflicts with main on that file.
- Fix: workspace-demo#335 (draft) pins THEMATIQ_REF to thematiq main 08e8bb8c. Proof run: workspace-demo Image run 49794659389 (demo conduction, screenshots, board SignIn), queued.
- Next: when the run is done, compare docs/screenshots conduction-login.png from its artifact with the board, attach both to #335, then mark READY. Gaps left: kicker "Werkplek · Conduction" and the trust row are not drawn; take.sh does not take 390px.
