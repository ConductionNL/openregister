# Tasks

- [x] Check whether `ToolGrantCodec::coordinatesFor` ever receives a waived grant today; it does (`ToolGrantSet::fromGrantStrings`), so the failing test came first
- [x] Move the waiver split into `ToolGrantCodec` and make `ToolGrantResolver` read ids and constraints through the codec
- [x] Extend the architecture test from #20307 so only the codec parses `?` constraints in lib/Service/Capability and lib/Mcp
- [x] Link the requirement's scenarios to the tests
