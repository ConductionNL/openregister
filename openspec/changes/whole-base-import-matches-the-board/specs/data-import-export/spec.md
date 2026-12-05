## ADDED Requirements

### Requirement: The whole-base import screen follows its board (REQ-WBB-001)

The whole-base import screen SHALL offer the source as product tiles, show what each source table becomes in one table with rows and a remark, offer the board's options (saved views, update instead of duplicate, trial import of 100 rows), and show the running job's progress per table, as drawn in `screens-src/zuiddrecht/OrImport.dc.html`.

#### Scenario: an administrator sees what a base becomes before importing

- GIVEN an administrator has read a base with two tables, one linking to the other
- WHEN step 2 is shown
- THEN one row per source table names the type it becomes, its row count and that the link field becomes a relation
- AND no raw policy identifier is shown

#### Scenario: the base's record views become saved views

- GIVEN an administrator has read a base whose table "Taken" has the views "Alle taken" (grid), "Per status" (kanban) and "Nieuwe taak" (form)
- WHEN step 2 is shown
- THEN the option to take over the views from the product as saved views shows the count 2
- WHEN the administrator imports with the option ticked
- THEN two private saved views named "Alle taken" and "Per status", owned by the administrator, list the objects of the new type "Taken"
- AND the task says how many views were saved
