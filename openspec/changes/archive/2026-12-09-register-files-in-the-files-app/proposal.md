## Why

Since #4316 every object file lives in the `openregister` account's home, so
it left the saver's Files app (object-files-follow-object-access, decision 1).
Ruben accepted that, with an opt-in share into Files as the follow-up
(design.md "Files app and WebDAV", follow-up 1). Some teams still want to
browse a register's files in Files, with Nextcloud's own preview, versions
and sync (#4473).

A Nextcloud share cannot carry an object rule (a `match` condition, the owner
rule, organisation scope). So the share is a convenience view on top of the
rules, and it may only exist while it shows nothing the group could not
already read through OpenRegister.

## What Changes

- A register gains an opt-in setting `filesShare` in its `configuration`:
  `{ "group": "<gid>", "permission": "read" | "edit" }`. Off when absent.
- OpenRegister (as the `openregister` account, which owns the folder) creates
  one group share of the register folder with that group: read only, or with
  edit for `edit`. Switching it off, or changing the group, removes the share
  it made. It never touches a share it did not make.
- Before it shares, and on every reconcile, it checks that the share widens
  nothing. It refuses (and removes an existing share) unless:
  - every schema of the register lets the group read every object
    unconditionally (`public: true`, or an entry `public`, `authenticated` or
    the group itself, with no `match`), and for `edit` the same for `update`.
    A schema without a rule for the verb refuses: its default depends on
    instance settings, so it proves nothing;
  - multitenancy is off on the instance, because a share cannot follow
    organisation scope.
- An admin switches it with `occ openregister:register:files-share <register>
  --group=<gid> [--edit]`, `--off`, or `--check` (re-run the widening check and
  report). A background job reconciles daily, so a later rule edit that
  narrows access removes the share.
- The register's settings in the UI show the setting (follow-up task).

## Impact

- Affected specs: `file-actions` (one requirement added).
- Affected code: `lib/Service/File/FileSharingHandler.php` (group folder share,
  removal), a new `RegisterFilesShare` service, an occ command, a daily job.
- No migration: the setting lives in the existing `configuration` column.
