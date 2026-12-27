# Lane mail-to-ticket-links-1222: a ticket made from an e-mail is not linked to the mail and gets no contactmoment

Repositories: ConductionNL/pipelinq (base `main`), ConductionNL/openregister (base `main`) for the mail sidebar "Koppelingen" / linked-entity store. Write `Refs #n`, never `Closes`.

## Ruben's report (22 Dec 2026, cloud.conduction.nl: pipelinq 0.6.0-beta.11, openregister 2.2.0-beta.5, mail 6.0.0-beta.4, with two screenshots)
"Ik heb uit een email een ticket geopend, dat is goed gegaan, het ticket bestaat nu, maar ik zie bij de email het ticket niet als gekoppeld terugkomen en ik zie bij het ticket de mail niet als contactmoment."

Observed:
1. **Mail side.** In Mail, the message "Beveiligingsmelding" (Google, no-reply@accounts.google.com, 22 Dec 10:08, mailbox support@conduction.nl) shows the Koppelingen panel with "Gekoppeld aan: Nog nergens aan gekoppeld" after the ticket was created from it.
2. **Ticket side.** The pipelinq ticket "Beveiligingsmelding" (Verzoek, Wacht op klant, Kanaal E-mail, ontvangen 22 december 10:08) shows "Contactmomenten 0". The e-mail should be the first contactmoment (channel e-mail, direction inbound, linked to the message).
3. **Wrong customer.** Klant = "Gemeente Demo — Entity Notes Showcase" (an example organisation), for a sender at accounts.google.com. Matching must not fall back to an unrelated organisation; with no match the ticket has no customer and offers to pick or create one.
4. **Description.** Omschrijving holds the raw mail as one flattened text run ("From: Google <...> Received: 2026-12-22 Mail: 7/193654 ...", the link glued onto the text). Use the plain-text body with paragraphs kept, not the header dump.
5. **Gesprek.** The conversation shows "Medewerker 22 dec, 10:59: Bedankt voor uw melding, we pakken het op!". Check whether this auto-acknowledgement was SENT as e-mail to no-reply@accounts.google.com. An automatic reply must never go to a no-reply / noreply / mailer-daemon address or to a message with `Auto-Submitted`/`Precedence: bulk` headers. If it was sent, report it in the hand-back.

6. **"In behandeling nemen" does not assign.** Same ticket (PQ-2026-0011, id 82871584-3c63-4106-996e-8bc75f2d8070): statusChanges new 09:55:05Z, in_progress 09:58:55Z (Ruben took it), awaiting_customer 09:59:31Z (when the "Bedankt voor uw melding" reply was posted), and `assignee` stayed null. So Vandaag's Klanttickets card (assignee @me) showed 0 and the ticket was missing from "in behandeling". Taking a ticket in behandeling sets assignee to the current user (unless already assigned). The laptop set assignee=ruben by hand on this ticket on 22 Dec.
7. **A reply moves the ticket to "Wacht op klant".** Check that this is intended only for a reply that asks the customer something; an acknowledgement ("we pakken het op") keeps the ticket in behandeling. Put the rule in the spec.

## Work
- Creating a ticket from a mail stores the link both ways in the same transaction: the mail's Koppelingen lists the ticket (and the ticket shows the mail), and a contactmoment for the mail is created on the ticket.
- Fix 3, 4 and 5 as described; tests for each (unit and an API-level test of create-from-mail).
- Backfill is not a migration (Ruben's rule): describe how the laptop can link Ruben's existing ticket by hand if needed.

## Verify
PHPUnit (`--no-coverage`) + vitest + lint in each repo, with main merged in, plus `vendor/bin/hydra-gates --scope-to-diff --base origin/main`. Live on a Nextcloud 35 with Mail + pipelinq + openregister: create a ticket from a mail, see it under the mail's Koppelingen and as contactmoment 1 on the ticket; a no-reply sender gets no acknowledgement mail. Do not release; the laptop releases and deploys.

## Hand back
`READY pipelinq#<pr> [openregister#<pr>] mail-to-ticket-links-1222 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
