## ADDED Requirements

### Requirement: Finding and paged search take a named access scoping

`find`, `findSilent` and `searchObjectsPaginated` SHALL accept `ObjectAccess $access` as their optional last parameter, and SHALL use it before the `_rbac` and `_multitenancy` flags when it is given.

#### Scenario: The new form is used everywhere

- **GIVEN** `ObjectFinderInterface` and `ObjectPagedSearchInterface` (find, findSilent, searchObjectsPaginated)
- **WHEN** this story's PRs are merged (openregister into feature/refactoring, each fleet app that calls them into its main)
- **THEN** each method takes `ObjectAccess $access` as its optional last parameter, used before the flags when given, and no call in openregister or a fleet app's default branch passes the flags any more
