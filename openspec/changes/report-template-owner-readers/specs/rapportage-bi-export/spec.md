## ADDED Requirements

### Requirement: A report template is read only by its owner, its readers and administrators

The `report-templates` schema MUST declare `owner`, `shared` (`private` or `readers`), `readers` and `readerGroups`, and an `authorization` block that admits a reader of an owned template only when they are its owner, an administrator, or, when `shared` is `readers`, a user named in `readers` or a member of a group named in `readerGroups`, in each case within the template's organisation. A template without an `owner` MUST keep the organisation and audience rules of the `report-templates` schema (`audience.groups`, `audience.disabledFor`). Every signed-in user MAY create a template; only its owner or an administrator MAY update or delete it, and only an administrator a template without an owner. Listing, reading, rendering and exporting a template MUST apply the same rule.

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
- WHEN a user of its organisation who is in its audience lists templates
- THEN it is returned as before, and only an administrator may update or delete it

#### Scenario: A user cannot claim an ownerless template

- GIVEN a bundled `report-templates` object without `owner`
- WHEN a signed-in user who is not an administrator updates it, setting `owner` to themselves or `shared` to `private`
- THEN the update is refused, and the template stays readable by every signed-in user who read it

#### Scenario: A user cannot delete an ownerless template

- GIVEN the same template
- WHEN a signed-in user who is not an administrator deletes it
- THEN the delete is refused

#### Scenario: An administrator still maintains bundled templates

- GIVEN the same template
- WHEN an administrator updates or deletes it
- THEN the change is applied

#### Scenario: Owners keep editing their own templates

- GIVEN a template with `owner` set to `olga`
- WHEN `olga` updates or deletes it
- THEN the change is applied, and nobody else but an administrator may

#### Scenario: Unnamed properties survive a save

- GIVEN a template saved with `owner`, `shared`, `readers`, `readerGroups` and a section carrying `x-planninq-display`
- WHEN it is read back
- THEN every one of those values is unchanged, and `dataSource.filters.project` may hold a list of ids
