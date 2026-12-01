# admin-list-views

## ADDED Requirements

### Requirement: Register and schema cards mount their header action menu on demand

A register card on the Registers page and a schema card on the Schemas page
SHALL NOT mount their header action menu during their first render. Until the
card is first pointed at or focus enters it, the header SHALL show a primary
button labelled "Actions" with `aria-haspopup="menu"`, drawn like the menu's own
trigger. The card SHALL then mount the header menu. When keyboard focus
entered the card on a stand-in, focus SHALL move to the trigger that replaces
it. A stand-in activated before
that SHALL mount the menu and open and focus it. The actions in the menu SHALL
be the same as before.

#### Scenario: the Schemas page renders its cards
- **GIVEN** a schema
- **WHEN** its card renders
- **THEN** the card SHALL have no action menu and one header stand-in labelled "Actions"
- @e2e exclude {covered by RegisterSchemaCard.render.spec.js; the menu itself is unchanged}

#### Scenario: a user points at a card
- **GIVEN** a card that has not been pointed at or focused
- **WHEN** the pointer enters it or focus moves into it
- **THEN** the header SHALL show its action menu

#### Scenario: a keyboard user tabs into a card
- **GIVEN** a card whose header menu is not mounted
- **WHEN** focus moves onto the header stand-in
- **THEN** the header action menu SHALL mount and its trigger SHALL have focus

#### Scenario: the header stand-in is activated directly
- **GIVEN** a card whose header menu is not mounted
- **WHEN** the stand-in is activated
- **THEN** the header action menu SHALL open and receive focus
