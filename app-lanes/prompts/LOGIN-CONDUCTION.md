**BRANCHES (coordinator, 16 Dec 2026): every branch you push, in design-system and thematiq alike, is named `feature/<name>` (never `design/*`, `fix/*` or `chore/*`); the main rulesets refuse any other head. Three of this lane's PRs (design-system#1542, #1553, #1559) had to be redone for this.**

# Lane LOGIN-CONDUCTION: the Conduction workspace login page follows its board (Ruben, 16 Dec 2026)

Ruben, 16 Dec 2026: "The conduction login page is chaos." The page is the login of the workspace-demo `conduction` demo, run locally as container `workspace-demo-conduction-nextcloud-1` on :8810, image `ghcr.io/conductionnl/workspace-demo-conduction`.

## The canon
The drawn board is `conduction/SignIn`: https://identity.conduction.nl/screens/boards/conduction-SignIn, source design-system `screens-src/conduction/SignIn.dc.html`. Related boards: `TqSetupLoginPage` (thematiq's login-page setup), `NcLogin`, and `conduction/PtSignIn` for the portal sign-in. The board is the UI canon; where the spec differs, the spec follows the board.

Board layout at 1600 px:
- **Left, about 840 px:** a full-height cobalt brand panel with a hexagon pattern. It holds the Conduction logo top left, the kicker "WERKPLEK · CONDUCTION", the heading "Welkom terug op je werkplek.", a lead text, a hexagon cluster of the apps (Open Catalogi, Dossiq, Integriq, Filinq, Open Register, Pipelinq) around the Conduction mark, and a footer row (Nextcloud · Open source, EUPL-1.2 · Gehost in Nederland).
- **Right:** a white column holding:
  - the kicker "INLOGGEN" and the heading "Log in op je werkplek";
  - the lead text "Voor medewerkers van Conduction.";
  - the username field, the password field with "Wachtwoord vergeten?" beside the label, and "Onthoud mij";
  - the primary "Inloggen →" button, a divider reading "of", "Inloggen met een apparaat" and "Inloggen met Conduction SSO" (if SSO is configured);
  - a footer with Privacy and Hulp.
- **Corners:** buttons and fields at 4 px.

## What the live page does now
- The brand panel is only about 760 px high.
- Its cobalt background is missing, so its white text vanishes against light blue.
- The login form is a floating centred card over the panel, not the right column.
- The copy is English, where the board has Dutch for an `nl` user.

It looks like the theming's layout and colour (CSS variables) aren't applied, or the demo's login theming is out of date.

## Do
1. **Find where this login page comes from:** thematiq's login-page theming (theme config or CSS), the workspace-demo `conduction` demo's theme/config (`demos/conduction/` in ConductionNL/workspace-demo), or both. Find out why the layout and colours break. Search first: `git log -15` on those files, and open PRs. Other lanes work on thematiq and workspace-demo.
2. **Fix it generically:**
   - Theming via CSS variables only, no hardcoded colours. Conduction specifics stay demo configuration.
   - Dutch and English copy through l10n.
   - Board-accurate at 1600 px and 390 px. On a phone, the brand panel collapses as the board or thematiq's responsive rules say; if the board has no phone variant, stack the panel above the form.
3. **Prove it in a cloud run,** in the repo's own CI or workspace-demo's Image workflow: a screenshot of the login page at 1600 px and 390 px, compared with the board's screenshot. Put both images in the PR.
4. **Merge** on green, with the pixel comparison in the PR: `gh pr merge <n> -R ConductionNL/<repo> --admin --squash --subject "<title> (#<n>) [skip ci]" --body "<one line>"`. If a fix is in nextcloud-vue, use its PR plus MERGE PLEASE in COORDINATOR-QUEUE.md; never merge it yourself.
5. **Log** in `log/LOGIN-CONDUCTION.md` on openregister branch `kvk-demo/state`. When done, end with DONE and the screenshots' locations, and create accounts/done/LOGIN-CONDUCTION.

## Rules
- No AI trailers: no Co-Authored-By, no Signed-off-by, no Assisted-by.
- Never touch ConductionNL/.github.
- Kill processes by PID only.
- Brand material only from the design-system repo, never redrawn.
