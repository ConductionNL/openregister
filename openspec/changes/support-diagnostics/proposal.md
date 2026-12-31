---
kind: code
---

# Proposal: Support diagnostics for the report-a-bug dialog

## Problem

The "Probleem melden" (report a bug) dialog in nextcloud-vue asks users to
describe what went wrong. A useful report also needs the Nextcloud version, the
versions of the apps involved and, for an administrator, the log lines of the
failing requests. Today users copy these by hand, if at all, and a log copied by
hand carries email addresses, IP addresses, user names and tokens.

## Proposed change

Two read-only endpoints in OpenRegister, which every Conduction app already
depends on:

1. `GET /api/support/diagnostics` for any logged-in user: the Nextcloud version,
   the enabled apps with versions (Conduction apps only for a non-admin, every
   enabled app for an admin) and whether the caller is an admin. No user data.
2. `GET /api/support/log` for administrators only: the newest Nextcloud log lines,
   filtered by request ids and/or the last N minutes, each reduced to time, level,
   app, request id and a redacted message of at most 500 characters.

The Conduction apps are picked by a maintained list of app ids (current and old
fleet ids), not by the info.xml author, which any app can claim.

The log is read through Nextcloud's own file log reader (`OCP\Log\ILogFactory`,
`IFileBased::getEntries`), available on every supported Nextcloud (32 to 35).

## Out of scope

The dialog itself (nextcloud-vue), sending the report anywhere, and log back ends
other than the file log (syslog, systemd, errorlog return no lines).
