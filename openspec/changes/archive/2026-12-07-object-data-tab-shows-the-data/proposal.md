# The object page's Data tab shows the data

## Why
The Data tab printed `objectItem.object`, a key the object API no longer
answers (properties are at the top level next to `@self`), so the tab was empty
for every record.

## What changes
The Data tab prints the record's properties without the `@self` block (which
the Metadata tab draws); an item that still carries `object` is printed from
there.

## Impact
src/views/object/ObjectDetails.vue, new src/views/object/objectDataJson.js. Client only.
