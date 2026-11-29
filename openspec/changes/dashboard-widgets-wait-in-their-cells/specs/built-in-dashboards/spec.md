## ADDED Requirements

### Requirement: Dashboard widgets wait for their data in their own cells

The OpenRegister dashboard SHALL render its widget grid at once. While its first
dashboard and statistics reads run and there is nothing to show yet, each
OpenRegister widget SHALL show a busy loading state in its own cell, and widgets
that read their own data (the Tasks widget) SHALL mount with the grid, so their
reads run beside the dashboard reads instead of after them.

#### Scenario: The Tasks widget reads beside the dashboard reads

- **GIVEN** a user opens the OpenRegister dashboard
- **WHEN** the dashboard and statistics reads have not answered yet
- **THEN** the grid is shown with a busy loading state in every OpenRegister widget
- **AND** the Tasks widget is mounted and has started its own read

#### Scenario: Data replaces the loading states

- **GIVEN** the dashboard reads answered
- **WHEN** the dashboard renders
- **THEN** the KPI tiles, tables and chart show the data and no widget is busy
