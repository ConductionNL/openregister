# Report series forecasts

A `series` section counts rows per interval over the report period. It can also project the next periods, so a forecast such as occupancy or cash flow is part of the template instead of app code.

```json
{
  "name": "Bookings per month",
  "dataSource": { "register": "bookings", "schema": "booking", "dateField": "created" },
  "sections": [
    {
      "key": "bookings",
      "type": "series",
      "title": "Bookings",
      "interval": "month",
      "forecast": { "method": "linear", "periods": 3 }
    }
  ]
}
```

Rendered for 2026, the section lists January to December 2026, followed by `2027-01`, `2027-02` and `2027-03`. Those three buckets are projected and marked as forecast.

The `forecast` option has three settings:

- `method`: `linear` (the default) follows the least-squares line through the counted months. `movingAverage` repeats the mean of the last `window` months.
- `periods`: how many periods to project, from 1 to 24. Required.
- `window`: for a moving average, how many of the last periods it reads, from 2 to 24. Default 3.

Projected values are rounded to two decimals and never fall below zero.

A linear trend needs at least two periods of history, a moving average at least `window`. With less, the section shows no forecast and says why: "No forecast: the linear method needs at least 2 periods of history, this series has 1."

How each format shows it:

- csv, xlsx and ods: a projected row reads `2027-01 (forecast)`. A note is the last row, labelled `Forecast`.
- html and pdf: the same row labels, and the note under the table.
- json: each projected group carries `"forecast": true`, and the section has a `forecast` block, for example `{"method": "linear", "periods": 3}`, with a `note` when it could not project.

A `forecast` on a section that is not a series, an unknown method, or `periods` or `window` out of range is refused with a message that names the setting, before any data is read.
