# pipelinq pixel pass, live-pipelinq-1, 2026-12-07

Stack: NC 34 + PostgreSQL 16, php -S, OpenRegister main, pipelinq development, Zuiddrecht example set, menu_structure simple, user daan.verbeek, Dutch, 1440px. Boards come from design-system main (screens-src/zuiddrecht), checked by reading the board source against live DOM and screenshots; compdiff was not rerun. Takes the "Open" list of pixel/pipelinq-2026-12-06-live-pipelinq-2.md.

## Fixed and merged
- pipelinq#4736 PqLeads: "Eerst bellen" chip after Open (REQ-LSCORE-001; uses the library's per-chip sort), and the footer gains the board's score sentence. e2e lead-score-call-first now opens on the test leads' own pipeline, so it passes on a stack with several lead pipelines.
- nextcloud-vue#3159 + pipelinq#4744 (dev.52): KCC workplace Requests channel reads "E-mail", was "email". A formatter column now takes the x-enum-labels of a free string that has no enum.
- nextcloud-vue#3160 + #4744: PqProduct "Waarde op deals" reads "€ 0", was "—". A stat sum over no rows reads 0 (OpenRegister answers NULL).
- nextcloud-vue#3162 + pipelinq#4745: PqOrganisation pill shows the legal form ("Vereniging"), and a resident still shows "Inwoner". New `headerPill.fallbackField`.
- nextcloud-vue#3163 + pipelinq#4747: PqServices "Geboekt op" is one column (type pills over the match line). New `columns[].secondaryFormatter`; widths are set so no head or pill is cut.
- pipelinq#4740 PqTicket: head line reads "telefonisch · ontvangen 3 dec" (headerMetaWhen per channel group, as PqLead). Chat and other channels keep their label.
- pipelinq#4741 PqLead: head row is Contact vastleggen / Afsluiten als gewonnen / Afsluiten als verloren / Bewerken / Meer, as on board main. Reminder, acceptance and visit moved under More.
- pipelinq#4742 PqContactMoments: callback outcome reads "Terugbellen afgesproken", was "Terugbelverzoek", which broke mid-word.
- pipelinq#4743 e2e: openDetailTab retries the whole step (the contact-moment-draft:131 flake where a More item detached mid-click).

- pipelinq#4750: nextcloud-vue dev.52 -> dev.53 (also brings live-pipelinq-2's filtersMenu).
- OWN REGRESSION fixed: #3162 and #3167 changed the v2 schema under an unchanged 2.240.0, so nextcloud-vue's schema-version test went red. nextcloud-vue#3171 moves the schema to 2.241.0, records its hash, and lets non-link actions take placement "menu". Full nextcloud-vue jest: 24893/24893.

## Checked, no app change
- Lead source free text: board PqLeads writes the stored text as is ("doorverwijzing", "beurs", "e-mail", "telefoon"). The only differences are casing and spelling variants in the seed data ("Doorverwijzing", "email").
- PqProduct pill order: the board puts status before type, the library always draws type, then status. Only this board differs, so it was left as is.

- nextcloud-vue#3167 + #3171 + pipelinq#4752 (see log.txt for the merge): New ticket, New contact and Pagina indelen are items of Acties (`placement: "menu"`, `layoutPanelPlacement: "menu"`). REQ-MW-100 now reads "in its header's Actions menu". The header reads Downloaden · ⟳ · Acties, plus Meldingen when there are unread notifications.

## Open
- PqMyWork: the refresh icon button stays, because REQ-MW-190 asks for a header button that spins while it reads and the Actions menu's Refresh does not spin. Removing it needs that spec changed or a spinning menu Refresh in the library. The Prioriteit/Pijplijn filters belong to live-pipelinq-2 (filtersMenu).
- BI export (and other fitted index tables at 1104px): every split of widths cuts something. The fix is the library's head controls (about 70px of sort and filter beside each label, against the board's 40px), already noted on 6 Dec.
- PqCustomer: hermiq summary, health tile and person fields are data or hermiq, not app.
