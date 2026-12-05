## ADDED Requirements

### Requirement: The whole-base import screen follows its board (REQ-WBB-001)

The whole-base import screen SHALL offer the source as product tiles, show what each source table becomes in one table with rows and a remark, offer the board's options (saved views, update instead of duplicate, trial import of 100 rows), and show the running job's progress per table, as drawn in `screens-src/zuiddrecht/OrImport.dc.html`.

#### Scenario: an administrator sees what a base becomes before importing

- GIVEN an administrator has read a base with two tables, one linking to the other
- WHEN step 2 is shown
- THEN one row per source table names the type it becomes, its row count and that the link field becomes a relation
- AND no raw policy identifier is shown

#### Scenario: an administrator reads a NocoDB base with its id and a personal token

- GIVEN a NocoDB base with two tables, one linking to the other, and a personal API token that can read it
- WHEN an administrator chooses the NocoDB tile, fills in the address, the base id and the token, and reads the base
- THEN step 2 shows the same proposal an export of that base gives
- AND the token is used for that call only: it is not stored, not written to a file and not logged
- AND a token NocoDB refuses, or a base id it does not know, is answered with a 400 naming the base, not the token

#### Scenario: an administrator rolls a base import back within seven days

- GIVEN a whole-base import completed less than seven days ago and was not rolled back before
- WHEN an administrator chooses "Terugdraaien" on its task and confirms
- THEN the records the import created are deleted through the normal delete path
- AND records the import updated keep their new values, and the register and its types stay
- AND the task says how many records were removed and no longer offers the rollback

#### Scenario: a rollback after seven days, or a second one, is refused

- GIVEN a whole-base import that finished more than seven days ago, or was rolled back before
- WHEN its rollback is asked for
- THEN the server answers 400 with a reason and deletes nothing

#### Scenario: the base's record views become saved views

- GIVEN an administrator has read a base whose table "Taken" has the views "Alle taken" (grid), "Per status" (kanban) and "Nieuwe taak" (form)
- WHEN step 2 is shown
- THEN the option to take over the views from the product as saved views shows the count 2
- WHEN the administrator imports with the option ticked
- THEN two private saved views named "Alle taken" and "Per status", owned by the administrator, list the objects of the new type "Taken"
- AND the task says how many views were saved

#### Scenario: attachments in a base become files on the imported objects

- GIVEN an administrator has read a base whose table "Projectdossiers" holds a 24-byte text file on one row and declares a 200 MB video on another
- WHEN step 2 is shown
- THEN the table's remark says its attachments become files, with their total size
- WHEN the administrator imports the base
- THEN each attachment of a created record is read from the export archive (or fetched from the product's address), scanned as every upload is scanned, and stored in that record's folder with its scan verdict
- AND the record's attachment property holds the file names
- AND an attachment larger than 100 MB, one the scan refuses, or one that cannot be read is skipped and named in the task, while the rest of the table is imported
- AND the task names per table how many files were stored and how many attachments were too large

#### Scenario: a history table becomes the audit trail of the records it describes

- GIVEN an administrator has read a base whose table "Statushistorie" has exactly one link field, to the table "Meldingen"
- WHEN step 2 is shown
- THEN "Statushistorie" is listed with its rows, the type "skipped" and the remark that it becomes the audit trail on "Meldingen"
- AND no type is proposed for it, and a link field "Meldingen" has back to it is left out
- WHEN the administrator imports the base
- THEN every history row becomes one audit trail entry on the imported record it links to, carrying the row's values and its source table
- AND a history row whose record was not imported is counted as skipped, and the task names per history table how many entries were written

