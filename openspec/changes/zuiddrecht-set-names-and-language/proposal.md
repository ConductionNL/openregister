# The Zuiddrecht set speaks Dutch

## Why
On the live tenant the three cast members of the Zuiddrecht example set are adopted accounts, and pieter reads the workplace in English while marieke and sanne read it in Dutch (thematiq#4707). A set could not fix that: the list of Nextcloud's own settings a set's file may write (REQ-EXS-029) had no language.

## What changes
- `core` `lang` and `core` `locale` join the list of user preferences the set's own file may write, with the same checks, record and restore as the others.
- OpenRegister's `zuiddrecht` set file sets `lang` to `nl` and `locale` to `nl_NL` for everyone in the set, adopted accounts included.

## Out of scope
The theming name "Gemeente Zuiddrecht": `theming` `name` stays off the list on purpose. It is thematiq's to write when the set's theme reaches Nextcloud, and is followed up in thematiq#4707.
