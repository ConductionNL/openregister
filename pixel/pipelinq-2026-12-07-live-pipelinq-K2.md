# pipelinq pixel pass, live-pipelinq-K (second run), 2026-12-07

Stack: NC 34 + PostgreSQL 16, php -S, OpenRegister main, pipelinq development, ci-seed.sh + Zuiddrecht example set, admin in Dutch, menu simple, 1440px. Boards from design-system main (screens-src/zuiddrecht), compared by screenshot and DOM text. Took boards no report had compared (claimed in log.txt).

## Fixed and merged
- pipelinq#4770 PqJourney: header line "flow samengesteld · 4 contacten bereikt" (run count; a non-compiled flow names its state alone); nl Compiled "Samengesteld".
- pipelinq#4771 nextcloud-vue dev.55 -> dev.59 (brings nc-vue #3175 #3176 #3177 #3179 #3181 named in the 7 Dec reports).
- pipelinq#4772 back-office dates/numbers follow the Nextcloud language, not the browser (11 components; journey run log "6 dec, 08:00", was "Dec 6, 08:00 AM").
- pipelinq#4773 journey History "Bijgewerkt" (was raw "update").
- pipelinq#4774 PqEvent: registration status Bevestigd/Wachtlijst (was confirmed/waitlist), dates "12 jan 2027, 21:30" (was 12-01-2027, 21:30:00), Aanmeldingen list heading (was the slug eventRegistration).
- pipelinq#4775 PqService: header "20 minuten · online te boeken" (a service without price read "20"), buffer "0 min / 5 min", bookings caption, appointment rows "di 8 dec, 14:00".
- pipelinq#4776 PqAppointment: header "Dinsdag 8 december 2026, 14:00 tot 15:00 · telefonisch geboekt op …", dates as dates, linked request "In behandeling" (was in_progress), "Niet geannuleerd".
- nextcloud-vue#3200 data widget emptyValue applies to a field with a formatter (PqAppointment "Herinnering verstuurd: Nog niet"; needs the next @dev in pipelinq).
- nextcloud-vue#3201 field-list table column format currency (PqPriceList "€ 95,00"; needs the next @dev in pipelinq).
- pipelinq#4777 PqPriceList on the board frame (pill, breadcrumb, tabs, Lijst side card, dates); e2e price-lists 3/3.
- pipelinq#4778 PqDeliveryMonitor: progress counts a mail once ("62% · 640 van 1.040", was "79% · 1.537 van 1.937"), header names the mailing list and the start.
- pipelinq#4785 segment Audience and the status columns of cash shifts, mailing lists, programmes, call reviews read as words (were contact/customer, open/reconciled, active); a sweep of all manifest badge columns finds no other bare code.
- pipelinq#4786 nextcloud-vue dev.59 -> dev.61: #3200 and #3201 live (PqPriceList "€ 85,00"; PqAppointment "Herinnering verstuurd: Nog niet", "Kosten bij niet verschijnen: Niet in rekening gebracht").
- pipelinq#4788 PqAdminPointOfSale nl words (Testomgeving, Pinautomaat, API-sleutel, Webhookgeheim, Testmodus (niet echt afschrijven), Laatst ingelogd).
- pipelinq#4789 PqAdminMarketing "Laatste import: gisteren 06:10" (was the raw ISO moment; also on the Search queries page); "verzendingen", not "blasts".
- pipelinq#4790 PqAdminConnections CTI and inbound messaging wording (schermmelding, klikken om te bellen, Standaard uitgaand nummer, Verwijzing naar sleutel in OpenConnector).
- pipelinq#4792 ticket page Contact moments and Related tabs (PqTicketContactMoments, PqTicketRelated); ticket e2e specs 21 passed, handover-history flaky (green on two reruns).
- pipelinq#4779 + #4780 PqAdminPortal latest actions: words ("Ingelogd", "Aanmelden mislukt", was login-success) and the person ("Henk Bakker", was the account uuid).

- PqSegmentBuilder list, PqNewsletterAttribution (Toeschrijving): checked; differences are data (no attribution seed) and the Audience codes fixed in #4785.

## Checked, no app change
- PqNewsletterABTest (A/B tab): matches (data differs only).
- PqReceipt (POS transaction), PqBookingLink, PqIntakeForm list: match the board (data differs only).
- PqFlow is a flow-step feature board (label on a lead), not a page.

## Open
- PqChannelAnalysis (/rapportage/channels): needs a build, not a pixel fix. ChannelComparisonSection hard-codes FCR 0% and shows the SLA target as the result, channel codes are raw and split (telefoon + phone, email), no weekly chart, no deltas or share; the board draws contacts per channel per week and a per-channel table against the previous period.
- PqEvent: campaign crumb (library breadcrumb takes one crumb), "Wat een deelnemer krijgt" preview, "Wie er was" attendance, waiting-list position; cramped heads in the narrow Aanmeldingen table (known head-control width).
- PqPriceList: Standaardprijs column, "Gebruikt op", "Andere lijsten voor dezelfde klanten", row actions.
- PqService: client and resources on appointment rows; "Annuleringsbeleid" reads Gratis (shared nl "Free"), board "Vrij".
- PqAdminPortal: sign-in means "(DigiD)" and the object column need the audit event to carry them.
- PqAdminConnections: the board's "Webhook-gebeurtenislog" card is not built.
- PqTicketRelated: the board groups by kind (Afspraken, Klant, Zaak, Documenten, each with Item koppelen); the library's related widget groups by source.
- Not compared this run (dialogs on the simple-structure ticket/contact pages): PqTicketReply, PqEditTicket, PqConvertTicket, PqNewRequest, PqTicketMore, PqTicketLocked, PqSendMessage, PqCallOutcome, PqCallNewContact, PqComposeLetter, PqRescheduleAppointment.
