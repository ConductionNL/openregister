# dossiq pixel, live-dossiq-3, 2026-12-07T00:25Z
NC 34 + PostgreSQL 16, php -S, OpenRegister main, dossiq development f0d064b3, opencatalogi development, zuiddrecht set, menu_structure simple, user pieter, nl, 1440px; DqCases board rebuilt (build.py --only DqCases; stale in main).
- MERGED dossiq#8662 DqCases: Status 133 -> 145 ('In behandeling' pill was 24px cut), Case handler 157 -> 161 (head + 'Pieter Jansen' 4px cut), Case 248 -> 232; per-column overflow now 0 everywhere. compdiff 5/25 paired before and after (crop 7.5 -> 7.7%: board wraps the pill, live keeps it whole on one line). Vitest simpleListAndDashboard 50/50.
- Remaining DqCases differences (not app reds): 11 'missing' are side-state panels and cards below the list (Weergaven, Nog 18 filters, zaaktype columns): use --exempt side-states.
- MERGED dossiq#8667 DqTasks: Deadline 133 -> 153 ('Donderdag 10 dec' was cut by 20px; board's longest is 'Vrijdag 9 okt'), handler takes the rest (207 -> 187), Prioriteit stays at 563. task-list requirement amended (archived change 2026-12-07-task-deadline-reads-its-weekday-whole). Vitest 8132/8132.
- SCAN of every nav list as pieter (overflow per column): Cases, queue, board, contacts, organisations, reports, flows, store, features, case pages: clean. Saved views with 'Mehmet Yıldız' 3px cut at 161 (long name, library ellipsis + tooltip; left). Objects: Zaak column shows the raw case uuid where pieter reads the caseObject but not its case (404 on the case): formatters.js lookupRelatedName falls back to the uuid; board convention elsewhere is 'Waarde afgeschermd' (OR @withheld marker). NOT TAKEN: access-display decision. Admin lists settings/attributes and settings/workflow-definitions: raw headers ('@self.updated') and untranslated enum ('published').
- MERGED dossiq#8668 Sjablonen (settings/workflow-definitions, no board): columns labelled; case type via caseTypeName (was uuid), state badge Draft/Published/Deprecated (was 'published'), '@self.updated' head -> Updated date. REMAINING: heads cut to 1-2 letters (770px card beside the folder panel split 7 ways; no board for a width).
- MERGED dossiq#8672 Attributen (settings/attributes, no board): Name/Kind/Fill in through fieldTitle/fieldKind/fieldFill as DqCaseTypeFields (was 'string'/'enum' codes beside 'getal'). REMAINING: stored default category 'Uncategorised' shows untranslated (data, not a label).
- MERGED dossiq#8673 DqCaseTypes: Status 130 -> 138 ('Gepubliceerd' pill cut 6px in Inter; board 131 fits it in Fira Sans with 0 to spare), name 423 -> 415; table now 1103px inside its card (was 1117).
- FONT NOTE for every compdiff/overflow measurement on a sandbox without thematiq: Chromium's system-ui resolves to Inter, ~5% wider than the boards' Fira Sans (13px/600 'In behandeling' 93 vs 89, 'Gepubliceerd' 84 vs 79; 14px 'Donderdag 10 dec' 121 vs 113). #8662/#8667 also cut in Fira; #8673 cut by 1px in Fira at 130.

## Run 2, case-type editor boards (02:54Z-, live-dossiq-3, lease live-dossiq-pixel-case-type-editor)
NC 34.0.6 + PostgreSQL 16, php -S :8095, OpenRegister main 9bcf3748, dossiq development 8024a889, opencatalogi development, zuiddrecht set, menu_structure simple, admin, nl, 1440px, --ds zuiddrecht, --exempt banner|side-states. Boards rebuilt locally (build.py --only; all 7 stale in preview). Case type Omgevingsvergunning regulier v5 concept (v4 for DqCaseType).

| board | paired / board | missing | extra | note |
|---|---|---|---|---|
| DqCaseTypeOverview | 11/12 | 1 | 1 | tabs only |
| DqCaseTypeFields | 14/16 | 2 | 1 | tabs + 'Van de marktplaats' state card |
| DqCaseTypeStatuses | 14/18 | 4 | 1 | tabs + 3 state cards (Roltype toevoegen dialog, delete refusal, publish refusal) |
| DqCaseType (Fasen en taken, v4) | 21/34 | 8 | 2 | see below |
| DqCaseTypeRules | 4/5 -> 4/5 | 1 | 2 -> 1 | MERGED dossiq#8730 |
| DqCaseTypePriority | not measurable | | | no Prioriteit tab live |
| DqCaseTypeFlow | 3/16 | | | another page (flow canvas), not the case-type page; not taken |

- MERGED dossiq#8730: the Rules tab drew a record list 'Regels van dit zaaktype' (case-type-rule-rows) above 'Regels op de zaak' that repeated the type's own 3 rules in rougher words (a message template as its uuid); the rules widget already lists them with add/edit. Removed; the board draws one card.
- TABS on every board: the board wraps 10 tabs onto two rows; nextcloud-vue CnTabs fitWidth (spec board-tabs-fit-the-width) keeps one row, Overzicht/Velden/Statussen + Meer. In Inter the 4th tab misses by ~2px (Fasen en taken 6 at 1.08 bold allowance + widest hidden label 'Vertalingen 2' as the More reserve = 681.7 vs strip 679); in Fira Sans more would fit. Library rule vs board: design call, not taken.
- HEADER: board subtitle for a derived type is 'erft van Omgevingsvergunning (moedertype)' (Overview, Fields, Statuses, Rules, Priority boards); live shows 'laatst gewijzigd 7 dec door System' for every version (menu-layout.simple.json CaseTypeDetail headerMeta). headerMetaWhen can switch on parentCaseType, but a header meta token cannot name a referenced record's title (no resolver in headerMeta.js), so this needs a nextcloud-vue feature first.
- 4th header button: buildiq's (CnBuildiqEditButton) = SANDBOX (buildiq not installed).
- APP RED, builder-size, NOT TAKEN: DqCaseTypePriority: no Prioriteit tab on the case type (matrix impact x urgency, defaults at create, raise-as-term-nears rules, instance order/colour tokens). Model mismatch to settle first: the board draws urgency Laag/Normaal/Hoog/Direct, caseType.priorityMatrix urgency enum is low/medium/high.
- APP RED, builder-size, NOT TAKEN: DqCaseType Fasen en taken draws 4 cards live lacks on that tab: 'Adviezen bij dit zaaktype' (advice types table), 'Afhandeling' (handling group, auto messages, intake form), 'Bereikbaar in het portaal' (DigiD / eHerkenning / case number radio; case-type-portal lives on its own tab live), 'Herbruikbare stappen'. The 2nd Berichten note ('Lukt verzenden niet, dan wordt de zaak toch aangemaakt ...') is missing too (record-list has one footnote).
- APP RED, small, NOT TAKEN: Fields 'Keuzelijst: Soort bouwwerk' lacks 'Bron van de opties: Eigen lijst / Begrippenlijst' (options from an OpenRegister term schema); no dossiq spec yet.
- LIBRARY: CnFieldListWidget remove is an NcButton tertiary (black) and shrinks ('Verwij...' on the 2nd Varianten row); the board draws a blue 'Verwijderen' link in full.
- DATA: Terms 'Opschorten' board 'Bij aanvullende gegevens, maximaal 4 weken', live 'Toegestaan, maximaal 4 weken' (CaseTypeTerms::suspension has no reasons field).
- Rules tab: 'Termijn ontvangstbevestiging' calculated row reads its English description ('The case type's acknowledgement term, as an ISO 8601 duration.') in nl.
