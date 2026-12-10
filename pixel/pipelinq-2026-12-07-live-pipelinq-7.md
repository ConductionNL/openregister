# pipelinq pixel pass, live-pipelinq-7, 2026-12-07

Stack: NC 34 + PostgreSQL 16, php -S, OpenRegister main 1e23d987, pipelinq development, tests/e2e/ci-seed.sh (no example set), admin in nl, browser en, 1440px (mail pane 360px). Boards from design-system main (screens-src/zuiddrecht), compared by screenshot and DOM text. Took the three boards no report had compared (PqIncomingCall, PqMailPanel, PqIntegrations) and one open item from K2.

## Fixed and merged
- pipelinq#4826 PqService: "Annuleringsbeleid Vrij" (was "Gratis"; own key "Free to cancel", shared "Free" keeps its meaning on product tariffs).
- pipelinq#4828 PqIncomingCall card: number "06 12 34 56 78" (was 0612345678), Laatste contact in the Nextcloud language "10 dec" (was 12/10/2026 from the browser locale), initials from letters ("AJ", was "[J" for "[Demo] Anna Jansen").
- pipelinq#4836 PqIncomingCall card: facts as label/value rows in words: "Open 1 verzoek, 1 klacht", "Wachtend Niets" (were bold counts 2 / 0 in three columns).
- pipelinq#4831 PqMailPanel (Outlook add-in pane): the pane printed the word "null" (replaceChildren with an absent message). Now a header band with "niet aangemeld" / "aangemeld als …", the board's sign-in copy ("Aanmelden met Nextcloud", remembered-sign-in hint), known sender with avatar and "· gevonden op het e-mailadres", primary "Vastleggen als contactmoment" before "Openen in Pipelinq", unknown sender as "Onbekende afzender" with hints. Checked by opening the taskpane with an Office.js stand-in.
- pipelinq#4837 e2e mail-add-in follows #4831's button names (5/5).
- nextcloud-vue#3232 PqIntegrations without integriq: the library's requires-app gate was English on a Dutch NC ("This feature needs another app", "Install and enable"); now nl/de via the library catalogue and the page title translated ("Integraties"). Reaches pipelinq with the next @dev bump (RELEASE PLEASE queued).
- (pipelinq#4825 Tickets list channel in words was merged by live-pipelinq-6 minutes before mine; mine dropped.)

## Open
- PqIncomingCall: the board names open cases ("1 zaak", dossiq), the last contact's channel ("4 okt, Mijn Zuiddrecht") and the waiting item's title and deadline; /api/customer-360/summary does not carry them. The board's help line (timer, status "In gesprek", Gespreksuitkomst) differs from live's.
- PqMailPanel: facts block (Rol, Open "1 lead (…) · 0 verzoeken", Laatste contact "2 nov, telefoongesprek met …"), "Koppelen aan" after logging, Organisatie field suggested from the mail domain (live: a "Link to <organisation>" tick box), signed-in display name (login flow gives the login name). Needs the lookup endpoint to return more.
- PqIntegrations: the board's "Zonder Integriq" state is an inline notice above the settings tabs ("De rest van de instellingen blijft bruikbaar"); live replaces the page with the library gate (now translated). Design point.
