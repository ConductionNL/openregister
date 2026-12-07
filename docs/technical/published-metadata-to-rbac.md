# Migration guide: object publication dates become access rules

OpenRegister no longer keeps a publication window on an object. The
`@self.published` and `@self.depublished` metadata, the `_published` and
`_depublished` columns of the object tables, and the schema keys
`objectPublishedField`, `objectDepublishedField` and `autoPublish` are gone
(migration `Version1Date20260313130000`). Who may read an object, and from
when until when, is now an access rule on the schema.

This page is for an app or an administrator that published objects that way.
It tells you what to change and how to check it. The background is in
[Deprecate published metadata](../features/deprecate-published-metadata.md);
the rule grammar is in [Access control](../Features/access-control.md).

## What you do

1. Keep the dates as data. Give the schema a date property for each date the
   window needs, for example `publicatiedatum` and `einddatum`. Write them like
   any other value; nothing stamps them for you.
2. Grant the anonymous read on those dates. Add a `public` rule with a `match`
   on the date properties, using `$now`.
3. Check it with an anonymous call and a signed-in call (see "Check it").

The dates in the dropped columns are not carried over: the migration cannot
tell which property they belong in. Copy them into your property before you
upgrade if you still need them, for example by exporting the objects with
`@self` and importing them back with the property filled.

## The rules

From a date onwards (the old `published`):

```json
{
  "authorization": {
    "read": [
      { "group": "public", "match": { "publicatiedatum": { "$lte": "$now" } } }
    ]
  }
}
```

Between two dates (the old `published` and `depublished`). A rule's `match`
keys must all hold, so the window is one rule; an object without an end date is
admitted by a second rule:

```json
{
  "authorization": {
    "read": [
      { "group": "public", "match": { "publicatiedatum": { "$lte": "$now" }, "einddatum": { "$gt": "$now" } } },
      { "group": "public", "match": { "publicatiedatum": { "$lte": "$now" }, "einddatum": { "$exists": false } } }
    ]
  }
}
```

Your own staff keep reading everything they could read before: a rule for
`public` adds anonymous readers, it does not take readers away. Give the
groups that edit the objects their own `read` and `update` entries as usual.

Signed-in users count as `public` too, unless the schema says
`"inheritFromPublic": false`. Set that when signed-in users must not see the
public catalogue through the public rule (see "Opting out of public
inheritance" in [Access control](../Features/access-control.md)).

## A Woo publication schema

A Woo publication is readable by anyone from its publication date. The
publication schema carries `publicatiedatum` and gets:

```json
{
  "authorization": {
    "read": [
      "woo-redacteuren",
      { "group": "public", "match": { "publicatiedatum": { "$lte": "$now" } } }
    ],
    "update": ["woo-redacteuren"]
  }
}
```

An attachment follows its publication through the publication's own rule; it
needs no date of its own.

## What else changed

- A list can no longer be sorted or filtered on `@self.published`. Sort and
  filter on your date property instead
  (`_order[publicatiedatum]=desc`, `publicatiedatum[lte]=...`).
- Import no longer stamps a publication date (`ImportService`'s `publish`
  argument is deprecated and logs a warning).
- A schema still carrying one of the removed keys logs a deprecation warning
  on load; remove the key.
- File sharing is a separate concept and stays: a schema's `autoShare` (was
  `autoPublish` on files) still shares an object's files. See
  [Removing SOLR and publishing](removing-solr-and-publishing-migration.md),
  section 3.
- Registers and schemas themselves lost their `published` column as well; that
  move is described in the same page, section 2.

## Check it

With a schema rule as above, and one object dated in the past and one in the
future:

```bash
# Anonymous: only the object whose date has passed.
curl -s "https://<host>/index.php/apps/openregister/api/objects/<register>/<schema>"

# Signed in as an editor: both objects.
curl -s -u editor:<password> "https://<host>/index.php/apps/openregister/api/objects/<register>/<schema>"
```

Change the future date to yesterday and the anonymous call returns both: `$now`
is read at every request, so there is no job to wait for.
