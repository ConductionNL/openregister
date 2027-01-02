# Object detail

## Purpose
A deep link to one object in OpenRegister opens the shared declarative detail page, with the register and schema taken from the address.

## Requirements


### Requirement: A deep link to one object opens the declarative detail page

The page `objectDetail` on `/objects/:register/:schema/:id` SHALL be a manifest page of type `detail` whose register and schema come from the route parameters. It SHALL NOT be a custom page, and `ObjectsIndex` SHALL NOT carry a loader for it. The route name `objectDetail` is kept, so every `router.push` and `:to` that names it keeps working.

#### Scenario: Opening an object link shows the object
- **GIVEN** an object in register `r` and schema `s`
- **WHEN** a user opens `/objects/r/s/<id>`
- **THEN** the detail page renders that object with its sidebar tabs, under the same rights check as the API
- @e2e exclude the shared CnDetailPage renders it and is tested in nextcloud-vue; the page declaration is asserted by jest:src/manifest.objectDetail.spec.js

#### Scenario: The objects list is unchanged
- **GIVEN** the route `/objects`
- **WHEN** a user opens it
- **THEN** `ObjectsIndex` renders the list and the object details panel as before
- @e2e exclude no new screen; asserted by jest:src/views/object/objectsListPages.methods.spec.js and src/views/object/ObjectsIndex.spec.js
