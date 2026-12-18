# env-portal-boards-commonground worklist (started 2026-12-18T13:52:06Z, pool jc-8)

Run 1 was a short survey at the end of a merge-b run; no code yet, no PR yet.

## PtHeader (board: design-system screens-src/commonground/PtHeader.dc.html) vs portaliq main mijn-commonground.json
- Board top row: skip link "Direct naar de inhoud", mark "commonground.nu" + tag "DAWO, zelf gehost", public nav (Wat je krijgt, De apps, Pakketten, Hoe het werkt, Vertrouwen; active item underlined #f6ad00), organisation switcher ({{ org }}), NL/EN pill toggle, signed out: Inloggen + "Omgeving aanvragen" button; signed in: notification badge + initials avatar, name, role "Beheerder".
- Board second row (signed in, 52px items): Overzicht, Omgeving en apps, Gebruikers en groepen, Tickets (with badge), Facturen en contract, Bestellen of uitbreiden. Seam under header: 4px, yellow #f6ad00 / blue #00a1e5 halves.
- Config today: portal.residentMenu.inHeader=true with groups Overzicht, Omgeving en apps, Gebruikers en groepen, Tickets, Facturen en contract, Bestellen of uitbreiden, Je gegevens (board has no "Je gegevens" tab: it belongs in the account menu). headerTools = {accountMenu, notifications:/mijn/inbox}. portal.organisation="conduction" (check: commonground surfaces must not name an operator; the switcher shows the client's organisation).
- Next: check whether the header widget renders an organisation switcher and a role line; if not, add generically (shared widget code is env-portal-boards-conduction's, coordinate via merge of origin/main). Then PtFooter, then PtStart gaps from app-lanes/prompts/conduction-boards-gap-1217.md.
