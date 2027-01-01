# admin-list-views

## ADDED Requirements

### Requirement: Table rows mount their action menu on demand

A row of an OpenRegister list in table view SHALL NOT mount its three-dots
action menu during the list's first render. Until the row's menu is first
pointed at, focused or activated, the row SHALL show a button labelled
"Actions" with `aria-haspopup="menu"`, drawn like the menu's own trigger in the
same place and size. Pointing at it SHALL mount the menu. When keyboard focus
lands on it, focus SHALL move to the trigger that replaces it. When it is
activated directly, the menu SHALL mount, open and receive focus. Menus that
show named buttons (primary or inline) SHALL mount at once. The entries of each
menu SHALL be the same as before.

#### Scenario: the Audit trails list renders its rows
- **GIVEN** 50 audit trail entries
- **WHEN** the list renders in table view
- **THEN** no row SHALL have an action menu and each row SHALL have one stand-in labelled "Actions"
- @e2e exclude {covered by ActionMenu.spec.js; the menu itself is unchanged}

#### Scenario: a user points at a row's actions
- **GIVEN** a row whose menu is not mounted
- **WHEN** the pointer enters the stand-in
- **THEN** the row SHALL show its action menu, closed

#### Scenario: a keyboard user tabs onto a row's actions
- **GIVEN** a row whose menu is not mounted
- **WHEN** focus moves onto the stand-in
- **THEN** the action menu SHALL mount and its trigger SHALL have focus

#### Scenario: the stand-in is activated directly
- **GIVEN** a row whose menu is not mounted
- **WHEN** the stand-in is activated
- **THEN** the action menu SHALL open and its trigger SHALL have focus
