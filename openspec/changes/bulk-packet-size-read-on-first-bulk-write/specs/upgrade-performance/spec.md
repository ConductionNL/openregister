## ADDED Requirements

### Requirement: A request that writes nothing in bulk does not read the packet size

OpenRegister SHALL read the database's `max_allowed_packet` only when a bulk
write first needs it to size its chunks, at most once per handler, and SHALL
run no statement for it while building its mappers.

#### Scenario: a list read asks nothing about packets

- GIVEN OpenRegister on MariaDB
- WHEN a client reads a list of objects
- THEN no `SHOW VARIABLES LIKE 'max_allowed_packet'` statement runs in that request

#### Scenario: a bulk write sizes its chunks from the database once

- GIVEN a request that writes two batches in bulk
- WHEN the chunks are sized
- THEN the packet size is read once and both batches use it
