# pipelinq pixel pass, live-pipelinq-6, 2026-12-07

Stack: NC 34 + PostgreSQL 16, php -S, OpenRegister main 8979f3cd, pipelinq development, ci-seed.sh + Zuiddrecht example set, menu_structure simple, user daan.verbeek in nl, 1440px. The browser runs in English, so anything that follows the browser instead of the Nextcloud language shows up. Boards come from design-system main (screens-src/zuiddrecht) and were compared by screenshot and DOM text. Claimed: PqTicketMore, PqTicketLocked, PqSendMessage(+Consent), PqCallOutcome, PqCallNewContact, PqComposeLetter, PqRescheduleAppointment; then PqConvertRequest, PqSetup, PqWebchat, PqWorkspaceCustomer and PqMobile (no earlier report mentioned them). filinq development was added to the stack for the letter boards.

## Fixed and merged
- pipelinq#4801 PqTicketLocked: the banner reads "Vergrendeld door Daan Verbeek op 7 december 2026 om 09:17. Niemand kan dit ticket wijzigen of verwijderen. Moet er toch iets veranderen? …". It was the uid and a short date. Also record-lock e2e: the ticket edit button reads "Save changes"; 5/5.
- pipelinq#4804 PqTicket/PqTicketMore/PqTicketLocked head line: "telefonisch · ontvangen 28 oktober" (was "28 okt"). A finished ticket with a resolvedAt reads "telefonisch · afgerond 2 november".
- pipelinq#4806 PqRescheduleAppointment (and the booking page and cancel dialog): slot days follow the Nextcloud language. It was "Tuesday, December 8" in a Dutch dialog.
- pipelinq#4809 PqSendMessageConsent: "Toestemming voor sms: onbekend", as the send-message spec scenario says (was "SMS").
- pipelinq#4810 PqCustomer "Bereikbaar via": every preferredChannel in words (Anna de Vries read "whatsapp").
- pipelinq#4815 PqComposeLetter: the letter dialog offered no templates at all. filinq answers ObjectEntity rows, and the adapter's (array) cast hid id and name. Now both Zuiddrecht templates are listed; phpunit Letter 29/29.
- filinq#2716: the Zuiddrecht set's Lindelaan documents are optional, so filinq's fragment (with pipelinq's letter templates) installs without dossiq. Before this, the whole fragment was refused.
- pipelinq#4817 "(optional)" keeps its space after field labels (CtiDisposition, Letter, NewContactIntake). It read "Contactpersoon(optioneel)" because the compiler strips a leading space; a guard test now catches the pattern.
- nextcloud-vue#3216: CnWalkthrough's step title ("Step 1 of 8: Welkom bij Pipelinq" in a Dutch tour), Skip, Continue and "Continue in {app}" in en + nl. Needs pipelinq's next @dev bump.
- nextcloud-vue#3217 PqMobile: rows in group cards keep a 14px inset. On a phone, Mijn werk's titles and dates sat against the card border. Needs pipelinq's next @dev bump.
- pipelinq#4824 e2e client-letter opens the header's More menu (Make a letter). With filinq + the Zuiddrecht templates: 3/3, including download and timeline (it was 2 failed and 1 always skipped).
- openregister#13840 (open, MERGE PLEASE queued): the action list's unavailable reasons in Dutch. The ticket More menu read "Aan mij toewijzen — This object is already assigned.".

## Checked, no app change
- PqCallNewContact (NewContactIntakeModal): title, eyebrow, warning note, fields, footer and buttons match the board (read from source plus the nl catalogue; it opens only from a telephony webhook).
- PqRescheduleAppointment: the rest matches (eyebrow, Nu/Nieuw, note, buttons).

- PqConvertRequest (link a website request to a client): matches the board (Bakkerij De Graaf / Joke Smit request).
- PqComposeLetter with a template: preview, "Voor je ingevuld" (4 of 4) and "Versturen als" match. The differences are template text and data.

## Not compared
- PqSetup: the first-run wizard does not open on an instance whose registers exist, even with setup_completed_version cleared (restored afterwards).
- PqWorkspaceCustomer, PqCallOutcome, PqCallNewContact live: they need a call from a telephony webhook (signed); compared against source only.
- PqWebchat: no page. The web-chat-and-handover spec routes chats through the Queue, while the board draws a separate multi-municipality chat inbox (design/spec question).

## Open (build or library)
- PqMobile: on a phone every page header is inset 84px (the board look's 56px clears the navigation toggle, which overlays the content while the navigation is closed). The board's phone layout has no toggle. Needs a phone header design in the library, not a padding change.
- PqTicketLocked: the header "Vergrendeld" pill. CnDetailPage draws only the type and status pills, so a third, conditional pill needs a library change. The board's banner "Ontgrendelen" button is not there either.
- PqTicketMore: the board puts "Omzetten naar een Woo-verzoek" and "Omzetten naar een zaak" in More; live offers them as body sections (Woo, Zaak). Live has "Markeren als ongelezen" and "Doorzetten", which the board lacks. The help items' wording ("Een functie aanvragen" vs "Functie aanvragen") differs between boards too, so it was left alone.
- PqCallOutcome (CtiDispositionModal): the board has Categorie*, Opvolgen op, Samenvatting*, Gekoppelde zaak, Klanttevredenheid 1-5, the "Velden met * zijn verplicht…" footer and "Snel afronden"; live has subject, outcome, escalation queue and notes. Build work (cti-screenpop-adapter / customer-satisfaction).
- PqSendMessage: the board shows both channels' consent lines plus the "Bij sms is de toestemming nooit vastgelegd…" hint, and a WhatsApp photo attachment; live shows only the chosen channel. PqSendMessageConsent's record-consent block shows live only for an opted-out channel, not an unknown one (the send-message spec allows sending while unknown).
- PqCustomer "Bereikbaar via": always the mail icon. The facts widget has no per-value icon.

## e2e (development c37c066, full menu, admin en, 10 specs touching this run's changes)
record-lock, appointment-booking, client-letter, client-management, contact-channel-details, ticket-decisions-tab, ticket-handover-history, phone-history, correspondence-language, request-management: 44 passed, 3 failed, 1 skipped.
- client-letter x2: fixed by #4824.
- request-management:136 "channel column": stack residue. The newest rows are record-lock's own e2e tickets with channel `phone`, which the spec's regex (/web|telefoon|email|balie/) does not list. It also shows that the full-menu Tickets list prints the channel code as stored ("phone"); the ticket page names it through valueLabels. Open: give the Tickets index's channel column the enumText formatter (check the simple layout's override first).
