# Dossiq fix work list

> **Rule (Ruben, 10 Dec): `Fixes #n` only for issues opened by rubenvdlinde. For anyone else's issue write `Refs #n` and comment when the fix lands; the author closes it. See APP-LANE.md.**


Lane work list from the triage in dossiq-triage.md (205 FIX/FIX? issues). One batch = one PR on `development`, most harmful first. Each line: issue, harm, approach, size. Run the diff check while building; `check:strict` once before push.

Skip anything marked DECISION until Ruben answers (#829 subsidy guards, #6410 delete guard, #6025 checklist case type, and the rest in the triage file).

## 1. Security and access guards
Scope: dossiq-only. #603 AcController index/show require autorisaties.lezen; #3455 work digests readable only by recipient + service account; #829 subsidy sign/publish/approve/finalize guard (after DECISION).

- #603 security: ZGW Autorisaties API (AcController) enforces no scope check — any valid JWT can CRUD authorizati: [H1] gate index/show with requireScope('autorisaties.lezen') too, then close; S; dossiq-only
- #3455 Every signed-in user can read every stored work digest: [H2] restrict read to the recipient (owner/recipient rule) plus dossiq-background-service; S; dossiq-only (check OR supports a recipient-field rule)

## 2. Audit records and system fields editable by hand
Scope: dossiq-only. replace LHS 'Deviate' edit form with a dialog posting to /api/lhs/override; case type Edit dialog gets includeFields so version chain / lifecycle fields are not editable.

- #6061 LHS recommendation: "Deviate with a reason" opens the bare edit form and lets you rewri...: [H1] audit record (recommendation, recommendedBy) editable by hand: replace with a dialog posting to /api/lhs/override (final intervention + reason only), disable generic edit; M; dossiq-only
- #5842 Case type: the Edit dialog lists all 115 properties, including system-managed ones: [H1] system-written fields (version chain, lifecycle act) editable by hand: add includeFields (like create form) + formSize/formColumns, mark versioning/lifecycle props readOnly, title "Version date"; M; dossiq-only

## 3. Unreachable pages
Scope: dossiq-only. menu entries for Search and Procurement (non-admin), breadcrumb target, supplier/contract detail page.

- #6605 Search page: nothing in the app leads to it: [H1] page unreachable: add menu entry and/or "search everywhere" link carrying ?q=; S; dossiq-only
- #6039 Procurement: Contracts and Suppliers have no menu entry; only admins reach them through...: [H1] non-admin contract managers cannot reach the pages: add a Procurement menu entry (non-admin) to Contracts; S; dossiq-only
- #6049 Procurement: "Procurement" in the breadcrumb always opens Contracts instead of going back: [H3] point crumb at a real Procurement parent (with #6039) or drop route; S; dossiq-only
- #6040 Contracts and Suppliers: a contract or supplier cannot be opened (the name only selects...: [H2] add ContractDetail page (supplier, term, value, status, documents) so rowOpenTarget finds it; M; dossiq-only

## 4. Silent data loss in backend flows
Scope: dossiq-only. unmapped DSO verzoek -> triage case + notify; case.activity schema/writer mismatch; store sent case mail (email_message_schema); booking/template compensation; unsubscribe line in citizen language.

- #3457 A DSO verzoek with no mapped activity makes no case and reaches nobody (REQ-DSO-013): [H1] open a triage case on a configured case type and notify a configured user/group for unmapped activities (mixed verzoek: mapped cases + one triage case); statutory terms run unseen otherwise; M; dossiq-only
- #3453 recordActivity writes an array into case.activity, which the schema declares as a string: [H2] declare case.activity as an array of entries (read old JSON strings via a repair step) or json_encode in the writer; S; dossiq-only
- #3454 Sent case mail is never stored because email_message_schema is never set: [H2] ship an emailMessage schema with a slug and default the config key via the schema-slug repair; S; dossiq-only
- #601 bug: retrofit surfaced 6 integration/transactional defects (StUF/berichtenbox/multi-tenancy/template/AI/appoint: [H2] add compensation: cancel the backend booking when saveObject throws; delete created case type/entities when createTemplateEntities fails; then close; M; dossiq-only
- #3459 The case mail unsubscribe line uses the handler's language, not the citizen's: [H2] build the line with IFactory::get('dossiq', recipientLang or instance default); S; dossiq-only

## 5. New case form
Scope: mostly dossiq, #5326/#5332 need nc-vue. avgClassificatie JSON editor -> gdprClassification; plannedEndDate prefill from term; AVG request opens new-case form; layout/labels.

- #5328 New case: the AVG classification is a raw JSON editor: [H1] drop/replace the object-typed avgClassificatie definition in social packages with gdprClassification (or render it as category checkboxes + derived retention); never show JSON editor to handlers; M; dossiq-only
- #5327 New case: Planned end date isn't filled from the case type's term: [H2] add duration→date prefill (today+processingDeadline) in CnFormDialog prefill, not overwriting typed value; also write plannedEndDate server-side on create; M; needs nextcloud-vue + dossiq
- #5330 Data subject requests: "New data subject request" opens a bare generic form: [H2] point the button at the new-case open-form with caseType preset to AVG-verzoek + dataSubjectRequest field; fix firstSentenceOf "art." abbreviation in nextcloud-vue; S; dossiq-only (+ small nextcloud-vue)
- #5331 New case: Title sits next to Case type instead of next to Requester: [H3] make caseType span both columns (fullWidth/colSpan override; add to CnFormDialog if missing); S; dossiq-only or needs nextcloud-vue
- #5326 New case: the case type's own fields have no heading: [H3] give extends-form fields a section with heading templated from chosen record + note; configure in new-case action; M; needs nextcloud-vue
- #5332 New case: info buttons show developer descriptions: [H3] clear descriptionLong when override description is ''/set, and add handler-facing x-help texts; S; needs nextcloud-vue
- #4074 (FIX?) DqNieuweZaak: "Velden met zijn verplicht." contradicts "(niet verplicht)" marking: [H3] make legend and marking agree: either mark required fields with * or reword to "Velden zijn verplicht, tenzij (niet verplicht) erbij staat"; check live: New case dialog in nl; S; may need nextcloud-vue (CnFormDialog marking)
- #4076 (FIX?) DqNieuweZaak: put "Periode van" and "Periode tot" on the same line: [H3] check live on the Woo case type; if split, renumber so periodeVan starts a row or add a pair/row hint; S; may need nextcloud-vue

## 6. nextcloud-vue component defects (one nc-vue PR, then bump)
Scope: needs nextcloud-vue. lost change during save, copy/bulk-delete names, openForm dispatcher, dark-mode backdrop/warnings/glow, invisible links, delete-dialog styles.

- #5354 Settings: a change made while a save is running is lost (Daily overview switch flips back): [H1] queue a re-save after the running save and skip reload overwrite of dirty fields; S; needs nextcloud-vue
- #5822 Copy and bulk-delete dialogs show raw JSON, "[object Object]" or a UUID instead of the item's name: [H2] use objectNameField + objectDisplayName() in all three (as CnDeleteDialog); copy saves "Copy of [object Object]" today; S; needs nextcloud-vue
- #5374 Case page: card buttons that open a form do nothing ("Add a party", "Ask for advice"): [H2] provide openForm in CnPageRenderer/CnDetailWidgetHost dispatch context (mount CnFormDialog); S; needs nextcloud-vue
- #5294 Modal backdrop is white in dark mode: [H2] use a backdrop token dark in both themes (e.g. black at 45% or an overridable --cn-dialog-backdrop), bump nc-vue; S; needs nextcloud-vue
- #5356 Warning notices are unreadable in dark mode: light text on a fixed light background: [H2] use --color-warning (NC theme bg) as fallback, pair with --color-warning-text; all listed places; S; needs nextcloud-vue
- #5371 Links coloured with the "text on primary" token are invisible: black in dark mode, white in light mode: [H2] use --color-primary-element(-text-dark→main text) for the two remaining links; S; needs nextcloud-vue
- #5307 Menus, dialogs and dropdowns have a white glow in dark mode: [H3] build shadows from --color-box-shadow; S; needs nextcloud-vue
- #5824 "Delete items" dialog loses all its row styling (scoped CSS doesn't reach CnMassDeleteDialog): [H3] make the styles unscoped/BEM (or wrap instead of extends); S; needs nextcloud-vue
- #5364 Personal settings: Integrations links open in the same tab and break without pretty URLs: [H2] generateUrl() for leading-/ hrefs + target _blank rel noopener in CnAppRoot/CnAppNav; drop /index.php/ from dossiq manifest hrefs; S; needs nextcloud-vue + dossiq

## 7. Case page actions and lifecycle
Scope: dossiq-only. Share opens Sharing tab, objection entry in Next step and guarded in More, Woo decision needs documents, Filinq-missing notice, labelled date fields, Files-tab action dialog counts.

- #5375 Case page: "Share" opens the sidebar on Audit trail instead of Sharing: [H2] pass :requestedTab="objectSidebarState.requestedTab"; S; dossiq-only
- #5386 Next step dialog: "Register an objection" is dropped from the list: [H2] default actDialogs inside the dialog (objection+bezwaar→remedy-lodge, archive) or map by remedy kind; S; dossiq-only
- #5387 More menu: "Register an objection" is offered before there is a decision: [H2] add {field: decisionSentOn, op: notEmpty} (or disable with reason); S; dossiq-only
- #5389 Woo decision can be recorded on a case without documents: [H2] require documents>0 or recorded "nothing found" outcome, in dialog and server; spec scenario; M; dossiq-only
- #5392 Generate document: no sign that Filinq is missing, and the server's reason is replaced by a generic error: [H2] check OC.appswebroots.filinq to disable + notice; show server error text; same in AssessmentDecisionDialog/PortalMessageDialog/MailIntakeFileOnCaseDialog; S; dossiq-only
- #5382 Date fields in seven case dialogs have no label: [H2] wrap in a labelled field or pass ariaLabel + visible label element, all 7 dialogs; S; dossiq-only
- #5383 Assess documents says every document is assessed on a case with no documents: [H3] distinguish zero documents (load total) with "no documents yet" + Gather documents pointer, hide Save; S; dossiq-only
- #6603 Case Files tab: the document actions dialog always says "0 document(s) selected": [H2] count fileIds.length when selectedIds empty; S; dossiq-only
- #6604 Case Files tab: after a document action has run, the only button in its dialog says "Ca...: [H3] switch on results.length > 0; S; dossiq-only
- #5366 Case page: an empty band above the tab row: [H3] set the tab card to gridY:0; S; dossiq-only
- #5367 Case page: a card whose app is missing becomes a bare "not available" block: [H3] keep card header/title/subtitle with one muted line, Set up only for admins; M; needs nextcloud-vue
- #5378 History tab: list failed automatic actions with their reason and a retry: [H3] card over GET /api/flow-runs?subject=&status=failed,dead_letter with retry + unmet acknowledgementDuty line; M; dossiq-only (OR API exists)
- #6073 (FIX?) Case page: a supervision case has no Inspections panel: [H2] check live on a Toezicht case; add inspections list panel (progress, outcome, follow-up task link), and in simple profile; M; dossiq-only

## 8. OpenRegister-dependent
Scope: needs openregister (+ dossiq guard). related-row filter 500 on MariaDB (and stop grant counts on non-grant cases), search index Update now route, notice test-send/bundle (hide first), mixed slug/id search.

- #5827 Organisations "With an open case" (and every related-row filter) fails on MariaDB/MySQL: [H1] fix quoting in openregister; in dossiq stop requesting grant tab counts on non-grant cases (visibleWhen); S; needs openregister
- #5877 Search index "Update now" posts to an OpenRegister route that doesn't exist (404): [H2] dossiq: hide button (show occ command) until OR route exists; OR: add admin POST run route queuing job; S (dossiq) + M; needs openregister
- #5352 Personal settings: "Send a test" and "Bundle these" under Notices do nothing: [H2] hide the two controls now (matrix prop), later wire to OpenRegister test-send/bundling API; S (hide) / M (backend); needs openregister
- #1361 (FIX?) searchObjectsAsArrays sends a numeric schema id down the slug path: [H2] in ObjectSearch resolve a mixed pair (slug register + numeric schema) to ids, or refuse loudly; check live: whether OR's searchObjectsBySlug now accepts a numeric schema (occ upgrade, LinkInFlightRemainingDecisionsRepair warnings); S; dossiq-only (verify OR contract)

## 9. Case type page: cards and lifecycle
Scope: dossiq-only. card buttons open-tab/edit-record, handling switches + reusable steps editable, versions count, all-versions lens, withdraw/restore, import creates missing types, required create fields, crumbs/menus.

- #5844 Case type: card buttons that should open another tab only add #<tab> to the URL (Terms ...: [H2] switch to {type:"open-tab",tab} / {type:"edit-record"} (library already supports, nc-vue 59f3ede692); S; dossiq-only
- #5839 Case type: the handling switches (group, handler, messages, intake screen) can't be rea...: [H2] add an edit-record/own dialog for handling.defaultGroup/defaultHandler/automaticMessages/intakeScreen (group+user pickers) and show publish refusal on the card; M; dossiq-only
- #5840 Case type: reusable process steps are built on the server but have no UI: [H2] add step-menu action "Save as reusable" + edit/delete row actions calling the existing /api/starter/steps routes, show delete refusal; M; dossiq-only
- #5841 Case type: the Versions card drops the running-cases count when a version has no valid-...: [H2] add a third alternative "{runningCases}" for published versions without validFrom (or seed validFrom on shipped case types); S; dossiq-only
- #5833 Case types: replaced versions can't be shown in the list: [H2] add "All versions" lens to simple overlay and a "Replaced" state to draftState formatter; S; dossiq-only
- #5834 Case types: no way to withdraw or restore a case type, although the server supports it: [H2] add Withdraw/Restore actions (list row + case type page) calling /api/starter/case-types/{id}/retire,restore; status column from CaseTypeLifecycleState; fix delete message; M; dossiq-only
- #5835 Workflow import: the missing-types report only offers to cancel, and skips document types: [H2] check documentTypes, add "Create missing types and import" creating them then importing as draft; M; dossiq-only
- #5836 New case type: only Title is required, the processing deadline asks for an ISO 8601 code: [H2] widget:"duration" overrides for processingDeadline/serviceTarget (S), required purpose/deadline/unit in create form (form-level, not schema, to keep imports), unit select, duplicate-title warning; M; dossiq-only
- #6336 Case type: the "Settings" breadcrumb leaves the app for the Nextcloud admin page, which...: [H3] point first crumb at an in-app settings page or drop it; S; dossiq-only
- #6338 Case type: the More menu offers "Mark as unread" on a case type: [H3] add showMarkUnread:false to CaseTypeDetail and other config detail pages; S; dossiq-only
- #6339 Case type: the Actions menu beside the tabs shows help links the page hides, and Report...: [H3] dossiq: switch help links off on the tab strip; library: name the tab, allow bug-report off; S; needs nextcloud-vue
- #6344 Case type: the "Colour and icon" pill on the Data card does not show the case type's icon: [H3] library: pill accepts iconPath; dossiq passes icon; S; needs nextcloud-vue
- #6337 Case type: the Icon field in the Edit form shows icons on a line above raw component na...: [H3] add x-enum-labels for icon/colour (dossiq); inline icon layout in library; S; needs nextcloud-vue
- #6399 (FIX?) Case type page: at 1024px wide, about 950px of empty space sits above the side cards: [H3] check live at 1024px; use auto height for the tabs item (or library auto-size); S; dossiq-only (maybe nextcloud-vue)

## 10. Case type Fields / Statuses / Rules tabs
Scope: dossiq-only (#6400 nc-vue). field dialog inputs and order, kind labels, catalogue folders/names, choice-list source, unique status names, add-dialogs fields, close-after-silence card, rules menu/escaping.

- #6394 Case type Fields tab: a field's title, option codes and "Offer as a filter" cannot be set: [H2] add the three with widgets (translatable title, code per option, switch); M; dossiq-only
- #6395 Case type Fields tab: the field dialog lists its inputs alphabetically, with four "More...: [H3] give overrides order following formIncludeFields, advanced last; readable labels; S; dossiq-only
- #6396 Case type Fields tab: the Kind column shows "json" instead of a word: [H3] add labels for every propertyType enum value (en+nl); S; dossiq-only
- #6397 Case type Fields tab: the attribute catalogue shows two folders called "Uncategorised": [H3] treat "Uncategorised" as empty in catalogueEntry; drop stored default; S; dossiq-only
- #6398 Case type Fields tab: the attribute catalogue shows technical names and raw types ("num...: [H3] use fieldTitle/fieldKind from fieldDescription.js; S; dossiq-only
- #6400 Case type Fields tab: the Choice list card has no way to choose between an own list and...: [H2] source switch own list / concept scheme on the card, card also for conceptScheme fields, warn when both; L; needs nextcloud-vue
- #6401 Case type Fields tab: field names look like links, but clicking one only selects the row: [H3] set rowTitle to plain/strong; S; dossiq-only
- #6407 Case type Statuses tab: the status dialog lists its inputs alphabetically and repeats "...: [H3] add order per formIncludeFields, one heading per section, readable title/labels; S; dossiq-only
- #6408 Case type Statuses tab: Add result, document type, decision type and role type open the...: [H2] per widget includeFields, labels, caseType prefilled+hidden, required genericRole; M; dossiq-only
- #6409 Case type Statuses tab: a status can be added with a name the case type already has: [H2] add unique override on name filtered by caseType (+ server check); S; dossiq-only
- #6416 Case type Rules tab: the rule menu stays open on top of the Edit rule dialog: [H3] add :close-after-click="true" to the three; S; dossiq-only
- #6417 Case type Rules tab: names with an apostrophe or ampersand show as HTML codes ("Foto&am...: [H3] pass { escape: false }; S; dossiq-only
- #6418 Case type Rules tab: the close-after-silence setting is missing; it only sits in the ca...: [H2] add "Close after silence" card at end of Rules tab (switch, days, warning days, note), read-only on published; M; dossiq-only
- #6420 Case type Rules tab: the condition field list shows "status" in lowercase: [H3] 'Status'; S; dossiq-only
- #6421 Case type Rules tab: Add condition is disabled without saying why: [H3] pass emptyText explaining what to add and where; S; dossiq-only

## 11. VTH, LHS and inspections
Scope: dossiq-only (some nc-vue). national matrix zeer_ernstig column, warning/pre-announcement templates, LHS card/list links and labels, checklist answer types, duplicate matrix (live check), field inspection cards.

- #6060 LHS recommendation: the shipped national matrix has three consequence columns instead o...: [H2] add zeer_ernstig column + 16 cells per actor type to the seed, upgrade repair that adds the column without overwriting edits; M; dossiq-only
- #6031 (FIX?) Two active enforcement matrices: the lhs-matrix seed added a second "Landelijke Handhav...: [H2] check live: does OR's package import match an active matrix owned by another user when run as __system__? fix lookup to ignore owner/RBAC, add repair collapsing duplicate active matrices; M; needs openregister
- #6062 LHS recommendation: "Draft the pre-announcement" and "Draft the warning" open a picker ...: [H2] ship warning + pre-announcement templates (ideally in filinq, see #7229) and pass template slug; M; dossiq-only
- #6064 LHS recommendation: the case and the inspection in the side cards are not links: [H2] route {name:"CaseDetail",params:{id:…}} and an inspection route; S; dossiq-only
- #6066 LHS recommendations list: the case shows as a UUID, values are raw, and a calculated re...: [H3] fkResolve case title + link, enum labels, disable add (or remove list now the case lists advice, #6059); S; dossiq-only
- #6063 LHS recommendation: the Recommendation side card squeezes its values into a few letters...: [H3] columns:1, sentence-case labels, severity map; S; dossiq-only
- #6067 LHS recommendation: the matrix cell colours are barely visible, and invisible in dark mode: [H3] stronger tints (dark-mode safe), danger > error; S; needs nextcloud-vue
- #6024 VTH settings: the checklist editor shows answer types as raw values ("yes_no_na", "geta...: [H2] switch editor vocabulary to template enum (yes_no_na,text,getal,meerkeuze,photo,meting) with labels, add choices/numericRange/helpText/photoRequired fields, adjust InspectionTemplateMapper; M; dossiq-only
- #6029 VTH settings: an inactive checklist does not say that its step in the case type flow is...: [H2] link flow step <-> checklist template, make flow skip step when checklist inactive, then show note on row; L; dossiq-only
- #6026 VTH settings: inspection checklist names are cut off with no way to read the full name: [H3] wrap title in this card (scoped CSS) or add :title in CnObjectRow; S; dossiq-only (or nc-vue for tooltip)
- #6027 VTH settings: Enforcement strategy does not show or link the decision table the recomme...: [H3] add decision-table row (LhsLookupService::DECISION_TABLE + version), "Open in OpenRegister" link, updated-by; M; dossiq-only
- #6028 VTH settings: the Enforcement strategy labels cannot be translated: [H3] wrap labels/emptyText in t('dossiq', …) and add nl translations; S; dossiq-only
- #6030 VTH settings: "Link activity" and "Add rule" show a plus icon but leave the page for an...: [H3] use OpenInNew icon for both; keep Plus on Add checklist (:484); S; dossiq-only
- #6032 VTH settings: the inspection checklist row menu has no icons and too much empty space: [H3] add icon 'Pencil' and 'DeleteOutline'; S; dossiq-only
- #6072 Inspection in the field: the day-sync and location cards under the phones are missing: [H2] build day-sync card (progress, offline content, validity) and manual address on low GPS fix in checklist-run; L; needs nextcloud-vue (+openregister sync)
- #6074 Inspection in the field: the conflict card shows raw field names, quoted values and tim...: [H3] set fields [answer,notes], fieldLabels, who/when as context, drop quotes; S; dossiq-only

## 12. Procurement
Scope: dossiq-only. contract renewal/termination request, card titles, search by supplier, New contract form, labels.

- #6041 Contracts: there is no way to request a renewal or termination decision: [H2] add controller route + row actions "Request renewal/termination" dispatching DecisionRequestedEvent, hidden without decidiq; M; dossiq-only
- #6042 Contracts: Cards view shows the UUID as title, the ⋯ button overlaps it, and cards run ...: [H2] set objectNameField subject / legalName; card layout overlap check after; S; dossiq-only
- #6043 Contracts: "Search a contract or supplier" does not find contracts by supplier: [H2] add a calculated/denormalised supplierName on supplierContract that full-text search covers, or change placeholder; M; dossiq-only
- #6044 Contracts: "New contract" is the bare schema form (alphabetical fields, supplier as UUI...: [H2] includeFields order + fieldOverrides (supplier fk picker, user picker), fix renewalWarning type/description, require subject, form titles; M; dossiq-only
- #6045 Suppliers: status and quality show raw values in identical grey pills: [H3] add enum labels + colorMap; nl translations; S; dossiq-only
- #6047 Procurement: the Portal accounts tab shows the supplier as a UUID and has no page header: [H3] fkResolve supplierRef to legalName, header like Contracts, labelled enums, sentence-case labels; S; dossiq-only

## 13. Work lists: My work, team queue, all cases, tasks
Scope: dossiq-only (+ some nc-vue). status-less seed cases, colleague filter visible, coverer chip, search refusal, case-type columns, task week lens, queue design, download CSV/Excel.

- #5301 "Cases by Status" shows a "—" bar: seeded cases without a status: [H2] give the seed case the Wmo final status (and 45-deelzaak-seed.json); decide repair step vs manual cleanup for old case-flow dupes; label null group "No status"; S; dossiq-only
- #5302 Assigned to me: choosing a colleague in "Team workload" leaves the view and applies a hidden filter: [H2] keep savedView default:my-work in the push and show assignee as a visible filter chip; mark chip active; M; dossiq-only (filter visibility may need nextcloud-vue)
- #5306 Assigned to me: "Including work you cover" shows for readers who cover nobody: [H3] add a visibleWhen on active substitution (endpoint/initial state) so the chip only shows for coverers; S; dossiq-only (may need quickFilter visibleWhen in nextcloud-vue)
- #5320 All cases: a search the app can't read hides the whole list: [H2] set config.searchRefusal on Cases (manifest + simple overlay), en/nl strings; S; dossiq-only
- #5321 (FIX?) All cases: choosing a case type doesn't bring its columns or field filters: [H2] drive activeScopeLayout and relatedFieldFilters from the caseType filter value, label bar by title; M; needs nextcloud-vue; check live (e2e 8a5fb9235 only covers ?caseType path)
- #5393 Tasks: "This week" shows the whole month while its count shows the week: [H2] drop/clear the default month window when a lens sets dueAfter/dueBefore (or lens wins on colliding key); S; dossiq-only or needs nextcloud-vue
- #5308 Your queue: much of the DqUwWachtrij design is missing: [H2] extend CnWorkQueue (summary, group-by, per-group cards, status pill, row actions, formatted dueAt) and enrich queue items with caseType/status/identifier; L; needs nextcloud-vue + dossiq
- #5310 Team queue: the case line shows "-" for a missing status: [H3] return '' from lookupRelatedName in template context (or have template drop empty parts incl. separator) while cells keep a placeholder; S; dossiq-only
- #5313 Team queue: two table views ("List" and "Table"): [H3] drop "table" from team-queue viewModes; update board; S; dossiq-only
- #5315 My work: "Waiting on the applicant" tile is shorter without a caption: [H3] sameHeight:true on the four tiles (+ zeroText for simple-waiting); S; dossiq-only
- #5318 All cases: Download has no choice between CSV and Excel: [H3] add menu entries csv/excel with descriptions + note, en/nl strings; S; dossiq-only
- #5322 All cases: show milestone progress on each case row: [H3] materialise milestone progress (reached/total/last) on case or batch endpoint, add column formatter; M; dossiq-only (spec milestone-tracking)
- #5303 (FIX?) Assigned to me highlights "All cases" in the navigation instead of "My work": [H3] let the nav match on savedView query (menu entry activeWhen/savedView→parent), else map default:my-work to MyWork; S; needs nextcloud-vue; check live

## 14. Admin settings and integrations
Scope: dossiq-only. links without pretty URLs, connection status reason, time zone select, copy fixes, status schema select, Required apps section, object types.

- #5868 Integrations: connection settings links 404 without pretty URLs (settingsUrl not passed...: [H2] wrap with generateUrl() (split path from ?tab#section) in AdminRoot and a precomputed column value for manifest; S; dossiq-only
- #5871 Integrations: the connections table never says why a connection is on Error, Off or Not...: [H2] add statusMessage as second line (translated), add declared messages to l10n, make StUF message IL10N with params; M; dossiq-only (integriq fallbacks need integriq)
- #6600 Admin settings, General: Time zone is a free text field, but only five zones are accept...: [H2] type select with options from one shared list (initial state); S; dossiq-only
- #6599 Admin settings, General: "Notification texts" shows its title twice: [H3] drop the note's label; S; dossiq-only
- #6601 Admin settings, General: the note under the working days calendar says terms skip holid...: [H3] reword per board (working-day vs calendar-day terms, set per term) + nl; S; dossiq-only
- #6602 Admin settings: the Documentation button opens a page that does not exist (404): [H3] point to /docs/category/admin-guide/ (or add intro page); S; dossiq-only
- #6609 Admin settings, System: "Status schema" can only show "Select a schema"; the register h...: [H3] drop select+mapping (or point at statusRecord) after checking store.js:17 users; S; dossiq-only
- #2452 Integrations page has no Required apps section (REQ-ADMIN-021): [H3] add a Required apps section mounting CnLeafDependencySettings (component section) and unpark the test; M; dossiq-only (library support now exists)
- #6594 Object types: "Open schema" is offered for an object type without a schema and opens Op...: [H2] add visibleWhen {field:schemaId,op:notEmpty}; S; dossiq-only
- #6595 Object types: "New object type" and "Add object type" show a plus icon but leave Dossiq...: [H3] icon OpenInNew; S; dossiq-only
- #5881 VTH settings: "Earlier versions" under Enforcement strategy looks like plain text, not ...: [H3] give it link styling (primary colour, underline, focus ring) or NcButton tertiary; S; dossiq-only

## 15. Personal settings
Scope: dossiq + nc-vue. save-on-change, translations, info boxes, spinner; nc-vue: link markers, scroll padding, scrollspy, walkthrough step, focus.

- #5343 Personal settings: "Link mail to cases" needs a Save button while the rest saves straight away: [H2] save on change, drop button, keep result notice; S; dossiq-only
- #5344 Personal settings: Dutch word "waarnemer" in English substitution texts: [H3] English source strings + nl.json translations; S; dossiq-only
- #5348 Personal settings: Daily overview shows two info boxes the design doesn't have: [H3] drop nothing-waiting, render source as muted help line; S; dossiq-only
- #5351 Personal settings: Notices replaces the whole table with a spinner on every change: [H3] full spinner only on first load, small corner indicator on reloads; S; dossiq-only
- #5335 Personal settings: links to Nextcloud's settings look like tabs of the dialog: [H3] render link.icon + OpenInNew marker and aria-label "opens Nextcloud settings"; S; needs nextcloud-vue
- #5341 Personal settings: a section's heading touches the top after choosing it in the navigation: [H3] scroll-padding-top:20px on sections pane; S; needs nextcloud-vue
- #5342 Personal settings: the highlighted section doesn't follow scrolling: [H3] IntersectionObserver on sections updating selected/aria-current; S; needs nextcloud-vue
- #5345 Personal settings: the walkthrough section doesn't say at which step you are: [H3] render "You're at step N of M: title" from progress + manifest walkthrough; S; needs nextcloud-vue
- #5347 Personal settings: focus starts on a link that leaves the app: [H3] set initial focus on first own section/heading; S; needs nextcloud-vue

## 16. Address and location
Scope: needs nextcloud-vue (+integriq). picked address saved with BAG id, field keeps value, manual-mode labels, BAG check state.

- #6052 Add location: an address picked from the search is saved as a free address, without coo...: [H2] library lookup by pdokId; dossiq read bagAddressId/location; integriq pass parcel; M; needs nextcloud-vue (+integriq)
- #6053 Add location: the search field empties after picking an address: [H3] bind modelValue to the chosen address; S; dossiq-only
- #6054 Add location: when address search is down, the manual fields have no labels and lose wh...: [H2] library: visible labels + carry search term; dossiq: manual-mode hint and BAG note, description field on case-location; M; needs nextcloud-vue
- #6055 Add location: the dialog never shows the BAG check state or the year built: [H3] show integration.bag.check state, per-address checked badge, bouwjaar, notice when check unavailable; M; dossiq-only (after #6052)

## 17. Contacts and organisations
Scope: dossiq + nc-vue. data protection pill visible, column sizing, relationship filter.

- #5820 Contacts: the "Data protection" pill next to the BSN is hidden by the ellipsis: [H2] widen column to ~240px and let the pill not shrink (BSN truncates first) in nextcloud-vue; S; dossiq + nextcloud-vue
- #5826 Organisations: icon, name and heading drift apart on wider screens: [H3] leave one data column unsized (Name) or stop checkbox/icon columns from growing; S; dossiq + nextcloud-vue
- #5821 Contacts: filter on relationship (employee of, has relationship, without relationships): [H3] relation filter panel via _related filters on relationship schema (active only) + "without relationships" count; L; dossiq + needs openregister (#9616 for MariaDB)

## 18. nextcloud-vue layout and cosmetics sweep
Scope: needs nextcloud-vue. card widths, pills, table wrap, selection bar, nav header/footer/My views, hover, captions, view-switcher cursor, links-not-buttons, features page actions, access-purpose dialog texts, sort placeholder, credential icons, download busy state, nav lag.

- #5304 Assigned to me: cards with a long status grow wider than their column: [H3] min-width:0 on card + ellipsis pill; fix together with #5324; S; needs nextcloud-vue
- #5324 All cases: cards view has cards of uneven width and an overlapping footer: [H3] min-width:0 on card and cell renderer, date nowrap+flex-shrink:0; canonical for #5304; S; needs nextcloud-vue
- #5305 Assigned to me: the note under the list touches the bottom of the page: [H3] give page-placed notice bottom margin = side gutter; S; needs nextcloud-vue
- #5309 Team queue: "Work in stock per case type" cuts off its number columns: [H2] let the first column wrap/ellipsis with min-width:0 in record-list table; S; needs nextcloud-vue
- #5311 Board view: long labels stick out of the cards: [H3] max-width:100%;min-width:0;ellipsis + title on board pill; S; needs nextcloud-vue
- #5312 Team queue: the selection bar lands over the list and stays at a fixed spot: [H2] add a "band" grid area between bar and body, body row auto; S; needs nextcloud-vue
- #5319 All cases: long status names are cut off in the table: [H2] let .cn-status-badge in td wrap (white-space:normal) as the side-panel rule already does; S; needs nextcloud-vue
- #5376 Case sidebar: tab labels are cut off and the hover highlight drifts when the tabs scroll: [H3] wrap tabs or shrink min-width / icon-only, no scrolling strip; S; needs nextcloud-vue
- #5379 More menu: the admin tag after admin-only entries is never shown: [H3] put the tag text in a CSS var on the li or render a span in the action; S; needs nextcloud-vue
- #5381 Search plan dialog: the "Remove" button is squeezed to "R…": [H3] flex-shrink:0 on the remove button; S; dossiq-only
- #5395 Tasks table: deadlines cut off and titles broken mid-word while Handler takes all spare width: [H3] give Handler a width and leave Task/Subject unsized (or min widths), wrap titles on word boundaries; fix auto layout at 1440 in nextcloud-vue; S; dossiq + nextcloud-vue
- #5829 View switcher: disabled views show a normal cursor over the icon: [H3] add `.cn-actions-bar__view-toggle-btn--disabled * { cursor: not-allowed }`; decide hiding never-openable segments separately; S; needs nextcloud-vue
- #5830 Board view: empty band under a one-line card title: [H3] min-height:0 on checkbox, margin-block-end:-8px on menu wrap; S; needs nextcloud-vue
- #5287 (FIX?) Header shows the logo and app name twice; divider doesn't line up with navigation: [H3] hide #header logo + active app-menu entry when CnBrandBar is mounted, align divider to nav width; check live; S; needs nextcloud-vue
- #5288 (FIX?) "Advanced" button in the navigation footer doesn't match the design: [H3] style the settings toggle like a footer nav item (icon size/position, label font); check live; S; needs nextcloud-vue
- #5289 (FIX?) "My views" sits between the regular menu items instead of at the bottom: [H3] render the My views group anchored at the bottom of the list (above #footer); check live; S; needs nextcloud-vue
- #5297 Rows with an action button ("Your teams' queue") have no hover effect: [H3] give --action rows the row hover and stretch the title link over the row with the button stacked above; S; needs nextcloud-vue
- #5299 "Completed this month" caption reads "avg days" without a number: [H3] in CnStatWidget drop the caption (or use a declared emptyText) when a token resolves empty; also fix simple-closed-month ": 0"; S; needs nextcloud-vue
- #5285 (FIX?) Main navigation toggle is very laggy when opening and closing: [H3] profile; likely throttle/suspend widget ResizeObservers during the nav width transition; check live on Dashboard; M; needs nextcloud-vue
- #5296 Navigation uses buttons and click handlers instead of links: [H2] render navigating rows as router-link/<a> across the listed nc-vue widgets, and links in dossiq's WorkloadSummaryBar/contactDocuments/integriqConnections; M; needs nextcloud-vue
- #5314 Download shows no loading state while the export is prepared: [H3] fetch as blob with busy state + error toast, save via object URL with Content-Disposition name; M; needs nextcloud-vue
- #6034 Features and roadmap: the "conduction.nl" link in the notice looks like plain text: [H3] style notice link (link colour, underline, focus) in library, bump; S; needs nextcloud-vue
- #6035 Features and roadmap: the notice is missing "Missing something? Suggest a feature.": [H3] library: accept noticeLinks array / suggest link in notice; dossiq: add sentence; S; needs nextcloud-vue
- #6036 Features and roadmap: Actions → "Build on this app" opens /apps/openbuilt, which is a 404: [H2] library default to /apps/buildiq and hide entry when not installed; dossiq can override meanwhile; S; needs nextcloud-vue
- #6037 Features and roadmap: Actions → "AI skills" opens a page that does not exist: [H3] point to an existing page or hide entry when no URL; S; needs nextcloud-vue
- #6038 Features and roadmap: the Actions menu has no icons and too much empty space: [H3] add icons in library menu entries; S; needs nextcloud-vue
- #6050 Case purpose dialog: the "This makes you the case's handler." hint is not linked to its...: [H3] a11y: render hint in NcCheckboxRadioSwitch #description (aria-describedby); S; needs nextcloud-vue
- #6051 Case purpose dialog: after cancelling, the page says "This record …" instead of speakin...: [H3] library reads closed-state texts from config.accessPurpose; dossiq sets them (manifest.json:3433); S; needs nextcloud-vue
- #6610 All cases: the line under the title and under the cards always say "sorted by deadline"...: [H3] library {sort} placeholder, use it in the three texts (or drop order words); S; needs nextcloud-vue
- #5363 Credentials: service tiles show only a first letter, so many look the same: [H3] add icon field to OR provider catalogue + kind icons for generic types, draw it in CnCredentials; M; needs openregister + nextcloud-vue

## 19. Labels, enums and translations
Scope: dossiq-only. x-enum-labels on user-facing enums, sentence case, Dutch feature titles, byte vs char offsets.

- #2619 193 of 194 enum properties carry no x-enum-labels, so surfaces render raw values: [H2] add x-enum-labels to user-facing enums starting with case.* (priority, confidentiality, archiveStatus, paymentIndication) and informatieobject.direction; consider a gate; M; dossiq-only
- #5300 English labels mix Title Case and sentence case: [H3] sweep remaining Title Case labels in manifest/menu-layout/l10n en to sentence case; S; dossiq-only
- #6033 Features and roadmap: about half the feature names are in Dutch in the English UI: [H3] translate the English title fields; S; dossiq-only
- #1295 (FIX?) Woo LLM assist: reconcile byte vs character span offsets: [H3] check: feed a name with accents through the redaction review and compare highlights; normalise to character offsets at the hermiq boundary; S; dossiq-only

## 20. Integration hand-overs and features (spec first)
Scope: dossiq-only, M/L. BRP/KVK ownership, registry-backed fields, WKPB flag, leaver query, calculation catalogue, permission selector, integriq call log, mail-to-PDF, filinq template leaves, sub-case unlink job.

- #3187 Declare BRP and KVK records as source-owned and show who owns a party: [H2] declare sourceConfig.ownershipMode/disappearancePolicy on brpPerson/kvkCompany syncs, show ownership on contact/party, drop plain delete for source-owned; M; dossiq-only
- #3188 Declare registry-backed fields on a case type instead of fixed BAG, BRP, KvK slots: [H2] add a source input on propertyDefinition (CT-1) backed by integriq property-sources, then fold the fixed slots onto it; L; dossiq-only (OR key per openregister#4168)
- #3189 Declare the WKPB flag and the registry binding on the case type: [H2] add a caseType WKPB flag that hands the restriction to integriq's WkpbGateway on decision, plus an instance registry-binding setting; M; dossiq-only
- #3226 Answer integriq's open-work query when an account leaves: [H2] add a listener for OCA\Integriq\Event\OpenWorkQueryEvent answering the leaver's open cases/tasks by name; S; dossiq-only
- #2751 Handover: the OpenRegister calculation catalogue, for property-definition-management: [H2] build the catalogue-driven expression builder with a try button on calculation-evaluate in the case-type property editor; M; dossiq-only
- #2792 The permission catalogue answers, so the role editor can offer a set (Q13.25): [H2] add a permission selector to RolEditorDialog fed by /apps/openregister/api/permissions and check mandate decisionTypes/caseTypes against it; M; dossiq-only
- #3186 Retire StufRetryJob's own retry schedule and show integriq's call log on the case: [H3] add a case widget reading integriq call_log filtered on the case trace; M; dossiq-only
- #3452 EmailPdfRetryJob is parked until a filinq mail-to-PDF adapter exists: [H2] resolve filinq's mail-to-PDF adapter when it exists, run as BackgroundServiceAccount, re-register the job; M; dossiq-only (blocked on filinq adapter)
- #7229 Use filinq's template leaves on the case and retire DossiqMergeTemplateNode: [H2] place filinq-generate-document leaf on the case documents surface instead of GenerateDocumentDialog, scope case templates in filinq; M; dossiq-only (needs filinq installed)
- #793 perf: unlinkSubCases() issues up to 200 synchronous saveObject() calls inside one request (openregister#: [H2] hand the unlink to a QueuedJob and return 202 + progress; M; dossiq-only

## 21. Dashboard widgets and new cards
Scope: dossiq-only. advice requests, milestones, complaints, advice pile-up, retention report, decision letters, save as draft.

- #5290 Dashboard: build the "Open advice requests" widget: [H3] add a dashboard widget over /api/consultations/due-soon + overdue, link target = an advice inbox page (also missing); M; dossiq-only
- #5291 Dashboard: build the "Milestone progress" widget: [H3] add a per-milestone aggregate endpoint on MilestoneService + bar-list widget; M; dossiq-only
- #5292 Dashboard: build the "My complaints" tile: [H3] add a record-list/stat tile for the reader's open complaints with late/5-working-days counts; M; dossiq-only
- #5293 Dashboard: signal the coordinator when advice piles up at an advisory body: [H3] daily job + notifier subject + month-vs-last-month response time + coordinator card; M; dossiq-only
- #5279 feat(reports): a retention report behind the Archivering card: [H3] openspec change for the retention report + report page listed only on the reports page, point the card at it; M; dossiq-only
- #5370 Case page: list a case's decision letters, what is valid and what is replaced: [H3] add a record-list card over beschikking filtered on case, state pill (Geldt nu/Vervangen door/Concept), "Start a correction" act; L; dossiq-only (check overlap with dossiq-decisions-to-decidiq change)
- #5329 New case: no way to save a new case as a draft: [H3] add "Save as draft" footer action creating with isDraft and no term bind (REQ-LIFE-14), notice + start/delete; L; needs nextcloud-vue (second submit) + dossiq

## 22. Docs, spec and cleanup
Scope: dossiq-only. docs content, NL docs, OAS file, custom pages, stale spec scenarios, e2e coverage, dossiqIntegration schema removal, portal header comment, CI addresses register.

- #440 [product-pages] Author UseCases/ and Integrations/ canonical content: [H3] write UseCases per audience + one Integrations page per system (OR, integriq, decidiq, BRP/KvK, DSO, Berichtenbox); load writing skill; M; dossiq-only
- #441 [product-pages] Dutch translation pass + re-enable nl locale: [H3] translate intro/installation/Features/UseCases/Integrations/Technical/user-guide into docs/i18n/nl; L; dossiq-only
- #442 [product-pages] Ship static/oas/procest.json OpenAPI spec for Redocusaurus: [H3] copy/generate root openapi.json into docs/static/oas/dossiq.json at docs build; S; dossiq-only
- #514 Eliminate type:custom pages — push to Tier-4 / ADR-024: [H3] convert the 3 internal ones to typed pages, record the 3 public pages as Tier-4 exceptions, then close; M; may need nextcloud-vue for public page types
- #2577 Published spec contradicts shipped behaviour: REQ-BVL-002 pages stay routable: [H3] replace REQ-BVL-002 with D1 of the archived page-topology-cleanup (routes retired); S; dossiq-only (spec)
- #2583 performance-hardening: two scenarios describe a retired controller, a third names the wrong class: [H3] retire scenarios 1-2 (or point them at OR's audit trail), rename scenario 3 to SubstitutionAccessGuard::allSubstitutions; S; dossiq-only (spec)
- #2591 CT-15's seven tabs have no test, and the walkthrough has no capability: [H3] add e2e (or reason-bearing excludes) for CT-15b..f, cite the walkthrough tests to getting-started-tour; modal-vs-page rule stays an ADR-044 fleet question; M; dossiq-only
- #2716 Remove the dossiqIntegration schema one release after the connection registry lands: [H3] remove schema + config key + mock entry, add a repair step deleting leftover rows (#2715 long released); S; dossiq-only
- #3132 Portal provider header still says a bezwaar cannot be filed through the portal: [H3] rewrite the class header to match shipped createBezwaar/replyToMessage with crossRefs, drop portaliq#16; S; dossiq-only
- #2454 (FIX?) CI cannot provide the OpenRegister addresses register, so one pdok e2e leg always skips: [H3] wait for OR add-addresses-register and install it in CI (option 1); no dossiq code change; S; needs openregister

## 23. Live checks (FIX?) before any code
Scope: check live. admin settings freeze, federation round-trip, case edit flake, blank-uid ChecklistGuard, search finds no case documents (then content search).

- #1292 (FIX?) Admin settings page freezes the browser tab (main thread blocked, editor unreachable): [H1] check live: load /settings/admin/dossiq with nc-vue at or above #2615 and call page.evaluate; close if responsive; S; needs nextcloud-vue bump
- #1296 (FIX?) Federated cases: prove the OCM round-trip against a second live Nextcloud: [H2] check live: share, accept, transfer, revoke between two instances (local fed1/fed2 test pair exists under ~/oc-federation-test); M; needs openregister
- #1454 (FIX?) cases-crud: editing a case intermittently does not persist (PUT accepted, old value): [H2] remove the fixme on nc-vue 2.312 and run it 10x; if still flaky assert the submitted PUT payload (edit-dialog reseed race in CnDetailPage); check live: edit title via Actions > Edit; S; needs nextcloud-vue if it reproduces
- #2406 (FIX?) ChecklistGuard passes on a blank uid, but only in derive mode: [H2] refuse a blank uid in evaluateCaseTasks (as StatusChecklist::tasksFor does) to make it explicit; check live: occ transition with blank uid on a case with unticked tasks in derive mode; S; dossiq-only
- #6606 (FIX?) Search page: Documents never finds a document on a case: [H2] check live as a non-owner; else switch kind to informatieobject records with case resolved via zaakinformatieobject; M; maybe nextcloud-vue
- #6607 Search page: no search in document content and no matching passage on a document hit: [H2] unbuilt capability 9.6; L; needs openregister + nextcloud-vue (after #6606)


## Ruben's decisions (8 Dec 2026)
#6410 refuse deleting a status/result/role type that cases use; #3458 the background account skips and logs sensitive transcripts, org-scoped jobs loop over every organisation; #829 a grant-handler role from the case type's rights signs/publishes/approves/finalises subsidy decisions; #6025 a checklist must have a case type; #1300 delete the 4 orphaned grant/adapter methods; #625 retire ADR-023 requireAction for dossiq, keep the per-object guards from #805; #307 close (ZGW callers are JWT clients); #2624 drop the 3 never-reporting required checks on beta/main and require the real job names (a branch-protection change: write the exact change as a NOTE for Ruben, lanes do not edit protection); #6071 field inspection only in Portaliq, remove the in-app page; #5390/#5373 'Next step' stays the lifecycle menu and links to the decision dialog, a separate 'More tabs' control beside the tab row; #5323 mark personal fields in the schema and add an OpenRegister export option that leaves them out; #5350 keep the board's wording; #6402 'In the list' editable; #6411 role types show usage and the Nextcloud group; #6065 'legalised' derived from a linked permit case.
Rules: one batch = one PR into dossiq development with `Fixes #n` (closes on merge); lease `leases/dq-issues-<batch>.lease`; nextcloud-vue parts as their own PR through the coordinator queue; never merge or touch another developer's PR.
