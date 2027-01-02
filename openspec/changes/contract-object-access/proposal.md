# Object contracts take a named access scoping

The object read contracts take a `_rbac` and a `_multitenancy` flag. Callers pass them as runtime values, which phpmd reports as BooleanArgumentFlag. This change adds an optional `ObjectAccess $access` to `find`, `findSilent` and `searchObjectsPaginated`. When it is given it is used instead of the two flags. The flags stay until every fleet app calls the new form; removing them is a later story. No behaviour change.
