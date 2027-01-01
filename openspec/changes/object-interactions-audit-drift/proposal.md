# Object interactions audit drift

## Why
The object-interactions spec asks for a `note.created` audit row, and nothing under `lib/` wrote it (story #19757, decided: build it).

## What changes
- Creating a note through the notes controller writes a `note.created` row on the object, with the note id and text under `changed`.
- The scenario names what is written and the tests that assert it.
- Uploading a file (JSON body or multipart) writes a `file.uploaded` row with the file's name, size and type.
- The administrator delete test follows in a later commit of the same story.

## Capabilities
Modified: `object-interactions`.
