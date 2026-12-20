# Lane integriq-google-oauth-app-help-1220: help for setting up a Google (Gmail) OAuth app, next to the GitHub App help

Ruben, 20 Dec 2026: Nextcloud Mail's Gmail integration on cloud.conduction.nl runs on a Google OAuth client from a third party's Google Cloud project. The consent screen says "dashkube" (www.commonground.nu, the hosting platform, redirects to dashkube.co). Conduction should own its OAuth client, the same lesson as the GitHub App. So **help for setting up a Google OAuth app sits next to the help for setting up a GitHub App**.

Repository: ConductionNL/integriq, base `main` (docs, plus an optional guided checklist on the Connections tab). Next to: the GitHub App page from lane integriq-github-app-connection-1220 ("Connect GitHub with a GitHub App") and the dossiq docs from dossiq-docs-connect-jira-github-1220. Load the `writing` skill first.

## Do
1. **Verify against the sources**, not memory:
   - nextcloud/mail's Google integration: the admin settings (Gmail integration: client ID and secret, `occ` keys), the exact redirect URI it requires (it shows it in admin settings; read the code), the scopes it asks for (Gmail IMAP/SMTP via XOAUTH2 `https://mail.google.com/`, plus any Calendar or Contacts scopes), and how a user links an account.
   - Google's rules: the OAuth consent screen user type **Internal** (Google Workspace only, no verification or security assessment needed even for restricted scopes) versus External (restricted Gmail scope → verification and an annual security assessment).
2. **Docs page "Connect Google (Gmail) with your own OAuth app"** (integriq `docs/`, linked from the GitHub App page and from the admin docs index). Cover:
   - why you should own the client;
   - creating a Google Cloud project with an org-owned billing-free project;
   - enabling the Gmail API;
   - the consent screen, set to Internal;
   - an OAuth client of type Web, with the exact redirect URI(s) for Nextcloud Mail;
   - where to paste the client ID and secret in Nextcloud (Administration → Groupware → Gmail integration, or `occ`);
   - storing the secret in keepiq through the OpenRegister credential broker as the source of truth (provider `generic-oauth2` or the closest one; check `credential-providers.json`), with the Mail config as the consumer;
   - rotating the secret;
   - removing a third-party client.
   - Screenshots of the Google Console steps may be described in text; the Nextcloud screens come from a capture spec where one exists.
3. **Switching an existing instance** from someone else's client to your own: what happens to accounts already linked (their refresh tokens belong to the old client, so every user re-links once), the order to switch in, and how to tell users. Add a short "Switching from an existing client" section. Measure on a local stack with Nextcloud Mail if you can (no real Google credentials: describe the flow from the code).
4. **Optional, if cheap:** a "Google (Gmail)" card on integriq's Connections tab with a guided checklist and deep links to the Google Console pages and the Nextcloud Mail admin section. No secrets are entered there; the card links to the broker form.

Finished when the docs page is merged and linked next to the GitHub App help. Then create accounts/done/integriq-google-oauth-app-help-1220. In FOR-RUBEN write the 10-minute checklist for Conduction's own switch: create the project as Internal under conduction.nl, paste into cloud's Mail admin, and every user re-links their Gmail once. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No trailers. Kill processes by PID only. No real credentials anywhere.
