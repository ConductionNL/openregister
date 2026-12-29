# Who may render a report template

A template can name its audience. Add `audience` to the template:

```json
{
  "name": "Complaints per officer",
  "audience": {
    "groups": ["controllers"],
    "disabledFor": ["5b9c0a52-7c53-4a0c-8f0b-6a4f3f8d2c11"]
  },
  "sections": []
}
```

- `groups` are Nextcloud group ids. A user outside every named group is refused (403). Leave it out to open the template to everyone who can read it.
- `disabledFor` lists organisation uuids. A user whose active organisation is listed is refused, even when they are in a named group.

An `audience` whose `groups` or `disabledFor` is not a list of text (a single word instead of a list, for example) refuses the render for everyone, so a typo never opens a sensitive report.

The check runs on every render: the render endpoint, and a scheduled report, which runs as its owner. A template that names an audience is never rendered by a generator that cannot tell who is in it.

## Who sees the template in a list

The same audience applies when templates are listed or read through the objects API, because the `report-templates` schema carries an authorization block:

- A template is offered to users of its own organisation. Without `groups`, everyone there sees it; with `groups`, only members of one of them do.
- A template is not offered to a user whose active organisation is in `disabledFor`. This rule is a deny, so it takes effect where `openregister.deny_enforcement` is `enforcing`; the render check above applies it in every mode.
- Only administrators create, change or delete templates. A template's owner can still change their own.
- `groups`, when given, holds at least one group: an empty list is refused rather than read as "everyone".
