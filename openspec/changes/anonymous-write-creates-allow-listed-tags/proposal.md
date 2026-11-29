# An anonymous write creates only allow-listed tags, as openregister's file account

## What is wrong

A token-authorised write without a Nextcloud user (a portal form upload by a
visitor who is not signed in) attaches its file through openregister, and the
file is tagged with `object:<uuid>` and the caller's tags (portaliq writes
`portaliq-form-field:<field>`). Nextcloud's `SystemTagManager::createTag()`
refuses every non-CLI call without a session user
(`TagCreationForbiddenException`), so `TaggingHandler` cannot create a tag that
does not exist yet: the file lands untagged, the object link is missing and the
portal cannot say which field the file belongs to.

## What changes

Decided 28 Nov 2026 (coordinator, delegated by Ruben; portaliq/OpenRegister
anonymous upload tags, option b): openregister creates a tag on such a
caller's behalf, as its own file account, only for `object:<uuid>` and for
app-named prefixes on an allow-list in code (`portaliq-form-field:`). Any other
label is never created for a caller without a user, so an anonymous request can
never mint arbitrary system tags.

- `TagCaller::ANONYMOUS_CREATABLE_PREFIXES` holds the allow-list; `TagCaller` takes the session's place in `TaggingHandler`, answering who Nextcloud judges and creating the tag.
- With no session user and an allow-listed name (with something after the
  prefix), the create runs as the file account: incognito mode is lifted for
  that one call (Nextcloud's session answers no user while it is on) and the
  empty subject and the incognito state are restored in a `finally`.
- A signed-in caller is unchanged: Nextcloud decides their right to create.
- Assigning an existing tag is unchanged.

## Not in this change

- Which tags portaliq writes; portaliq's `anonymous-form-file-upload` T7 is the
  live check that follows.
