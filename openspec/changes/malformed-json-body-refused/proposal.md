# A request body that is not valid JSON is refused as malformed

## Why

A user POSTed an object with a trailing comma after the last property (openregister#16731). Nextcloud's request object drops a JSON body that does not decode without an error, so the write reached the database with no properties at all and answered 403 with the SQL text of a not-null violation. The client could not tell that its JSON was the problem, and the answer showed table names and row values.

## What changes

- A POST, PUT or PATCH to the object endpoints whose `Content-Type` is JSON and whose body does not decode answers 400 with "The request body is not valid JSON." and the parser's reason, before anything is resolved or saved.
- A required property missing from a valid body is answered by the validator, naming the property, when the schema has hard validation on (the default; the error matrix already proves it). With hard validation off, `required` is left to the column's NOT NULL by design, and that failure is answered by the next point.
- A database error on the write path reaches the client as a generic message; the SQL text goes to the log only.

## Impact

- `lib/Controller/ObjectsController.php` (`create`, `update`, `patch`), new `lib/Controller/Support/MalformedJsonBody.php`.
- Story: openregister#17409. Source: openregister#16731.
