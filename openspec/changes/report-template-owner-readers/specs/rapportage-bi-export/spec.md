## ADDED Requirements

### Requirement: A report template is read only by its owner, its readers and administrators

The `report-templates` schema MUST declare `owner`, `shared` (`private` or `readers`), `readers` and `readerGroups`, and an `authorization` block that admits a reader of a template only when they are its owner, an administrator, or, when `shared` is `readers`, a user named in `readers` or a member of a group named in `readerGroups`. A template without an `owner` MUST stay readable by every signed-in user. Listing, reading, rendering and exporting a template MUST apply the same rule.

#### Scenario: A private template is read only by its owner

- GIVEN a `report-templates` object with `owner` set to `olga` and `shared` set to `private`
- WHEN `mia` lists or reads report templates
- THEN that template is not returned to her, and `olga` and an admin still see it

#### Scenario: A shared template is read by its readers

- GIVEN a template with `shared: readers`, `readers: ["mia"]` and `readerGroups: ["board"]`
- WHEN `mia`, or a member of `board`, lists or renders templates
- THEN the template is returned and renders for them, and for no one else apart from its owner and admins

#### Scenario: Templates without an owner keep working

- GIVEN a template an app ships without `owner` (a bundled template such as the woo annual report)
- WHEN any user with today's access lists templates
- THEN it is returned as before

#### Scenario: Unnamed properties survive a save

- GIVEN a template saved with `owner`, `shared`, `readers`, `readerGroups` and a section carrying `x-planninq-display`
- WHEN it is read back
- THEN every one of those values is unchanged, and `dataSource.filters.project` may hold a list of ids
