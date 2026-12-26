# Log the reads behind a report

A report over personal or confidential data reads those objects, even when it only shows counts. A template can leave a read trail for every render. Add `logReads` to the template:

```json
{
  "name": "Review throughput",
  "logReads": true,
  "dataSource": { "register": "cases", "schema": "review" },
  "sections": [
    { "type": "total", "title": "Reviews closed" }
  ]
}
```

- Each render writes one `read` entry to the audit trail per object a section counted. The entry names the user who rendered the report, the time, and the template.
- An object that two sections count is logged once per render. A section with `compareWithPreviousYear` also logs the objects it counted in the previous year.
- The entries are written together when the request ends, so a large render does not wait for them.
- The read pass runs with the rights of the user who renders, under the same row cap as other figures. A render that matches more objects than the cap is refused.

`logReads` is off by default: a template without it writes no read entries. A value other than `true` or `false` refuses the render before anything is read.
