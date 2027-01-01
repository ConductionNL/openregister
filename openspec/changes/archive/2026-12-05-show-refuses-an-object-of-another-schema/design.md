# Design

`shownObject()` already compares the found entity's register and schema with the resolved path in
`movedShowOfFound()`, and only for a mismatch asks the move record. The change adds one step after that:
when the entity does not live at the asked address and the move lookup gave no answer, the read answers
`404 Not Found`, the same body as a miss, so the answer does not tell which other schema holds the uuid.

The comparison stays on the ids `resolveRegisterSchemaRef()` returns and the entity's `register`/`schema`
columns. When the entity has no register or schema recorded, or the path did not resolve to one, nothing is
refused (no information to compare). While a move is being followed the address is the object's new address,
so the same check applies there too: an object that moved on again is not followed a second hop and answers 404.
