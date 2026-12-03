# Ministry movie: working from the mailbox (Dutch)

Ruben, 3 December 2026. A recorded Playwright run with Dutch captions on the
ministry setup of ConductionNL/workspace-demo (`./demo up ministry --with office
--lang nl`, Ministerie van Voorbeeldzaken, Rijkshuisstijl colours only, no Rijks
logo). Every step works live. Same production as the KVK and Zuiddrecht movies.

## The idea

A ministry employee works from her mailbox and her documents, and manages from
them. Mail is the central theme: notes and tasks are put on mails, and the
dashboard shows them back.

## The flow (the cast is the voorbeeldzaken set's; pick the fitting people)

1. Wouter Dijkstra (policy officer, Wdto) logs in and opens Mail.
2. A mail comes in (e.g. from the Koepel Digitale Gemeenten about the Wdto).
3. From the mail he puts a note on it and a task with a due date.
4. From the same mail he creates a work item on the project 'Wet digitale
   toegang overheid' (a Nextcloud Deck board); the mail is linked to the card.
5. He creates a document for it (e.g. a 'Nota' .docx) from the work item or the
   mail, writes in it in Euro-Office.
6. The card moves across the Deck board (Binnengekomen > In behandeling > Ter
   besluitvorming > Afgerond).
7. The document goes through a decidiq decision process (submitted, advised,
   decided by the right person), the decision recorded on it.
8. The ministry dashboard (launchpad Vandaag, board LpToday) shows the mail's
   note and task, the work item and the decision back to Wouter (and his
   manager Hans Koster sees the sign-off).

## App side (cloud lanes), please hand back what each needs

1. **Apps in the ministry setup**: Deck, decidiq, and whatever holds mail notes
   and tasks (Tasks/Calendar VTODO via OpenRegister?). Name the release versions
   or commit pins and seed calls.
2. **Note and task on a mail**: the route in the Mail UI (the OR Koppelingen
   sidebar or another) for a note and a task with due date on one mail, and
   where they show up again (Vandaag widgets).
3. **Mail to Deck card**: create a card on a project board from a mail, with the
   mail linked to the card. Example data: the Deck board for the Wdto project
   with its lists, in the voorbeeldzaken set.
4. **Document through decidiq**: create a document from the card or mail, and
   the minimum, demo-sized decidiq path from submission to recorded decision,
   with which users click what. Generic: procedures are configuration.
5. **Dashboard**: Wouter's and Hans's Vandaag show the note, the task, the card
   and the decision.
6. Hand back: `HANDBACK ministry-movie <repo>@<sha> <seed calls> <click path>`.

## Rules

Procedures are configuration, code generic; fictitious data; Rijkshuisstijl
colours, type and spacing only, never the Rijks logo or RijksoverheidSans;
small PRs on development with [skip ci]; Assisted-by trailer.
