# Log KC
- 2026-12-05T11:32Z coordinator: lane created (Ruben 5 Dec: everything square in KvK). Start at LANE-KC.md step 1.
- RUNNING 2026-12-05T11:35:52Z
- 2026-12-05T11:39:47Z thematiq#2950 open (fix/kvk-square-surfaces aa2a972): container radii 0, board card radius 0, dialogs 8px, library's fixed 12px corners (Wat nu card, tab panel, framed table, card group) 0; vitest 2857 green, stylelint clean. MEASURING kvk run 47515579507 (thematiq_ref=aa2a972, 8 boards)
- 2026-12-05T11:46:55Z check:strict on #2950: lint/phpcs/cs/phpmd/psalm green; phpstan exit 127 (binary absent in box, inherited, CSS-only PR). Next run: read run 47515579507 (compdiff-kvk), check the 8 boards' exit, then merge #2950. Lease released.
- RUNNING 2026-12-05T11:52:59Z
- 2026-12-05T11:53:11Z run 47515579507 still in_progress (Build step, 14 min in). Nothing else to do for #2950 until it completes; next run reads it, then merges #2950. Lease released.
- RUNNING 2026-12-05T12:45:49Z
- 2026-12-05T12:47:39Z MEASURED kvk 20261205-1210 reports/kvk/20261205-1210 (run 47515579507, thematiq aa2a972): 0 high on 7 boards; CreateMenu 1 high = header: menu radius 8 to 0 (my container radius change reached the create menu); SignIn 0/1 as before. Fixed on #2950 1b744cd (create menu back to 8px, vitest/stylelint/eslint green). MEASURING kvk run 47521521439 (thematiq_ref=1b744cd, 8 boards). Next run: read it; if CreateMenu 0 high, merge #2950. Lease released.
- RUNNING 2026-12-05T12:53:32Z
- 2026-12-05T12:53:45Z run 47521521439 in_progress (Build, 6 min in); needs that run completed to check CreateMenu before merging #2950 (head 1b744cd). Lease released.
- 2026-12-05T13:15Z NOTE KC (Ruben, 13:14, at 0:50 in the published KvK movie, Dossiq case page, tab Bestanden): still rounded. Check each of these on your #2950 head and make it square in the kvk set:
  (a) the "Wat nu? Besluiten" card with the left accent bar: its corners, the left side included;
  (b) the tab strip "Overzicht / Bestanden / Taken / Historie": the tab tops, and the panel under it;
  (c) the count badges in the tabs (2, 0, 0) and the "email 1" filter chip: they are pills now. Make them square too, unless the kvk boards draw pills;
  (d) the buttons (Kolommen, Nieuw document, Acties, Bestanden toevoegen) keep the 4px control radius (Ruben's decision).
  Verify on the DqCase screenshot of your measurement, then merge and write FOR workspace-demo: #12.
- 2026-12-05T13:19Z NOTE KC (Ruben, 13:20): in the KvK demo the Dossiq documents tab (Bestanden) looks messy. Tidy it in the kvk set, together with #2950 or right after it, before you write #12: one toolbar row with consistent spacing and alignment (Kolommen, Nieuw document, Vraag een bestand aan een partij, Nieuwe map left, the primary "Bestanden toevoegen" right), the filter chips ("email 1") on their own line with even gaps, the file table directly under it with no stray gaps or double borders, everything square (see the 13:15 note). Compare with the KvK boards' table and toolbar style (the LpTeamLead or Dashboard tables) and the KvK token set. Verify on the DqCase Bestanden screenshot.
- 2026-12-05T13:22Z NOTE KC (coordinator, from workspace-demo): the plain KvK letter came from dossiq's kvk example set, which attaches its own unstyled confirmation letter. workspace-demo now swaps in the designed letter from movies/kvk/build-letter.py (9efac8b). Better at the source: put that designed docx ('Bevestiging inschrijving Bakkerij De Gouden Korst') into dossiq's kvk example set in place of the plain one, together with the documents-tab tidy, and name the dossiq pin in your #12 line.
- 2026-12-05T13:28Z NOTE KC (Ruben's ban, see BUILD-BRIEF 'BANNED: an accent border that bends round a rounded corner'): sweep your set/boards for it and fix every case; never draw or ship it.
- 2026-12-05T13:28Z NOTE KC: you also own the shared fix: the 'Wat nu?' next-step card in nextcloud-vue (find the component that renders 'Wat nu?' with the left accent; make the accent border >= the radius or the card square, for every app), on nextcloud-vue development ([skip ci] is not used there, because the -dev publish needs CI).
- RUNNING 2026-12-05T13:31:34Z
- 2026-12-05T13:31:52Z MEASURED kvk 20261205-1335 reports/kvk/20261205-1335 (run 47521521439, thematiq 1b744cd): all 8 boards 0 high; SignIn 0/1 (as before). Next: 13:15 note items on #2950, docs-tab tidy, letter, nc-vue Wat nu card.
- 2026-12-05T13:34:45Z nextcloud-vue#2868 open (fix/next-step-card-straight-accent 3f06c87, base development): CnNextStepCard square in every look, board 12px to 0; jest 30 green, eslint/stylelint clean. Merge refused in my box. NEEDS-COORDINATOR: merge nextcloud-vue#2868 (squash, no [skip ci], -dev publish). Working on #2950 tabs/badges/chips next.
