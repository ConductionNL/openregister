# Proposal: a read by id answers only an object of the asked register and schema

## Why
`GET /api/objects/{register}/{schema}/{id}` finds the uuid across every table. When the uuid belongs to an
object of another register or schema that did not move from the asked address, the object is rendered with 200
as if it lived there. A client that tries several schemas in turn (a party picker that asks the person schema
first, then the company schema) takes that first 200 and labels a company by an empty person title, so the
user sees a raw uuid. The address asked for does not hold that object: the right answer is 404.

## What changes
- `ObjectsController::show` answers 404 when the found object's own register or schema is not the one in the
  path and the move record does not say it moved from there.
- A moved object keeps answering at its old address with `@self.movedTo` (unchanged).
- An object without a recorded register or schema (legacy rows) is still answered, as before.

## Impact
Every caller that reads an object by id with a wrong schema in the path now gets 404 instead of the object.
That was never a documented behaviour; the object's own address keeps answering.
