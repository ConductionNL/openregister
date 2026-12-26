# Every value of a vocabulary as a report row

A grouped report section counts objects per value of a property. Values that no object carries do not show up on their own, so a report per category hides the categories that are empty. When the property is a coded property (its values come from a concept scheme, such as the TOOI information categories), the section can list every value of that vocabulary instead, each with its label.

```json
{
  "name": "Documents per information category",
  "dataSource": { "register": "publications", "schema": "document" },
  "sections": [
    {
      "key": "perCategory",
      "type": "grouped",
      "title": "Documents per category",
      "groupBy": "category",
      "vocabulary": true
    }
  ]
}
```

`"vocabulary": true` reads the concept scheme the `groupBy` property is declared with. A scheme uri (`"vocabulary": "https://example.org/schemes/categories"`) names one directly.

Every value the vocabulary offers becomes a row, in the vocabulary's order, with 0 where no object matched. Each row carries the concept's label next to its value, and the HTML, PDF and spreadsheet reports show the label. A value that objects carry but the vocabulary does not offer (a retired concept, for example) follows after the vocabulary's rows under its own value, so no counted object disappears from the report.

A vocabulary that cannot be read, because the property is not coded or the scheme is unknown, makes the render fail with a message that names the section. The counts still respect the reader's rights: the vocabulary only adds rows, it never counts an object the reader may not see.

## Grouping on a property with several values

When `groupBy` (or `columnBy`) is an array property, such as `themes`, an object is counted under each of its values: `themes: ["water", "roads"]` counts once for water and once for roads. Adding up the rows then gives more than the number of objects, so the section says so. Its data carries a `note` ("Totals may exceed the number of objects: an object with several values counts under each of them."), and the same sentence ends the section's subtitle in the HTML, PDF and spreadsheet reports. A vocabulary can be combined with it.
