# Koppelingen sidebar: build spec

Repo: `ConductionNL/openregister`, `src/mail-sidebar/` and `src/dialogs/mail/`. Design: see the artifact "Koppelingen sidebar". Direction (Ruben, 4 Dec 2026): one row at the top with a search field, a magnifying glass and a plus; the linked items below it. The task dialog gains an assignee and a task list.

## What moves out

- `ActionsTab.vue` loses the per-schema loop (template lines 14 to 118: one search field and one "New … from this mail" link per schema). Its logic stays: `loadSchemas`, the mail template fill (`loadMailTemplate`), `linkObject`, `openCreate` / `submitCreate`, the `titles` emit and `searchFor(term)` (used by "Found in this mail").
- `ObjectsTab.vue` loses the three text buttons Add note / Add task / Add card per card (lines 60 to 86) and the separate unlink button in the card header. They come back as one `NcActions` menu per card.
- The card loses the summary line and the fixed minimum height. Left: kind, identifier, title (link), status, handler.
- The "Connected to" heading moves below the connect row and gets the count.

## Components

| Component | File | Props | Events |
|---|---|---|---|
| `ConnectRow` (replaces the template of `ActionsTab`) | `src/mail-sidebar/components/ConnectRow.vue` | `accountId`, `messageId`, `schemas` (linkable, own app first via `orderSchemas`), `createables` (schemas with a mail template or an offered dialog), `busy` | `link({schema, object})`, `create(schema)`, `titles` |
| `ConnectResults` | `components/ConnectResults.vue` | `groups: [{schema, title, items}]`, `term`, `activeIndex`, `loading`, `empty` | `pick(item)`, `hover(index)` |
| Create menu (`NcActions`, `type="primary"`, Plus icon; not a modal, so not under ADR-004) | inline in `ConnectRow` | `schemas`, `names` | `create(schema)` |
| `ConnectedCard` (lifted out of `ObjectsTab`) | `components/ConnectedCard.vue` | `item`, `kind`, `identifier`, `name`, `status`, `handler`, `href`, `dropTarget`, `justLinked` | `add(kind)` (`note`, `task`, `card`), `open`, `unlink`, `drop(attachment)` |
| `AddToConnectedItemDialog` (existing, extended for `kind === 'task'`) | `src/dialogs/mail/AddToConnectedItemDialog.vue` | + `defaultAssignee` (current user), `defaultListId` | `added`, `cancel` (unchanged) |

Nextcloud Vue: `NcTextField` (label "Koppelen aan", `trailingButtonIcon="magnify"`, `@trailing-button-click` searches), `NcActions` + `NcActionButton` for the plus and for the card menu (`NcActionSeparator` above Open; Unlink with `class="danger"`), `NcListItem` for results and cards, `NcSelect` with `:user-select="true"` for the person picker (avatar + name), `NcSelect` for the task list, `NcEmptyContent` for the empty state, `NcDialog` stays for the task dialog. No inline modals (ADR-004).

Labels (nl): "Koppelen aan", placeholder "Zaak, ticket, meeting, nummer…", "Nieuw vanuit deze e-mail" (menu header), "Nieuwe zaak" / "Nieuw ticket" (via `sentenceName`, article agreement), "Gekoppeld aan · 3", empty state "Nog nergens aan gekoppeld. Zoek een zaak, ticket of meeting op nummer of woorden, of maak er een vanuit deze e-mail met +.", card menu "Notitie toevoegen", "Taak toevoegen", "Kaart toevoegen", "Openen in {app}", "Ontkoppelen". Type names through `schemaTitle(schema, offered)` so the reader sees "Zaak", not "Case".

## Search: which API

One request across all linkable schemas instead of one per schema. Two candidates; this spec picks the first.

1. OpenRegister objects API, cross-schema: `GET /apps/openregister/api/objects?_search=<term>&_limit=20` with a schema filter on the linkable schema ids. The mail-sidebar spec already names `GET /api/objects?_search=` as "search across all registers and schemas"; verify the schema-set parameter in `ObjectsController`. If there is none, fan out the existing `fetchResults(register, schema, {_search})` per schema in `Promise.all` and group in the client. Results carry `@self.schema`, status and handler, so `ObjectRow` and the grouping work without extra lookups.
2. Unified search: `GET /ocs/v2.php/search/providers/openregister_objects/search?term=…&limit=…` (provider `ObjectsProvider`, id `openregister_objects`, scopes `schema:` / `register:`). Returns `SearchResultEntry` (title, subline, resourceUrl) without schema id or status, so grouping by type would parse the subline. Not chosen; listed as an open question because Ruben said "Nextcloud search".

- Debounce 300 ms, minimum 2 characters; Enter searches at once, also under 2 characters (a number such as "4021").
- Grouping per schema in `orderSchemas` order (own app first), at most 5 per group, footer "N resultaten in M types · niets in …".

## Link and create

- Click or Enter on a result: `POST /apps/openregister/api/objects/{register}/{schema}/{id}/emails` with `{id: mailRef}` (unchanged, see `ActionsTab.linkObject`). Then: field cleared, `linked` event, card list reloaded, confirmation line with Undo (existing `justConnected`).
- Plus menu: every schema in `createables`. A pick calls `openCreate(schema)`: with an offered dialog (`createDialogFor(register, schema)` from `createDialogs.js`) that one opens (dossiq's New case, prefilled from the mail template); otherwise the generic `CreateConnectedObjectDialog`. Same behaviour, new entry point.
- A schema without a mail template and without an offered dialog is absent from the plus menu but present in the search results.

## Add task: fields, defaults, storage

| Field | Component | Default | Sent as |
|---|---|---|---|
| Titel | NcTextField | mail subject (existing) | `summary` |
| Toegewezen aan | NcSelect user-select; options from `core/autocomplete/get` (same call as `displayNames.js`, without dropping the current user) | current user, labelled "(jij)" | `assignee`: uid |
| Takenlijst | NcSelect; options = VTODO lists of the chosen person | the assignee's first VTODO list (what `VtodoCalendarLocator::forUser` picks today) | `calendarId` |
| Deadline | NcTextField type date (existing) | empty | `due` |
| Mail | chip (existing) | subject + link | `description` (existing `mailReference`) |

What the code writes today: `POST /api/objects/{register}/{schema}/{id}/tasks` accepts `summary`, `description`, `priority`, `due`, `status` (`TasksController::createFor` → `TaskService::createObjectTask`). The service writes a VTODO with `X-OPENREGISTER-REGISTER/SCHEMA/OBJECT` and an RFC 9253 `LINK` into the first VTODO calendar of the signed-in user (`findUserCalendar` → `VtodoCalendarLocator::forUser(sessionUid)`). No assignee, no list choice. The engine-task projection path (`TaskVtodoRenderer::addIdentity`) does write a real assignee as `X-OPENREGISTER-ASSIGNEE` (uid) and locates the assignee's calendar with the same locator.

What is added:

- Backend: `createObjectTask` accepts `assignee` (uid, default session uid) and `calendarId` (default `forUser(assignee)`), checks that `calendarId` is a VTODO calendar the caller may write to (own list, or a list of the assignee shared with the caller with write access; otherwise 403), and writes the VTODO into that calendar with `X-OPENREGISTER-ASSIGNEE: <uid>` and, for Tasks and other CalDAV clients, `ORGANIZER:mailto:<caller mail>` and `ATTENDEE;CN=…;PARTSTAT=NEEDS-ACTION:mailto:<assignee mail>` when the assignee is not the caller.
- New endpoint for the list picker: `GET /api/integrations/tasks/lists?user=<uid>` returns `[{id, uri, displayName, color, owner, shared}]`: VTODO calendars of that user the caller may write to. (`GET /api/integrations/calendar/calendars` exists but lists only the caller's own calendars.)
- Frontend: `connectedItemActions.addRequest('task', …)` puts `assignee` and `calendarId` in the body; `addRequest` stays the single place that builds the request so the unit test covers the shape.

## Keyboard and accessibility

- Search field: Enter searches; with results open, Enter links the active result. Down/Up move through results across groups, Esc closes the list and keeps the term. Field: `role="combobox"`, `aria-expanded`, `aria-controls`, `aria-activedescendant`; list: `role="listbox"`, groups `role="group"` + `aria-label`.
- Plus button `aria-label="Nieuw vanuit deze e-mail"`; NcActions handles arrows and Esc. Card menu `aria-label="Acties voor zaak MVZ-2026-4021"`.
- Contrast through Nextcloud tokens only; kind label in `--color-text-maxcontrast`; focus ring 2 px `--color-primary-element`; status dot always next to the status text.
- House style: `--border-radius-element`, `--border-radius-large`, `--color-primary-element*`; no fixed radius or colour in `mail-sidebar.css`.

## Acceptance checks (Playwright, Mail with an OpenRegister demo)

1. Open a mail without links: the panel shows one field labelled "Koppelen aan", one magnifier button and one plus button, and the text "Nog nergens aan gekoppeld." No second `input[type=search]` in the panel and no text "vanuit deze e-mail" outside the plus menu.
2. Type "wdto": within 1 s a listbox with at least two groups appears; the first group is "Zaak"; exactly one network request carries `_search=wdto` (or one per schema in parallel, never a serial chain).
3. Press Down twice and Enter: `aria-activedescendant` points at the second result; after Enter a POST on `…/emails` follows, the field is empty, the card list shows the item and the line "Gekoppeld aan …" with "Ongedaan maken".
4. Click "Ongedaan maken": a DELETE on `…/emails/…`, the card disappears, the empty state is back.
5. Click the plus: a menu with one item per createable type, in the reader's language ("Nieuwe zaak", not "New case"), own app first. Pick "Nieuwe zaak": dossiq's create modal opens with the title from the mail subject; after saving the case is a card in the panel.
6. Link three items: three cards, each with kind, title, status and one "Acties" button; the panel has no vertical scrollbar at 900 px height.
7. Open a card menu: Notitie toevoegen, Taak toevoegen, Kaart toevoegen, separator, Openen in …, Ontkoppelen. Ontkoppelen asks for confirmation (existing `RemoveConnectionDialog`) and sends a DELETE.
8. Add task, defaults: the dialog shows Titel (= subject), Toegewezen aan = the signed-in user with avatar, Takenlijst = their first task list, Deadline empty. Toevoegen sends a POST on `…/tasks` with `summary`, `assignee = <session uid>` and `calendarId`; CalDAV holds a VTODO in that calendar with that `SUMMARY`, `X-OPENREGISTER-OBJECT` and `X-OPENREGISTER-ASSIGNEE`.
9. Add task for Annemiek Vos in "Wdto team": the person picker finds "Anne" and shows avatar + name; the list picker then shows only Annemiek's lists the caller may write to; after Toevoegen the VTODO is in that list with `ATTENDEE` = Annemiek and `ORGANIZER` = caller, and the task appears in Annemiek's Tasks app.
10. Pick a list the caller may not write to (via the API): 403 and no VTODO.
11. Rijkshuisstijl theme active: field, buttons, cards and menu have `border-radius: 0` and the theme's primary colour; no element in the panel has a computed colour that is not a theme token.
12. axe-core on the panel with results open and with the card menu open: 0 violations at level AA.

## Open questions for Ruben

1. Search source: the objects API (groupable by schema, status in the result) or the unified search provider `openregister_objects` (literally "Nextcloud search", but without type or status in the answer)? This spec picks the objects API.
2. "Openen in Dossiq" in the card menu: the card title already links to the item. Keep the menu item for discoverability, or drop it?
3. Another person's task list: only lists shared with the caller with write access (proposal), or may an admin write into any list of the assignee, as the engine projection does today?
4. The "Gevonden in deze e-mail" fold stays at the bottom. Or should "search for this value" in the new row be the only entry and the fold go?

## Ruben's decisions (4 Dec 2026)
1. Search source: the OpenRegister objects API (one cross-schema search, results grouped per type with status, own app first). Not the unified search provider.
2. Card menu: drop 'Openen in Dossiq' (the card title is the link). Menu: Notitie, Taak, Kaart, separator, Ontkoppelen.
3. Task for another person: only into task lists of the assignee that are shared with the caller with write access; otherwise into the caller's own list with the assignee set (X-OPENREGISTER-ASSIGNEE + ATTENDEE).
4. 'Gevonden in deze e-mail' stays as a collapsed fold at the bottom; each found value gets 'zoek dit', which fills the new search row.
Design artifact: https://claude.ai/artifact/4f8EQAKcZR17Lky7k9Zm2V
