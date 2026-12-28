# A grouped report section lists every value of its vocabulary

## Why

A grouped report section counts objects per value of a property, and the aggregation only returns the values that objects carry. A report per category (for example the Woo information categories of TOOI) therefore hides the categories that are empty, and shows the stored value instead of the category's name. A section could list fixed rows (`rows`), but a vocabulary has tens of values that change over time, so writing them into every template does not work.

## What changes

- A grouped section MAY name a vocabulary: `"vocabulary": true` for the concept scheme its `groupBy` property is declared with, or the uri of a concept scheme.
- Every value the vocabulary offers becomes a row, in the vocabulary's order, with 0 where no object matched, and each row carries the concept's label (`label` next to `key` and `value`). Values objects carry that the vocabulary does not offer follow after it under their own key.
- The HTML (and so the PDF) and spreadsheet writers show a group's label when it has one, else its key. No group had a label before, so existing reports read the same.
- A vocabulary that cannot be read is refused with a message naming the section.

- A grouped section whose `groupBy` or `columnBy` is an array property says that its totals may exceed the number of objects: a `note` in its data, and the same note at the end of its subtitle, which the HTML, PDF and spreadsheet writers already show. The counting itself needs no change: the aggregation runner already counts an object under each element of an array it groups on.

## Impact

Templates without `vocabulary` give the same figures and the same rows as before. The labels come from `CodedOptionsBuilderInterface`, the option list the object editor uses, so a report and the editor offer the same values. The counts still run through the aggregation runner with the reader's rights.

Story: ConductionNL/openregister#17170, epic ConductionNL/openregister#17162.
