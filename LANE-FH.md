> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane FH: the KvK header changes into the La Frankendesk boards (design-system main; design work)
Ruben, 1 Dec 2026 12:50: "we made some changes to the kvk designs in the header that still need to go to the la
frankendesk designs". Compare screens-src/kvk/Header.dc.html with screens-src/frankendesk/Header.dc.html on
design-system main. Port the STRUCTURE, keep La Frankendesk's own look (Inter, violet #4844ad, its colours, no KVK
gradient band, its logo):
1. Divider: KvK has it RIGHT of the org/app label (design-system #1293, 03e453f86); La Frankendesk has it between logo
   and label. Move it to the right of the label, same as KvK.
2. Apps (grid) button: KvK places it right after the divider, before the pinned apps; La Frankendesk has it at the far
   right. Move it next to the label, before the pins.
3. Search: KvK has a search FIELD (form role=search, flex 1 1 200px, max 420px, square-ish radius per the set) between
   the left group and the right buttons; La Frankendesk has only a search button on the right. Use a field, styled in
   La Frankendesk's tokens and radius.
4. Keep the rest: org line "Joint Office for Shared Workplaces", pinned apps, labelled create button, bell, avatar + name
   + role. Check every La Frankendesk board that embeds the header (DqCases, LpToday, Sidebar, SignIn if relevant)
   renders the updated header; rebuild the previews/thumbs the way #1293 did (preview/screens/...).
Spec/ADR: follow the design-system repo's own conventions for board changes (see #1293's PR). Small PR, merge on green.
Then write in log/FD.md: `NOTE FD: La Frankendesk header board changed in design-system #<n>: divider right of label,
apps button before pins, search field. Implement in thematiq's frankendesk set (reuse the kvk options from TQB).`
Prose says "La Frankendesk", ids stay `frankendesk`. DONE when merged and the note is written.
