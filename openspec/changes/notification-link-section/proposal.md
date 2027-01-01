# Notification links can name a section of the object page

## Why

When a table import fails, OpenCatalogi notifies the editor with an "Open publication" link (opencatalogi#4011). The link opens the top of the publication page, and the "Import failed" message sits in the Tables section further down. On 27 Dec 2026 the team decided to link to the top of the page for now and add section support later. This change adds that support (openregister#19028).

## What changes

- An `object-detail` action target may carry an optional `section`, a section id such as `pub-tables` (lowercase letters, digits and dashes, at most 64 characters).
- The schema save refuses a `section` that is not a section id, with `notification-action-bad-target`.
- The dispatcher adds the section to the link it builds, as the `section` query parameter. For a hash route the parameter goes after the `#`, where the page's router reads it. This works for the triggering object and for a relation target alike.
- A target without a `section` builds the same link as before.

## Out of scope

- Scrolling to the section is the page's job. OpenCatalogi's publication page reads `section` and scrolls to the `pub-tables` widget, and its `table-import-failed` rule names the section. Both are a follow-up in OpenCatalogi, once this is released.

## Impact

- `ObjectDetailSection` (new) holds the one rule for a section, shared by `NotificationContentValidator` and `ObjectDetailLinks`.
- No stored data changes, and existing rules keep working unchanged.
