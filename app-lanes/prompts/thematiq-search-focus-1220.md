# Lane thematiq-search-focus-1220: the header search field breaks when it gets focus (regression on cloud)

Repository: ConductionNL/thematiq (base `main`). Write `Refs #n`, never `Closes`. Priority: this is live on cloud.conduction.nl.

## Ruben's report (20 Dec 2026 ~17:30Z, cloud.conduction.nl, conduction-new, thematiq 1.3.0-beta.13 installed ~15:1xZ)
"Selecting the searchbar gives strange results." Screenshot of the header with the unified search focused:
- the field draws an orange focus border, with a dark navy box behind and around it;
- two empty white rectangles appear right of the field (between the field and the orange "+ Nieuw" button), probably the search's filter or clear buttons, or the unified-search action buttons, drawn as blank boxes;
- the placeholder "Apps, bestanden, berichten, en …" is cut off and the caret sits at the far left.

Suspect: thematiq#3648 (conduction-new search field 42 → 40 px, moved to a shared rule) or another rule released in beta.13 (#3629/#3643/#3646/#3649/#3651). Find the commit with a before/after on beta.12 vs beta.13.

## Work
1. Reproduce on conduction-new in a Nextcloud 35. Focus the header search with a click and with the keyboard (Tab, and the "/" or Ctrl+F shortcut). Compare beta.12 and beta.13.
2. Fix it on the shared rule. The focused search keeps the board's look: one focus ring per the conduction tokens, no dark box, no empty buttons. The clear and filter controls show their icons, or stay hidden until there is text.
3. Add a core-apps check for the focused state: focus the unified search and assert that no empty button boxes (a button with no icon and no text, wider than 8 px) appear in the header. Assert one visible focus indicator and an unclipped placeholder. Today's checks only render the search at rest, which is why this shipped.
4. Check the other header fields that share the rule (Tasks add field, Files search) in their focused state.

## Verify
Full CSS PHPUnit + vitest with main merged in. Say READY; the laptop runs the core-apps comparison (conduction-new, zuiddrecht, officeeu), releases thematiq and deploys it to cloud.

## Hand back
`READY thematiq#<pr> thematiq-search-focus-1220 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
