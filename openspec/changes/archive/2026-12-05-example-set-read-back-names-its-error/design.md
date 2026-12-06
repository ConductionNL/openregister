# Design

`ExampleSetStore::readRow()` already separates "not there" (error '') from a failed read (the
exception's message). The proof switches to it; nothing else changes. The test fake gains
`unreadableTypes` so a test can make every read of one type fail.
