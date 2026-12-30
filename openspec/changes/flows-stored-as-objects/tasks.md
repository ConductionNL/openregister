# Tasks

- [x] 1.1 Write the OpenSpec change `flows-stored-as-objects`, including the reversal of `flow-engine-unification` and its security paragraph
- [x] 1.2 Bring the `flow` schema level with `Db\Flow`
- [x] 1.3 Add the copy command, dry run by default, idempotent on uuid
- [x] 1.4 Unit tests for the command and the field mapping (`FlowObjectFieldsTest`, `FlowObjectCopyTest`, `FlowsToObjectsCommandTest`)

## 2. The flow engine reads flows from flow objects (openregister#19436)

- [x] 2.1 Read flows through one port backed by `flow` objects, behind the existing lookup interfaces (`FlowFromObject`, `FlowObjectLookup`, `FlowLookupSource` bound to `FlowLookupInterface` and used by `FlowLocator`, the setting `flows_read_from_objects`)
- [x] 2.2 Keep the trigger index and the read cache in step with object writes (`FlowObjectLookup` answers through `FlowReadCache`; `FlowObjectReadsListener` forgets it on every flow-object write and drops a deleted flow's index rows)
- [x] 2.3 Unit tests for the port and the access check (`FlowFromObjectTest`, `FlowObjectLookupTest`, `FlowObjectReaderTest`, `FlowLookupSourceTest`, `FlowLocatorStoresLookupTest`, `FlowObjectReadsListenerTest`, `FlowServiceSharingTest`)
- [x] 2.4 The flow list reads the objects when the setting is on (`FlowService::listFlows` and `findAll`, with their app, application, enabled, slug and configuration filters)
- [ ] 2.5 `FlowService::count` reads the objects when the setting is on, so the list's total matches its rows
- [ ] 2.6 A Playwright test: with the setting on, another organisation's flow is not listed and opening it answers 404
